<?php

namespace Tests\Feature;

use App\Models\RepairTicket;
use App\Models\RepairTicketPhoto;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LegacyRepairPhotoStorageTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->sandbox = sys_get_temp_dir().'/legacy-photos-'.uniqid();
        $this->app->useStoragePath($this->sandbox.'/storage');
        $this->app->usePublicPath($this->sandbox.'/public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_public_legacy_photo_moves_to_private_storage_and_public_copies_are_removed(): void
    {
        $photo = $this->legacyPhoto('/storage/repair-photos/front-cracked.jpg');
        File::ensureDirectoryExists(storage_path('app/public/repair-photos'));
        File::ensureDirectoryExists(public_path('repair-photos'));
        File::put(storage_path('app/public/repair-photos/front-cracked.jpg'), 'photo-bytes');
        File::put(public_path('repair-photos/front-cracked.jpg'), 'photo-bytes');

        $this->runMigration();

        $this->assertSame('repair-photos/front-cracked.jpg', $photo->fresh()->file_path);
        $this->assertSame('photo-bytes', File::get(storage_path('app/private/repair-photos/front-cracked.jpg')));
        $this->assertFileDoesNotExist(storage_path('app/public/repair-photos/front-cracked.jpg'));
        $this->assertFileDoesNotExist(public_path('repair-photos/front-cracked.jpg'));
    }

    public function test_different_private_file_with_the_same_name_is_kept(): void
    {
        $photo = $this->legacyPhoto('/storage/repair-photos/back.jpg');
        File::ensureDirectoryExists(public_path('repair-photos'));
        File::ensureDirectoryExists(storage_path('app/private/repair-photos'));
        File::put(public_path('repair-photos/back.jpg'), 'legacy-bytes');
        File::put(storage_path('app/private/repair-photos/back.jpg'), 'other-photo');

        $this->runMigration();

        $movedPath = "repair-photos/legacy_{$photo->id}_back.jpg";
        $this->assertSame($movedPath, $photo->fresh()->file_path);
        $this->assertSame('legacy-bytes', File::get(storage_path('app/private/'.$movedPath)));
        $this->assertSame('other-photo', File::get(storage_path('app/private/repair-photos/back.jpg')));
    }

    public function test_photo_with_missing_file_keeps_its_path(): void
    {
        $photo = $this->legacyPhoto('/storage/repair-photos/gone.jpg');

        $this->runMigration();

        $this->assertSame('/storage/repair-photos/gone.jpg', $photo->fresh()->file_path);
    }

    private function legacyPhoto(string $path): RepairTicketPhoto
    {
        return RepairTicketPhoto::query()->create([
            'repair_ticket_id' => RepairTicket::query()->firstOrFail()->id,
            'stage' => 'before',
            'file_path' => $path,
        ]);
    }

    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_12_13_042100_move_legacy_repair_photos_to_private_storage.php');
        $migration->up();
    }
}
