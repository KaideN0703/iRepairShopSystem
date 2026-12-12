<?php

namespace App\Services;

use App\Mail\DatabaseBackupMail;
use App\Models\DatabaseBackup;
use App\Models\RolePermission;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

class BackupService
{
    public function __construct(
        public AuditService $auditService,
    ) {}

    public function createBackup(string $destination, ?User $actor = null): DatabaseBackup
    {
        $backupDir = storage_path('app/backups');
        if (! File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $nextNumber = DatabaseBackup::query()->count() + 1;
        $timestamp = now()->format('Ymd_His');
        $defaultConn = config('database.default');

        if ($defaultConn === 'sqlite') {
            $filename = "backup_{$timestamp}_{$nextNumber}.sqlite";
            $targetPath = $backupDir.'/'.$filename;

            $sqlitePath = $this->sqliteDatabasePath();
            if ($sqlitePath !== null) {
                File::copy($sqlitePath, $targetPath);
                $bytes = File::size($targetPath);
            } else {
                $snapshot = json_encode(['created_at' => now()->toIso8601String(), 'destination' => $destination]);
                File::put($targetPath, (string) $snapshot);
                $bytes = strlen((string) $snapshot);
            }
        } else {
            $filename = "backup_{$timestamp}_{$nextNumber}.sql";
            $targetPath = $backupDir.'/'.$filename;

            $sql = $this->generateSqlDump();
            File::put($targetPath, $sql);
            $bytes = strlen($sql);
        }

        $sizeLabel = $bytes >= 1048576
            ? number_format($bytes / 1048576, 2).' MB'
            : max(1, (int) round($bytes / 1024)).' KB';

        $backup = DatabaseBackup::query()->create([
            'name' => 'Backup '.$nextNumber,
            'filename' => $filename,
            'destination' => $destination,
            'size_label' => $sizeLabel,
            'created_by' => $actor?->id,
        ]);

        $destLower = strtolower($destination);
        $this->auditService->log(
            category: 'user',
            actionText: "Database backup created ({$destLower}).",
            user: $actor,
            actorName: $actor?->name ?? 'Automated System',
        );

        return $backup;
    }

    /**
     * Replace the live database with a saved backup. The current data is saved first as a new local backup.
     *
     * @throws ValidationException when the backup file is missing, damaged, or does not match the database type, or applying it failed
     */
    public function restoreBackup(DatabaseBackup $backup, ?User $actor = null): DatabaseBackup
    {
        $sourcePath = storage_path('app/backups/'.$backup->filename);
        if (! File::exists($sourcePath)) {
            throw ValidationException::withMessages(['backup' => "The file for {$backup->name} is missing. Nothing was restored."]);
        }

        $defaultConn = config('database.default');
        $sqlitePath = $defaultConn === 'sqlite' ? $this->sqliteDatabasePath() : null;
        $isCompatible = ($sqlitePath !== null && str_ends_with($backup->filename, '.sqlite'))
            || ($defaultConn === 'mysql' && str_ends_with($backup->filename, '.sql'));
        if (! $isCompatible) {
            throw ValidationException::withMessages(['backup' => "{$backup->name} was made for a different database type. Nothing was restored."]);
        }

        if (! $this->isRestorableFile($sourcePath, $sqlitePath !== null)) {
            throw ValidationException::withMessages(['backup' => "The file for {$backup->name} is damaged or incomplete. Nothing was restored."]);
        }

        $safetyBackup = $this->createBackup('Local', $actor);
        $safetyBackup->update(['name' => "Before restoring {$backup->name}"]);
        $safetyPath = storage_path('app/backups/'.$safetyBackup->filename);

        $existingBackups = DatabaseBackup::query()->get()->map(fn (DatabaseBackup $b): array => $b->getAttributes())->all();

        try {
            $this->replaceDatabaseWith($sourcePath, $sqlitePath);
            DatabaseBackup::query()->count();
        } catch (Throwable $e) {
            report($e);
            $this->replaceDatabaseWith($safetyPath, $sqlitePath);

            throw ValidationException::withMessages(['backup' => "Restoring {$backup->name} failed, so the data from before the restore was put back."]);
        }

        foreach ($existingBackups as $attrs) {
            DatabaseBackup::query()->updateOrCreate(
                ['filename' => $attrs['filename']],
                [
                    'name' => $attrs['name'],
                    'destination' => $attrs['destination'],
                    'size_label' => $attrs['size_label'],
                    'created_by' => $attrs['created_by'],
                ]
            );
        }

        $safetyBackup = DatabaseBackup::query()->where('filename', $safetyBackup->filename)->firstOrFail();

        ShopSetting::clearCache();
        RolePermission::clearCache();

        $this->auditService->log(
            category: 'user',
            actionText: "Database restored from {$backup->name}. Previous data saved as {$safetyBackup->name}.",
            user: $actor,
            actorName: $actor?->name ?? 'Automated System',
        );

        return $safetyBackup;
    }

    private function replaceDatabaseWith(string $sourcePath, ?string $sqlitePath): void
    {
        if ($sqlitePath !== null) {
            DB::disconnect('sqlite');
            File::copy($sourcePath, $sqlitePath);
            DB::reconnect('sqlite');

            return;
        }

        // One statement per call: with several statements in one call, MySQL errors after the first are not raised.
        // Autocommit off keeps the inserts in one commit instead of one disk flush per row.
        DB::unprepared('SET autocommit = 0');
        try {
            foreach ($this->sqlStatements(File::get($sourcePath)) as $statement) {
                DB::unprepared($statement);
            }
            DB::unprepared('COMMIT');
        } catch (Throwable $e) {
            DB::unprepared('ROLLBACK');

            throw $e;
        } finally {
            DB::unprepared('SET autocommit = 1');
        }
    }

    /**
     * Split a dump made by generateSqlDump() into statements. Quoted values never contain a raw line break,
     * so a statement ends at the first line that ends with a semicolon.
     *
     * @return list<string>
     */
    public function sqlStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        foreach (preg_split('/\R/', $sql) ?: [] as $line) {
            if ($buffer === '' && (trim($line) === '' || str_starts_with($line, '--'))) {
                continue;
            }

            $buffer .= ($buffer === '' ? '' : "\n").$line;
            if (str_ends_with(rtrim($line), ';')) {
                $statements[] = $buffer;
                $buffer = '';
            }
        }

        if (trim($buffer) !== '') {
            $statements[] = $buffer;
        }

        return $statements;
    }

