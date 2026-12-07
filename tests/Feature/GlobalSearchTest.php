<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\RepairTicket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_technician_finds_their_own_repair_but_not_one_on_another_technicians_bench(): void
    {
        $jun = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $otherTechnician = User::query()->where('role', 'Technician')->whereKeyNot($jun->id)->firstOrFail();
        $ownRepair = RepairTicket::factory()->create(['ticket_number' => 'RS-7101', 'technician_id' => $jun->id, 'status' => 'In Progress']);
        $otherRepair = RepairTicket::factory()->create(['ticket_number' => 'RS-7102', 'technician_id' => $otherTechnician->id, 'status' => 'In Progress']);

        $this->actingAs($jun)
            ->getJson(route('search.global', ['q' => 'RS-710']))
            ->assertOk()
            ->assertJsonFragment(['url' => route('repairs.show', $ownRepair)])
            ->assertJsonMissing(['url' => route('repairs.show', $otherRepair)])
            ->assertJsonMissing(['label' => 'Invoices']);
    }

    public function test_cashier_search_offers_counter_records_and_no_workshop_records(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $invoice = Invoice::query()->where('invoice_number', 'INV-2041')->firstOrFail();
        $invoice->update(['payment_status' => 'Paid', 'paid_at' => now()]);

        $response = $this->actingAs($cashier)
            ->getJson(route('search.global', ['q' => $invoice->customer->name]))
            ->assertOk()
            ->assertJsonFragment(['url' => route('invoices.show', $invoice)]);

        $this->assertSame([], array_diff(array_column($response->json('groups'), 'label'), ['Repair orders', 'Invoices']));
    }

    public function test_wildcard_characters_are_matched_literally(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        Customer::factory()->create(['name' => 'Ana Reyes']);

        $this->actingAs($admin)
            ->getJson(route('search.global', ['q' => '%%']))
            ->assertOk()
            ->assertExactJson(['groups' => []]);
    }

    public function test_search_needs_at_least_two_characters(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $this->actingAs($admin)
            ->getJson(route('search.global', ['q' => 'a']))
            ->assertJsonValidationErrors(['q' => 'The q field must be at least 2 characters.']);
    }

    public function test_guests_cannot_search(): void
    {
        $this->getJson(route('search.global', ['q' => 'RS-2041']))->assertUnauthorized();
    }
}
