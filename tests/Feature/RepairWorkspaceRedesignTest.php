<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\RepairTicket;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RepairWorkspaceRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_multi_device_master_detail_workspace_and_consolidated_quotation(): void
    {
        $techA = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $techB = User::query()->where('email', 'carlo@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();

        $this->actingAs($techA)->post(route('repairs.store'), [
            'intake_key' => (string) Str::uuid(),
            'customer_mode' => 'new',
            'name' => 'Elena Multi Owner',
            'mobile' => '0917-555-8899',
            'email' => 'elena.multi@example.com',
            'address' => 'Cotabato City',
            'devices' => [
                ['type' => 'Tablet', 'brand_model' => 'ReadmeTab', 'problem_description' => 'Cracked glass'],
                ['type' => 'Laptop', 'brand_model' => 'ASUS Vivobook', 'problem_description' => 'Loose hinge'],
            ],
        ])->assertRedirect();

        $order = Customer::query()->where('email', 'elena.multi@example.com')->sole()->repairOrders()->sole();
        [$tablet, $laptop] = $order->jobs()->get()->all();

        // Prepare independent quotations on each device
        $this->actingAs($techA)->post(route('repairs.quotations.store', $tablet), [
            'identified_problem' => 'Shattered digitizer glass',
            'recommended_repair' => 'Replace touch glass assembly',
            'parts_summary' => 'ReadmeTab digitizer',
            'parts_cost' => '1200.00',
            'labor_cost' => '350.00',
        ])->assertRedirect();

        $this->actingAs($techA)->post(route('repairs.quotations.store', $laptop), [
            'identified_problem' => 'Broken right display hinge',
            'recommended_repair' => 'Re-mount hinge assembly (labor only)',
            'parts_cost' => '0.00',
            'labor_cost' => '500.00',
        ])->assertRedirect();

        // Approve only tablet, decline laptop
        $this->actingAs($techA)->post(route('repairs.quotations.decision', [$tablet, $tablet->fresh()->latestQuotation]), [
            'decision' => 'Approved',
        ])->assertRedirect();
        $this->actingAs($techA)->post(route('repairs.quotations.decision', [$laptop, $laptop->fresh()->latestQuotation]), [
            'decision' => 'Declined',
        ])->assertRedirect();

        // Manager assigns Tech A to tablet -> workspace shows master-detail list, 5 tabs, and contextual Start repair action
        $this->actingAs($manager)->post(route('repairs.assign', $tablet), [
            'technician_id' => $techA->id,
        ])->assertRedirect();

        $this->actingAs($techA)
            ->get(route('repairs.show', $tablet))
            ->assertOk()
            ->assertSee('Repair #'.$order->reference_number)
            ->assertSee('2 registered devices')
            ->assertSee('ReadmeTab')
            ->assertSee('ASUS Vivobook')
            ->assertSee('Intake &amp; Diagnosis', false)
            ->assertSee('Quotation')
            ->assertSee('Repair')
            ->assertSee('Photos &amp; Messages', false)
            ->assertSee('History')
            ->assertSee('Start repair')
            ->assertSee('Consolidated quotation')
            ->assertDontSee('Update repair progress');

        // Consolidated printable quotation shows both devices and approved vs declined status
        $this->actingAs($manager)
            ->get(route('repair-orders.quotation', $order))
            ->assertOk()
            ->assertSee($order->reference_number)
            ->assertSee('ReadmeTab')
            ->assertSee('ASUS Vivobook')
            ->assertSee('1,550.00');

        // Inventory staff cannot access consolidated quotation
        $this->actingAs($inventory)
            ->get(route('repair-orders.quotation', $order))
            ->assertForbidden();

        // Reassigning without reason fails; with reason succeeds
        $this->actingAs($manager)->post(route('repairs.assign', $tablet), [
            'technician_id' => $techB->id,
        ])->assertSessionHasErrors('reason');

        $this->actingAs($manager)->post(route('repairs.assign', $tablet), [
            'technician_id' => $techB->id,
            'reason' => 'Rebalancing tablet queue',
        ])->assertRedirect();

        $this->assertSame($techB->id, $tablet->fresh()->technician_id);
    }

    public function test_controlled_quality_checking_workflow_labor_only_repair_and_zero_cost_justification(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();

        $this->actingAs($tech)->post(route('repairs.store'), [
            'intake_key' => (string) Str::uuid(),
            'customer_mode' => 'new',
            'name' => 'Single Device Owner',
            'mobile' => '0917-333-4455',
            'email' => 'single.device@example.com',
            'address' => 'Cotabato City',
            'devices' => [
                ['type' => 'Phone', 'brand_model' => 'Galaxy S24', 'problem_description' => 'Loose battery connector'],
            ],
        ])->assertRedirect();

        $ticket = Customer::query()->where('email', 'single.device@example.com')->sole()->repairTickets()->sole();

        // Single-device order omits multi-device selector list
        $this->actingAs($tech)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee('Start diagnosing')
            ->assertDontSee('registered devices');

        // Move Received -> Diagnosing
        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_DIAGNOSING,
        ])->assertRedirect();
        $this->assertSame(RepairTicket::STATUS_DIAGNOSING, $ticket->fresh()->status);

        // Zero-cost quotation requires justification
        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Loose battery ribbon cable',
            'recommended_repair' => 'Re-seat connector under warranty',
            'parts_cost' => '0',
            'labor_cost' => '0',
        ])->assertSessionHasErrors('zero_cost_reason');

        // Zero-cost quotation with justification succeeds
        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Loose battery ribbon cable',
            'recommended_repair' => 'Re-seat connector under warranty',
            'parts_cost' => '0',
            'labor_cost' => '0',
            'zero_cost_reason' => 'Complimentary re-seating under 30-day warranty',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $quote = $ticket->fresh()->latestQuotation;
        $this->assertStringContainsString('Complimentary re-seating under 30-day warranty', (string) $quote->diagnosis_notes);

        // Approve & claim
        $this->actingAs($tech)->post(route('repairs.quotations.decision', [$ticket, $quote]), [
            'decision' => 'Approved',
        ])->assertRedirect();
        $this->actingAs($tech)->post(route('repairs.claim', $ticket))->assertRedirect();
        $this->assertSame(RepairTicket::STATUS_ASSIGNED, $ticket->fresh()->status);

        // Invalid jump directly from Assigned -> Ready for Pickup is blocked on backend
        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
            'work_performed' => 'Skipped steps',
            'quality_checked' => '1',
        ])->assertSessionHasErrors('status');

        // Valid controlled progression: Assigned -> In Progress -> Quality Checking (Testing) -> Ready for Pickup (labor-only, no parts deducted)
        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_IN_PROGRESS,
        ])->assertSessionHasNoErrors();

        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_QUALITY_CHECK,
        ])->assertSessionHasNoErrors();
        $this->assertSame(RepairTicket::STATUS_QUALITY_CHECK, $ticket->fresh()->status);

        // Customer portal shows Quality Checking and 84%
        $this->get(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()
            ->assertSee('Quality Checking')
            ->assertSee('84%');

        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
            'work_performed' => 'Re-seated battery connector and verified boot stability.',
            'quality_checked' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(RepairTicket::STATUS_READY_FOR_PICKUP, $ticket->fresh()->status);
        $this->assertSame(0, StockMovement::query()->where('repair_ticket_id', $ticket->id)->count());

        // Manager cannot mutate diagnosis or schedule
        $this->actingAs($manager)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee('Operations Manager')
            ->assertDontSee('Save schedule');
    }
}
