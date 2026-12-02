<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Throwable;

class SyncSqliteToMysql extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:sync-sqlite-to-mysql {--fresh : Run fresh migrations before syncing data}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Transfer all schema and existing records from SQLite into the MySQL/MariaDB database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Testing MySQL/MariaDB connection...');

        try {
            DB::connection('mysql')->getPdo();
            $this->info('Successfully connected to MySQL/MariaDB server.');
        } catch (Throwable $e) {
            $this->error('Could not connect to MySQL server: '.$e->getMessage());
            $this->warn('Make sure MariaDB/MySQL is running (e.g. `sudo systemctl start mariadb`) and credentials in .env are correct.');

            return self::FAILURE;
        }

        $sqlitePath = database_path('database.sqlite');
        if (! File::exists($sqlitePath)) {
            $this->error("SQLite database file not found at: {$sqlitePath}");

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            $this->info('Running fresh migrations on MySQL connection...');
            Artisan::call('migrate:fresh', ['--database' => 'mysql', '--force' => true]);
        } else {
            $this->info('Running migrations on MySQL connection...');
            Artisan::call('migrate', ['--database' => 'mysql', '--force' => true]);
        }
        $this->line(Artisan::output());

        $this->info('Syncing records from SQLite to MySQL...');
        $sqlitePdo = new PDO('sqlite:'.$sqlitePath);
        $tablesStmt = $sqlitePdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT IN ('migrations')");
        if ($tablesStmt === false) {
            $this->error('Failed to read tables from SQLite.');

            return self::FAILURE;
        }

        /** @var array<int, string> $tables */
        $tables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);

        DB::connection('mysql')->statement('SET FOREIGN_KEY_CHECKS=0;');

        $syncedCount = 0;
        foreach ($tables as $table) {
            $rowsStmt = $sqlitePdo->query("SELECT * FROM `{$table}`");
            if ($rowsStmt === false) {
                continue;
            }
            /** @var array<int, array<string, mixed>> $rows */
            $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) === 0) {
                continue;
            }

            DB::connection('mysql')->table($table)->truncate();
            foreach (array_chunk($rows, 100) as $chunk) {
                DB::connection('mysql')->table($table)->insert($chunk);
            }

            $this->line("Synced <info>{$table}</info> (".count($rows).' rows)');
            $syncedCount += count($rows);
        }

        DB::connection('mysql')->statement('SET FOREIGN_KEY_CHECKS=1;');

        $this->info("Completed synchronization. {$syncedCount} total rows synced across ".count($tables).' tables.');

        return self::SUCCESS;
    }
}
