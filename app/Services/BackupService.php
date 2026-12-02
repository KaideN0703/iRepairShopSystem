<?php

namespace App\Services;

use App\Mail\DatabaseBackupMail;
use App\Models\DatabaseBackup;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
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

            $sqlitePath = database_path('database.sqlite');
            if (File::exists($sqlitePath)) {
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

    public function restoreBackup(DatabaseBackup $backup, ?User $actor = null): void
    {
        $sourcePath = storage_path('app/backups/'.$backup->filename);
        $defaultConn = config('database.default');

        if (File::exists($sourcePath)) {
            if ($defaultConn === 'sqlite' && str_ends_with($backup->filename, '.sqlite')) {
                $sqlitePath = database_path('database.sqlite');
                if (File::exists($sqlitePath)) {
                    $existingBackups = DatabaseBackup::query()->get()->map(fn (DatabaseBackup $b): array => $b->getAttributes())->all();

                    DB::disconnect('sqlite');
                    File::copy($sourcePath, $sqlitePath);
                    DB::reconnect('sqlite');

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
                }
            } elseif ($defaultConn === 'mysql' && str_ends_with($backup->filename, '.sql')) {
                $sql = File::get($sourcePath);
                if (! empty($sql)) {
                    DB::unprepared($sql);
                }
            }
        }

        $this->auditService->log(
            category: 'user',
            actionText: "Database restored from {$backup->name}.",
            user: $actor,
            actorName: $actor?->name ?? 'Automated System',
        );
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

        $recipientEmail = trim($recipientEmail ?: ($settings['backup_auto_email'] ?? (string) config('mail.from.address', 'irepairshop2026@gmail.com')));
        if ($recipientEmail === '') {
            $recipientEmail = 'irepairshop2026@gmail.com';
        }

        $destinationLabel = match ($channel) {
            's3' => 'Cloud (S3)',
            'both' => 'Off-site (Email + S3)',
            default => 'Off-site (Email)',
        };

        try {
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

            if (in_array($channel, ['email', 'both'], true) || ($channel === 's3' && ! $this->isS3Configured())) {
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
        $out[] = 'SET time_zone = "+00:00";';
        $out[] = '';

        try {
            $connection = DB::connection();
            /** @var array<int, object> $tables */
            $tables = $connection->select('SHOW TABLES');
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
                        $vals = array_map(function (mixed $v): string {
                            if ($v === null) {
                                return 'NULL';
                            }
                            if (is_numeric($v) && ! str_starts_with((string) $v, '0') && ! str_contains((string) $v, '+')) {
                                return (string) $v;
                            }

                            return "'".str_replace(['\\', "'", "\r", "\n"], ['\\\\', "\\'", '\\r', '\\n'], (string) $v)."'";
                        }, array_values($itemArr));

                        $out[] = "INSERT INTO `{$tableName}` (".implode(', ', $cols).') VALUES ('.implode(', ', $vals).');';
                    }
                    $out[] = '';
                }
            }
        } catch (Throwable) {
            // Silently fallback if SHOW TABLES is not applicable
        }

        $out[] = 'SET FOREIGN_KEY_CHECKS=1;';
        $out[] = 'COMMIT;';

        return implode(PHP_EOL, $out).PHP_EOL;
    }
}
