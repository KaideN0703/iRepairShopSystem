<?php

namespace Tests\Feature;

use App\Models\RepairTicket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardClosedRepairsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_closed_group_counts_and_lists_closed_repairs_matching_the_search(): void
    {
        $released = RepairTicket::factory()->create(['ticket_number' => 'RS-8801', 'status' => RepairTicket::STATUS_RELEASED, 'released_at' => now()]);
        $released->customer->update(['name' => 'Closedcase Customer']);
        RepairTicket::factory()->create(['ticket_number' => 'RS-8802', 'status' => RepairTicket::STATUS_CANCELLED]);
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();

        $response = $this->actingAs($manager)
            ->get(route('dashboard', ['group' => 'Released / Closed', 'q' => 'Closedcase']))
            ->assertOk()
            ->assertSee('RS-8801')
            ->assertDontSee('RS-8802');

        $closedTile = collect($response->viewData('groupTiles'))->firstWhere('label', 'Released / Closed');
        $this->assertSame(1, $closedTile['count']);
        $this->assertSame(RepairTicket::query()->whereIn('status', [RepairTicket::STATUS_RELEASED, ...RepairTicket::RETURN_STATUSES])->count(), $response->viewData('totalInPool'));
    }

    public function test_open_queue_leaves_out_closed_repairs(): void
    {
        RepairTicket::factory()->create(['ticket_number' => 'RS-8803', 'status' => RepairTicket::STATUS_RELEASED, 'released_at' => now()]);
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();

        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('RS-8803');
    }
}
