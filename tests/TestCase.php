<?php

namespace Tests;

use App\Models\RepairTicket;
use App\Models\RolePermission;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function verifyRepairTracking(RepairTicket $ticket): void
    {
        $reference = $ticket->trackingReference();
        if ($ticket->repair_order_id === null) {
            $this->post(route('portal.access.verify'), ['ref' => $reference, 'phone' => $ticket->customer->mobile])
                ->assertSessionHasNoErrors();
        }
        $this->get(route('portal.track', ['ref' => $reference]))->assertOk();
    }

    protected function setUp(): void
    {
        parent::setUp();

        RolePermission::clearCache();
        $this->useIsolatedStorageDirectory();
    }

    /**
     * Point storage_path() and the local/public disks at a throwaway directory so files written by
     * the code under test (database backups, repair photos, attachments) never land in real storage.
     */
    private function useIsolatedStorageDirectory(): void
    {
        $storagePath = sys_get_temp_dir().'/irepairlink-tests/'.Str::uuid();
        File::ensureDirectoryExists($storagePath.'/app');

        $this->app->useStoragePath($storagePath);
        Storage::fake('local');
        Storage::fake('public');
        $this->beforeApplicationDestroyed(static fn () => File::deleteDirectory($storagePath));
    }
}
