<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PDO;

class ExportMysqlSql extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:export-sql {--output= : Custom destination path for the SQL dump file}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Export the application database schema and data as a MySQL/phpMyAdmin importable SQL file';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dbName = (string) config('database.connections.mysql.database', 'irepairshopsystem');
        $outputPath = $this->option('output')
            ? base_path((string) $this->option('output'))
            : database_path('irepairshopsystem.sql');

        $this->info("Generating MySQL / phpMyAdmin SQL export for database '{$dbName}'...");

        $mockConn = new MySqlConnection(
            new PDO('sqlite::memory:'),
            $dbName,
            '',
            ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci']
        );
        $mockConn->useDefaultSchemaGrammar();

        $originalBuilder = Schema::getFacadeRoot();
        Schema::swap($mockConn->getSchemaBuilder());

        $migrations = [
            'database/migrations/0001_01_01_000000_create_users_table.php',
            'database/migrations/0001_01_01_000001_create_cache_table.php',
            'database/migrations/0001_01_01_000002_create_jobs_table.php',
            'database/migrations/2026_11_07_000001_create_repair_shop_tables.php',
        ];

        /** @var array<int, array{query: string, bindings: array<mixed>}> $queries */
        $queries = $mockConn->pretend(function () use ($migrations): void {
            foreach ($migrations as $file) {
                $migrationPath = base_path($file);
                if (File::exists($migrationPath)) {
                    $m = require $migrationPath;
                    $m->up();
                }
            }
        });

        if ($originalBuilder !== null) {
            Schema::swap($originalBuilder);
        }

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
        $out[] = "CREATE DATABASE IF NOT EXISTS `{$dbName}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;";
        $out[] = "USE `{$dbName}`;";
        $out[] = '';
        $out[] = '-- --------------------------------------------------------';
        $out[] = '-- Table structure for table `migrations`';
        $out[] = '-- --------------------------------------------------------';
        $out[] = 'DROP TABLE IF EXISTS `migrations`;';
        $out[] = 'CREATE TABLE `migrations` (';
        $out[] = '  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,';
        $out[] = '  `migration` varchar(255) NOT NULL,';
        $out[] = '  `batch` int(11) NOT NULL,';
        $out[] = '  PRIMARY KEY (`id`)';
        $out[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
        $out[] = '';

        foreach ($queries as $q) {
            $sql = trim($q['query']);
            if (str_starts_with($sql, 'create table ')) {
                if (preg_match('/create table `([^`]+)`/', $sql, $matches) === 1) {
                    $out[] = '';
                    $out[] = '-- --------------------------------------------------------';
                    $out[] = "-- Table structure for table `{$matches[1]}`";
                    $out[] = '-- --------------------------------------------------------';
                    $out[] = "DROP TABLE IF EXISTS `{$matches[1]}`;";
                }
            }
            $out[] = $sql.';';
        }

        $sqlitePath = database_path('database.sqlite');
        if (File::exists($sqlitePath)) {
            $sqlitePdo = new PDO('sqlite:'.$sqlitePath);
            $tablesStmt = $sqlitePdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
            if ($tablesStmt !== false) {
                $sqliteTables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);

                $out[] = '';
                $out[] = '-- ========================================================';
                $out[] = '-- Data Dumps';
                $out[] = '-- ========================================================';
                $out[] = '';

                foreach ($sqliteTables as $tbl) {
                    $rowsStmt = $sqlitePdo->query("SELECT * FROM `{$tbl}`");
                    if ($rowsStmt === false) {
                        continue;
                    }
                    /** @var array<int, array<string, mixed>> $rows */
                    $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);
                    if (count($rows) === 0) {
                        continue;
                    }
                    $out[] = "-- Dumping data for table `{$tbl}`";
                    foreach ($rows as $row) {
                        $cols = array_map(fn (string $c): string => "`{$c}`", array_keys($row));
                        $vals = array_map(function (mixed $v): string {
                            if ($v === null) {
                                return 'NULL';
                            }
                            if (is_numeric($v) && ! str_starts_with((string) $v, '0') && ! str_contains((string) $v, '+')) {
                                return (string) $v;
                            }

                            return "'".str_replace(['\\', "'", "\r", "\n"], ['\\\\', "\\'", '\\r', '\\n'], (string) $v)."'";
                        }, array_values($row));
                        $out[] = "INSERT INTO `{$tbl}` (".implode(', ', $cols).') VALUES ('.implode(', ', $vals).');';
                    }
                    $out[] = '';
                }
            }
        }

        $out[] = 'SET FOREIGN_KEY_CHECKS=1;';
        $out[] = 'COMMIT;';

        File::put($outputPath, implode(PHP_EOL, $out).PHP_EOL);
        $this->info("Export completed successfully: {$outputPath} (".number_format((float) (File::size($outputPath) / 1024), 2).' KB)');

        return self::SUCCESS;
    }
}
