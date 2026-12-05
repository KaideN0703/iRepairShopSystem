<?php

namespace Tests;

use App\Models\RepairTicket;
use App\Models\RolePermission;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function verifyRepairTracking(RepairTicket $ticket): void
    {
        $reference = $ticket->trackingReference();
        $this->get(route('portal.track', ['ref' => $reference]))->assertOk();
    }

    protected function setUp(): void
    {
        parent::setUp();

        RolePermission::clearCache();
    }
}