    /**
     * Whether a backup file is a complete snapshot of this application's database.
     */
    private function isRestorableFile(string $path, bool $isSqlite): bool
    {
        if (! $isSqlite) {
            $sql = File::get($path);

            return str_contains($sql, 'CREATE TABLE `users`') && str_ends_with(rtrim($sql), 'COMMIT;');
        }

        try {
            $pdo = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('users', 'migrations', 'database_backups')")->fetchAll(PDO::FETCH_COLUMN);

            return $pdo->query('PRAGMA quick_check')->fetchColumn() === 'ok' && count($tables) === 3;
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * Path of the file-based SQLite database in use, or null for an in-memory or missing database.
     */
    private function sqliteDatabasePath(): ?string
    {
        $path = (string) config('database.connections.sqlite.database');

        return $path !== '' && $path !== ':memory:' && File::exists($path) ? $path : null;
    }

    public function isS3Configured(): bool
    {
        return class_exists(AwsS3V3Adapter::class)
            && ! empty(config('filesystems.disks.s3.key'))
            && ! empty(config('filesystems.disks.s3.bucket'));
    }

    public function uploadToS3(DatabaseBackup $backup, string $filePath): bool
    {
        if (! $this->isS3Configured()) {
            return false;
        }

        try {
            $stream = fopen($filePath, 'r');
            if ($stream === false) {
                return false;
            }

            $disk = Storage::disk('s3');
            $result = $disk->put('backups/'.$backup->filename, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            return (bool) $result;
        } catch (Throwable $e) {
            Log::warning('S3 backup upload failed: '.$e->getMessage());

            return false;
        }
    }

    /**
     * @return array{success: bool, backup?: DatabaseBackup, message: string, s3_uploaded?: bool, email_sent?: bool, error?: string}
     */
    public function runOffsiteBackup(
        ?string $channel = null,
        ?string $recipientEmail = null,
        ?User $actor = null,
        string $triggerSource = 'Automated Schedule'
    ): array {
        $settings = ShopSetting::allKeyed();
        $channel = strtolower($channel ?: ($settings['backup_auto_channel'] ?? 'email'));
        if (! in_array($channel, ['email', 's3', 'both'], true)) {
            $channel = 'email';
        }

        $recipientEmail = trim($recipientEmail ?: (string) ($settings['backup_auto_email'] ?? ''));

        $destinationLabel = match ($channel) {
            's3' => 'Cloud (S3)',
            'both' => 'Off-site (Email + S3)',
            default => 'Off-site (Email)',
        };

        try {
            $needsEmail = $channel !== 's3' || ! $this->isS3Configured();
            if ($needsEmail && $recipientEmail === '') {
                throw new RuntimeException('No backup email is set. Add one in the backup settings.');
            }

            $backup = $this->createBackup($destinationLabel, $actor);
            $filePath = storage_path('app/backups/'.$backup->filename);

            $s3Uploaded = false;
            $emailSent = false;
            $deliveryNotes = [];

            if (in_array($channel, ['s3', 'both'], true)) {
                if ($this->isS3Configured()) {
                    $s3Uploaded = $this->uploadToS3($backup, $filePath);
                    $deliveryNotes[] = $s3Uploaded ? 'Uploaded to Amazon S3' : 'S3 upload failed';
                } else {
                    $deliveryNotes[] = 'S3 credentials not configured; local copy preserved';
                }
            }

            if ($needsEmail) {
                app(EmailService::class)->configureMailer();
                Mail::to($recipientEmail)->send(new DatabaseBackupMail(
                    backup: $backup,
                    filePath: $filePath,
                    triggerSource: $triggerSource,
                    channel: $channel,
                    actorName: $actor?->name ?? 'Scheduled Automator',
                ));
                $emailSent = true;
                $deliveryNotes[] = "Dispatched snapshot attachment to {$recipientEmail}";
            }

            $retentionDays = (int) ($settings['backup_retention_days'] ?? 30);
            $prunedCount = $this->pruneOldBackups($retentionDays);
            if ($prunedCount > 0) {
                $deliveryNotes[] = "Pruned {$prunedCount} snapshot(s) older than {$retentionDays} days";
            }

            ShopSetting::setValue('backup_last_run_at', now()->toIso8601String());
            ShopSetting::setValue('backup_last_status', 'Success');
            ShopSetting::setValue('backup_last_channel', $channel);
            ShopSetting::setValue('backup_last_error', '');

            $summaryNote = implode(' · ', $deliveryNotes);
            SystemNotification::query()->create([
                'type' => 'Backup',
                'channel' => 'System',
                'message' => "Off-site backup '{$backup->name}' ({$backup->size_label}) created successfully. {$summaryNote}",
                'is_read' => false,
            ]);

            $this->auditService->log(
                category: 'user',
                actionText: "Off-site database backup '{$backup->name}' created ({$destinationLabel}) [{$triggerSource}].",
                user: $actor,
                actorName: $actor?->name ?? 'Automated System',
            );

            return [
                'success' => true,
                'backup' => $backup,
                's3_uploaded' => $s3Uploaded,
                'email_sent' => $emailSent,
                'message' => "Off-site backup '{$backup->name}' completed ({$destinationLabel}). {$summaryNote}",
            ];
        } catch (Throwable $e) {
            ShopSetting::setValue('backup_last_run_at', now()->toIso8601String());
            ShopSetting::setValue('backup_last_status', 'Failed');
            ShopSetting::setValue('backup_last_channel', $channel);
            ShopSetting::setValue('backup_last_error', $e->getMessage());

            SystemNotification::query()->create([
                'type' => 'Backup',
                'channel' => 'System',
                'message' => "Off-site backup failed: {$e->getMessage()}",
                'is_read' => false,
            ]);

            $this->auditService->log(
                category: 'user',
                actionText: "Off-site database backup failed: {$e->getMessage()}",
                user: $actor,
                actorName: $actor?->name ?? 'Automated System',
            );

            Log::error('Automated off-site backup error: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'message' => 'Off-site backup failed: '.$e->getMessage(),
            ];
        }
    }

    public function pruneOldBackups(int $retentionDays = 30): int
    {
        if ($retentionDays <= 0) {
            return 0;
        }

        $cutoff = now()->subDays($retentionDays);
        $expired = DatabaseBackup::query()
            ->where('created_at', '<', $cutoff)
            ->get();

        $count = 0;
        foreach ($expired as $oldBackup) {
            $path = storage_path('app/backups/'.$oldBackup->filename);
            if (File::exists($path)) {
                File::delete($path);
            }
            $oldBackup->delete();
            $count++;
        }

        return $count;
    }

    public function getBackupFilePath(DatabaseBackup $backup): ?string
    {
        $path = storage_path('app/backups/'.$backup->filename);

        return File::exists($path) ? $path : null;
    }

    protected function generateSqlDump(): string
    {
        $dbName = (string) config('database.connections.mysql.database', 'irepairshopsystem');

        $out = [];
        $out[] = '-- phpMyAdmin SQL Dump';
        $out[] = '-- Repair Shop System (iRepair)';
        $out[] = "-- Database: `{$dbName}`";
        $out[] = '-- Generated: '.date('Y-m-d H:i:s');
        $out[] = '';
        $out[] = 'SET FOREIGN_KEY_CHECKS=0;';
        $out[] = 'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";';
        $out[] = 'START TRANSACTION;';
        $out[] = '';

        $connection = DB::connection();
        $pdo = $connection->getPdo();
        /** @var array<int, object> $tables */
        $tables = $connection->select('SHOW TABLES');
        if ($tables === []) {
            throw new RuntimeException('The database has no tables to back up.');
        }

        foreach ($tables as $t) {
            $tableName = (string) current((array) $t);
            /** @var array<int, object> $createTableStmt */
            $createTableStmt = $connection->select("SHOW CREATE TABLE `{$tableName}`");
            if (count($createTableStmt) > 0) {
                $row = (array) $createTableStmt[0];
                $createSql = $row['Create Table'] ?? null;
                if ($createSql) {
                    $out[] = "DROP TABLE IF EXISTS `{$tableName}`;";
                    $out[] = $createSql.';';
                    $out[] = '';
                }
            }

            $rows = $connection->table($tableName)->get();
            if ($rows->isNotEmpty()) {
                $out[] = "-- Dumping data for table `{$tableName}`";
                foreach ($rows as $item) {
                    $itemArr = (array) $item;
                    $cols = array_map(fn (string $c): string => "`{$c}`", array_keys($itemArr));
                    $vals = array_map(
                        fn (mixed $v): string => $v === null ? 'NULL' : $pdo->quote((string) $v),
                        array_values($itemArr),
                    );

                    $out[] = "INSERT INTO `{$tableName}` (".implode(', ', $cols).') VALUES ('.implode(', ', $vals).');';
                }
                $out[] = '';
            }
        }

        $out[] = 'SET FOREIGN_KEY_CHECKS=1;';
        $out[] = 'COMMIT;';

        return implode(PHP_EOL, $out).PHP_EOL;
    }
}
