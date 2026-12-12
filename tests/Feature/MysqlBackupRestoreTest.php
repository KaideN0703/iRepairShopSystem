<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Restores replace the whole database, so these tests only run against a throwaway MySQL database:
 * DB_CONNECTION=mysql DB_DATABASE=irepairs_testing php artisan test tests/Feature/MysqlBackupRestoreTest.php
 */
class MysqlBackupRestoreTest extends TestCase
{
    use DatabaseMigrations;

    private string $sandbox;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'mysql' || ! str_ends_with((string) getenv('DB_DATABASE'), '_testing')) {
            $this->markTestSkipped('Needs DB_CONNECTION=mysql and a DB_DATABASE ending in _testing.');
        }

        parent::setUp();

        $this->sandbox = sys_get_temp_dir().'/backup-restore-'.uniqid();
        $this->app->useStoragePath($this->sandbox);
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            File::deleteDirectory($this->sandbox);
        }

        parent::tearDown();
    }

    public function test_restore_brings_back_rows_with_their_original_timestamps(): void
    {
        $customer = Customer::factory()->create(['name' => 'Before Backup']);
        $customer->forceFill(['created_at' => '2026-03-01 09:15:00'])->save();
        $backups = app(BackupService::class);
        $backup = $backups->createBackup('Local');

        $customer->update(['name' => 'After Backup']);
        $backups->restoreBackup($backup);

        $restored = Customer::query()->findOrFail($customer->id);
        $this->assertSame('Before Backup', $restored->name);
        $this->assertSame('2026-03-01 09:15:00', $restored->created_at->format('Y-m-d H:i:s'));
    }

    public function test_failed_restore_puts_back_the_data_from_before(): void
    {
        $customer = Customer::factory()->create(['name' => 'Before Backup']);
        $backups = app(BackupService::class);
        $backup = $backups->createBackup('Local');
        $path = storage_path('app/backups/'.$backup->filename);
        File::put($path, str_replace("SET FOREIGN_KEY_CHECKS=1;\nCOMMIT;", "INSERT INTO `table_that_does_not_exist` VALUES (1);\nSET FOREIGN_KEY_CHECKS=1;\nCOMMIT;", File::get($path)));

        $customer->update(['name' => 'After Backup']);

        try {
            $backups->restoreBackup($backup);
            $this->fail('A restore with a failing statement must not succeed.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('the data from before the restore was put back', $exception->getMessage());
        }

        $this->assertSame('After Backup', Customer::query()->findOrFail($customer->id)->name);
    }
}
