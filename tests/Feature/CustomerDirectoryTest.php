<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\RepairTicket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_search_matches_a_saved_address_and_shows_device_and_repair_counts(): void
    {
        $ticket = RepairTicket::factory()->create();
        $ticket->customer->update(['name' => 'Address Match Customer']);
        $ticket->customer->addresses()->create(['label' => 'Office', 'address' => 'Unit 5 Kalayaan Tower']);
        Customer::factory()->create(['name' => 'Other Customer']);
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $response = $this->actingAs($tech)
            ->get(route('customers.index', ['q' => 'Kalayaan']))
            ->assertOk()
            ->assertSee('Address Match Customer')
            ->assertDontSee('Other Customer');

        $listed = $response->viewData('customers')->sole();
        $this->assertSame(1, $listed->repair_tickets_count);
        $this->assertSame(1, $listed->devices_count);
    }

    public function test_directory_shows_25_customers_per_page(): void
    {
        foreach (range(1, 26) as $number) {
            Customer::factory()->create(['name' => sprintf('Zz Paged %02d', $number)]);
        }
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $this->actingAs($tech)
            ->get(route('customers.index', ['q' => 'Zz Paged']))
            ->assertOk()
            ->assertSee('Zz Paged 25')
            ->assertDontSee('Zz Paged 26');
    }
}
