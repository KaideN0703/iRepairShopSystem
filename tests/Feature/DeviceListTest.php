<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\RepairTicket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_technician_sees_only_their_repairs_in_device_counts_and_search(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $otherTech = User::query()->where('role', 'Technician')->whereKeyNot($tech->id)->firstOrFail();
        $device = Device::factory()->create(['brand_model' => 'Listcheck Phone X']);
        RepairTicket::factory()->create(['ticket_number' => 'RS-7701', 'device_id' => $device->id, 'customer_id' => $device->customer_id, 'technician_id' => $tech->id]);
        RepairTicket::factory()->create(['ticket_number' => 'RS-7702', 'device_id' => $device->id, 'customer_id' => $device->customer_id, 'technician_id' => $otherTech->id]);
        $hiddenDevice = Device::factory()->create(['brand_model' => 'Listcheck Hidden Tablet']);
        RepairTicket::factory()->create(['ticket_number' => 'RS-7703', 'device_id' => $hiddenDevice->id, 'customer_id' => $hiddenDevice->customer_id, 'technician_id' => $otherTech->id]);

        $response = $this->actingAs($tech)
            ->get(route('devices.index', ['q' => 'Listcheck']))
            ->assertOk()
            ->assertSee('Listcheck Phone X')
            ->assertDontSee('Listcheck Hidden Tablet');

        $row = $response->viewData('deviceRows')->sole();
        $this->assertSame(1, $row['repairs_count']);
        $this->assertSame('RS-7701', $row['latest_ticket']->ticket_number);

        $this->actingAs($tech)
            ->get(route('devices.index', ['q' => 'RS-7703']))
            ->assertOk()
            ->assertDontSee('Listcheck Hidden Tablet');
    }
}
