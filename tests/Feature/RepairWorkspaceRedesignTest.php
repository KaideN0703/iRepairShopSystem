<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Part;
use App\Models\RepairQuotation;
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

    public function test_diagnosis_handoff_carries_saved_fields_into_estimate_and_waits_for_a_customer_decision(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->sole();
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_RECEIVED, 'technician_id' => null]);
        $diagnosis = [
            'inspection_form' => '1',
            'findings' => 'Loose LCD connector',
            'recommended_repair' => 'Reconnect and test the LCD',
            'technician_remarks' => 'Private bench note for this device',
            'customer_explanation' => 'We found the cause of the display issue.',
            'inspection_results' => ['powers_on' => 'no', 'sim_sd_removed' => 'not_checked', 'backup_offered' => 'yes'],
        ];

        $estimateUrl = route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'quotation']);
        $this->actingAs($tech)->patch(route('repairs.details', $ticket), $diagnosis)
            ->assertSessionHasNoErrors()->assertRedirect($estimateUrl);

        $ticket->refresh();
        $this->assertSame(RepairTicket::STATUS_DIAGNOSING, $ticket->status);
        $this->assertSame($diagnosis['inspection_results'], $ticket->inspection_results);
        $this->assertSame(0, $ticket->quotations()->count());
        $this->get($estimateUrl)->assertOk()
            ->assertSee('type="hidden" name="identified_problem" value="Loose LCD connector"', false)
            ->assertSee('type="hidden" name="recommended_repair" value="Reconnect and test the LCD"', false);
        $this->get(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()->assertSee($diagnosis['customer_explanation'])->assertDontSee($diagnosis['technician_remarks']);

        $this->post(route('repairs.quotations.store', $ticket), [
            'estimate_version' => 1,
            'identified_problem' => $ticket->findings,
            'recommended_repair' => $ticket->recommended_repair,
            'labor_cost' => 200,
            'decision' => 'Pending',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL, $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->technician_id);
        $quotation = $ticket->fresh()->latestQuotation;
        $this->post(route('portal.quotations.decision', $quotation), [
            'ref' => $ticket->trackingReference(),
            'decision' => 'Approved',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT, $ticket->fresh()->status);
        $this->patch(route('repairs.details', $ticket), ['findings' => 'Attempted edit without assignment'])
            ->assertForbidden();
        $this->assertSame('Loose LCD connector', $ticket->fresh()->findings);
    }

    public function test_diagnosis_requires_confirmed_fields_and_preserves_inspections_when_omitted(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->sole();
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_RECEIVED, 'powers_on' => false]);
        $ticket->device()->update(['type' => 'Laptop']);

        $route = route('repairs.details', $ticket);
        $this->actingAs($tech)->patch($route, ['inspection_form' => '1'])
            ->assertSessionHasErrors(['findings', 'recommended_repair']);
        $this->assertSame(RepairTicket::STATUS_RECEIVED, $ticket->fresh()->status);

        $diagnosis = [
            'inspection_form' => '1',
            'findings' => 'Faulty display cable',
            'recommended_repair' => 'Replace the cable',
        ];
        $this->patch($route, [...$diagnosis, 'inspection_results' => ['sim_sd_removed' => 'not_applicable']])
            ->assertSessionHasNoErrors();
        $this->patch($route, $diagnosis)->assertSessionHasNoErrors();
        $this->assertSame(['sim_sd_removed' => 'not_applicable'], $ticket->fresh()->inspection_results);
        $this->assertFalse($ticket->fresh()->powers_on);
        $this->assertNull($ticket->fresh()->customer_explanation);
        $this->get(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'diagnosis']))
            ->assertOk()->assertSee('Not applicable')
            ->assertSee('Faulty display cable')->assertSee('Replace the cable');
    }

    public function test_estimate_allows_model_mismatches_when_fit_is_confirmed_and_stock_is_available(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->sole();
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_DIAGNOSING]);
        $part = Part::factory()->create(['compatible_model' => 'Other model', 'stock_quantity' => 5]);
        $url = route('repairs.quotations.store', $ticket);
        $estimate = [
            'identified_problem' => 'Faulty charging port',
            'recommended_repair' => 'Replace the charging port',
            'labor_cost' => 200,
            'estimated_parts' => [['part_id' => $part->id, 'quantity' => 1]],
        ];

        $this->actingAs($tech)->post($url, $estimate)->assertSessionHasErrors('parts_confirmed');
        $this->post($url, [
            ...$estimate,
            'parts_confirmed' => '1',
            'estimated_parts' => [['part_id' => $part->id, 'quantity' => 6]],
        ])->assertSessionHasErrors('estimated_parts');
        $this->assertSame(0, $ticket->quotations()->count());

        $this->post($url, $estimate + ['parts_confirmed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame($part->id, $ticket->quotations()->sole()->estimated_parts[0]['part_id']);
        $this->assertSame(5, $part->fresh()->stock_quantity);
    }

    public function test_quoted_parts_require_active_repair_and_compatibility_confirmation_and_are_only_deducted_once(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->sole();
        $otherTech = User::query()->where('email', 'carlo@irepair.com')->sole();
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_DIAGNOSING]);
        $part = Part::factory()->create(['code' => 'WORKBENCH-BATTERY', 'compatible_model' => $ticket->device->brand_model, 'stock_quantity' => 2, 'unit_price' => 850]);

        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'estimate_version' => 1,
            'identified_problem' => 'Faulty battery',
            'recommended_repair' => 'Replace battery',
            'labor_cost' => 200,
            'parts_confirmed' => '1',
            'estimated_parts' => [['part_id' => $part->id, 'quantity' => 2]],
            'decision' => 'Approved',
            'decision_method' => 'In person',
            'approved_total' => '1900.00',
        ])->assertSessionHasNoErrors();
        $quotation = $ticket->fresh()->approvedQuotation;
        $part->update(['compatible_model' => 'A different model']);
        $repairUrl = route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'repair']);
        $this->get($repairUrl)->assertOk()
            ->assertSeeInOrder(['Device Status Progress', 'Repair summary', 'Replacement parts', 'Repair cost'])
            ->assertDontSee('progress-test-results');

        $this->post(route('repairs.claim', $ticket))->assertRedirect($repairUrl);
        $this->actingAs($otherTech)->post(route('repairs.claim', $ticket))->assertSessionHasErrors('technician_id');
        $this->assertSame(1, $ticket->assignments()->count());

        $installation = [
            'approved_estimate_id' => $quotation->id,
            'part_id' => $part->id,
            'part_scope' => 'quoted',
            'quantity' => 1,
            'operation_key' => (string) Str::uuid(),
        ];

        $route = route('repairs.parts.attach', $ticket);
        $this->actingAs($tech)->post($route, $installation)->assertSessionHasErrors('part_id');
        $this->patch(route('repairs.status', $ticket), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertSessionHasNoErrors();
        $this->get($repairUrl)->assertOk()->assertSee('Start Testing');
        $this->patch(route('repairs.status', $ticket), ['status' => RepairTicket::STATUS_QUALITY_CHECK])
            ->assertSessionHasErrors('status');
        $this->assertSame(RepairTicket::STATUS_IN_PROGRESS, $ticket->fresh()->status);
        $this->post($route, $installation)->assertSessionHasErrors('compatibility_confirmed');
        $this->assertSame(2, $part->fresh()->stock_quantity);
        $this->post($route, [...$installation, 'approved_estimate_id' => $quotation->id + 1, 'compatibility_confirmed' => true])
            ->assertSessionHasErrors('part_id');
        $unlisted = Part::factory()->create(['code' => 'WORKBENCH-UNLISTED']);
        $this->post($route, [...$installation, 'part_id' => $unlisted->id, 'part_scope' => null, 'compatibility_confirmed' => true])
            ->assertSessionHasErrors('part_id');

        $installation['compatibility_confirmed'] = true;
        $this->post($route, $installation)->assertSessionHasNoErrors();
        $this->post($route, $installation)->assertSessionHasNoErrors();
        $this->post($route, [...$installation, 'quantity' => 2, 'operation_key' => (string) Str::uuid()])->assertSessionHasErrors('quantity');
        $this->assertSame(1, $part->fresh()->stock_quantity);
        $this->assertSame(1, $ticket->partsUsed()->sole()->quantity);
        $this->assertSame(1, StockMovement::query()->where('repair_ticket_id', $ticket->id)->where('type', 'used')->count());
        $this->assertSame('1900.00', $ticket->fresh()->invoice->total_due);
        $part->update(['stock_quantity' => 0]);
        $this->post($route, [...$installation, 'operation_key' => (string) Str::uuid()])->assertSessionHasErrors('quantity');
        $this->assertSame(0, $part->fresh()->stock_quantity);
        $this->assertSame(1, $ticket->partsUsed()->sole()->quantity);
        $this->get(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()
            ->assertSee('A technician is working on your device.');

        $this->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_AWAITING_PARTS,
            'note' => 'Second battery shipment is delayed.',
        ])->assertSessionHasNoErrors();
        $this->get($repairUrl)->assertOk()
            ->assertSee('Second battery shipment is delayed.')
            ->assertViewHas('deviceProgress', fn (array $progress): bool => collect($progress)->firstWhere('state', 'current')['label'] === 'Waiting for Parts');

        $part->update(['stock_quantity' => 1]);
        $this->patch(route('repairs.status', $ticket), ['status' => RepairTicket::STATUS_IN_PROGRESS])
            ->assertSessionHasNoErrors();
        $this->post($route, [...$installation, 'operation_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->patch(route('repairs.status', $ticket), ['status' => RepairTicket::STATUS_QUALITY_CHECK, 'workspace_tab' => 'repair'])
            ->assertRedirect($repairUrl);
        $this->get($repairUrl)->assertOk()
            ->assertSee('progress-test-results')
            ->assertViewHas('deviceProgress', fn (array $progress): bool => collect($progress)->firstWhere('label', 'Waiting for Parts')['state'] === 'recorded');
    }

    public function test_customer_approval_saves_the_estimate_and_opens_repair_progress_before_assignment(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->sole();
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_DIAGNOSING, 'technician_id' => null]);
        $part = Part::factory()->create(['compatible_model' => $ticket->device->brand_model, 'code' => 'ESTIMATE-APPROVED', 'unit_price' => 500, 'stock_quantity' => 4]);
        $approvedAt = $this->freezeSecond();
        $estimate = [
            'estimate_version' => 1,
            'identified_problem' => 'Damaged display',
            'recommended_repair' => 'Replace display',
            'labor_cost' => '200.00',
            'parts_confirmed' => '1',
            'estimated_parts' => [['part_id' => $part->id, 'quantity' => 1]],
            'decision' => 'Approved',
            'approved_total' => '700.00',
        ];

        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), $estimate)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'repair']));

        $ticket->refresh();
        $quotation = $ticket->quotations()->sole();
        $this->assertSame(RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT, $ticket->status);
        $this->assertSame('700.00', $quotation->estimated_total);
        $this->assertSame(1, $ticket->approved_quotation_version);
        $this->assertSame('Approved', $quotation->approval_status);
        $this->assertSame('Staff Assisted', $quotation->decision_method);
        $this->assertSame($tech->id, $quotation->recorded_by_user_id);
        $this->assertSame($approvedAt->toDateTimeString(), $quotation->decided_at->toDateTimeString());
        $this->assertDatabaseHas('repair_ticket_logs', [
            'repair_ticket_id' => $ticket->id,
            'user_id' => $tech->id,
            'new_status' => RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
        ]);
        $this->assertSame(4, $part->fresh()->stock_quantity);
        $this->assertSame(0, StockMovement::query()->where('repair_ticket_id', $ticket->id)->count());
        $this->patch(route('repairs.status', $ticket), ['status' => RepairTicket::STATUS_IN_PROGRESS])
            ->assertForbidden();
        $this->post(route('repairs.quotations.store', $ticket), $estimate)
            ->assertForbidden();
        $this->assertSame(1, $ticket->quotations()->count());
    }

    public function test_customer_decline_records_the_reason_and_makes_the_device_eligible_for_return(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->sole();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->sole();
        $this->actingAs($tech)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Declined Estimate Customer',
            'mobile' => '0917-555-0171',
            'email' => 'declined.estimate@example.com',
            'address' => 'Makati City',
            'devices' => [['type' => 'Phone', 'brand_model' => 'Test Phone', 'problem_description' => 'Damaged display']],
        ])->assertSessionHasNoErrors();
        $ticket = RepairTicket::query()->whereHas('customer', fn ($query) => $query->where('email', 'declined.estimate@example.com'))->sole();

        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'estimate_version' => 1,
            'identified_problem' => 'Damaged display',
            'recommended_repair' => 'Replace display',
            'labor_cost' => 200,
            'decision' => 'Declined',
            'decision_notes' => 'Customer wants the device returned.',
        ])->assertSessionHasNoErrors()->assertRedirect(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'quotation']));

        $ticket->refresh();
        $this->assertSame(RepairTicket::STATUS_ESTIMATE_DECLINED, $ticket->status);
        $this->assertTrue($ticket->isReturnOutcome());
        $this->assertNull($ticket->invoice);
        $quotation = $ticket->quotations()->sole();
        $this->assertSame('Declined', $quotation->approval_status);
        $this->assertSame('Customer wants the device returned.', $quotation->decision_notes);
        $this->patch(route('repairs.status', $ticket), ['status' => RepairTicket::STATUS_IN_PROGRESS])
            ->assertForbidden();

        $this->actingAs($cashier)->post(route('repair-orders.release', $ticket->repairOrder), [
            'devices' => [$ticket->id],
            'recipient' => $ticket->customer->name,
            'identity_confirmed' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->released_at);
        $this->assertSame(RepairTicket::STATUS_ESTIMATE_DECLINED, $ticket->fresh()->status);
    }

    public function test_waiting_saves_a_pending_estimate_that_the_customer_can_decide_in_the_portal(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->sole();
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_DIAGNOSING, 'technician_id' => null]);

        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'estimate_version' => 1,
            'identified_problem' => 'Damaged display',
            'recommended_repair' => 'Replace display',
            'labor_cost' => 200,
            'decision' => 'Pending',
        ])->assertSessionHasNoErrors()->assertRedirect(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'quotation']));

        $ticket->refresh();
        $quotation = $ticket->quotations()->sole();
        $this->assertSame(RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL, $ticket->status);
        $this->assertTrue($quotation->isPending());
        $this->assertNull($quotation->decided_at);
        $this->post(route('repairs.quotations.store', $ticket), [
            'estimate_version' => 1,
            'identified_problem' => 'Damaged display',
            'recommended_repair' => 'Replace display',
            'labor_cost' => 200,
            'decision' => 'Pending',
        ])->assertSessionHasErrors('estimate_version');
        $this->assertSame(1, $ticket->quotations()->count());
        $this->verifyRepairTracking($ticket);
        $this->post(route('portal.quotations.decision', $quotation), [
            'ref' => $ticket->trackingReference(),
            'decision' => 'Approved',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Customer Portal', $quotation->fresh()->decision_method);
        $this->assertSame(RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT, $ticket->fresh()->status);
    }

    public function test_approval_rejects_a_total_that_no_longer_matches_catalog_prices(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->sole();
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_DIAGNOSING, 'technician_id' => null]);
        $part = Part::factory()->create(['code' => 'ESTIMATE-PRICE-CHANGED', 'compatible_model' => $ticket->device->brand_model, 'unit_price' => 550]);

        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'estimate_version' => 1,
            'identified_problem' => 'Damaged display',
            'recommended_repair' => 'Replace display',
            'labor_cost' => 200,
            'parts_confirmed' => '1',
            'estimated_parts' => [['part_id' => $part->id, 'quantity' => 1]],
            'decision' => 'Approved',
            'decision_method' => 'In person',
            'approved_total' => '700.00',
        ])->assertSessionHasErrors('approved_total');

        $this->assertSame(0, $ticket->quotations()->count());
        $this->assertSame(RepairTicket::STATUS_DIAGNOSING, $ticket->fresh()->status);
    }

    public function test_approval_rejects_an_inventory_part_removed_after_preparing_the_estimate(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->sole();
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_DIAGNOSING]);
        $part = Part::factory()->create(['code' => 'ESTIMATE-PART-REMOVED', 'unit_price' => 500]);
        $part->delete();

        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'estimate_version' => 1,
            'identified_problem' => 'Damaged display',
            'recommended_repair' => 'Replace display',
            'parts_confirmed' => '1',
            'parts_cost' => 500,
            'labor_cost' => 200,
            'estimated_parts' => [['part_id' => $part->id, 'quantity' => 1]],
            'decision' => 'Approved',
            'decision_method' => 'In person',
            'approved_total' => '700.00',
        ])->assertSessionHasErrors('estimated_parts');

        $this->assertSame(0, $ticket->quotations()->count());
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
            'parts_confirmed' => '1',
            'parts_summary' => 'ReadmeTab digitizer',
            'parts_cost' => '1200.00',
            'labor_cost' => '350.00',
        ])->assertRedirect();

        $this->actingAs($techA)->post(route('repairs.quotations.store', $laptop), [
            'identified_problem' => 'Broken right display hinge',
            'recommended_repair' => 'Re-mount hinge assembly (labor only)',
            'parts_confirmed' => '1',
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
            ->assertSee('Repair order '.$order->reference_number)
            ->assertSee('2 registered devices')
            ->assertSee('ReadmeTab')
            ->assertSee('ASUS Vivobook')
            ->assertSee('Intake &amp; Diagnosis', false)
            ->assertSee('Repair Estimate')
            ->assertSee('Repair')
            ->assertSee('Photos &amp; Messages', false)
            ->assertSee('History')
            ->assertSee('Start Repair')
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

    public function test_controlled_quality_checking_workflow_for_a_zero_cost_labor_only_repair(): void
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

        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Loose battery ribbon cable',
            'recommended_repair' => 'Re-seat connector under warranty',
            'repair_type' => 'labor',
            'parts_confirmed' => '1',
            'parts_cost' => '0',
            'labor_cost' => '0',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $quote = $ticket->fresh()->latestQuotation;
        $this->assertSame('0.00', $quote->estimated_total);
        $this->assertNull($quote->diagnosis_notes);

        // Approve & claim
        $this->actingAs($tech)->post(route('repairs.quotations.decision', [$ticket, $quote]), [
            'decision' => 'Approved',
        ])->assertRedirect(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'repair']));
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
        $this->get(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'history']))
            ->assertOk()
            ->assertSeeInOrder(['Device Status Progress', 'Intake &amp; Diagnosis', 'Repair Estimate', 'Repair Progress', 'Photos &amp; Messages', 'History'], false)
            ->assertViewHas('deviceProgress', fn (array $progress): bool => collect($progress)->firstWhere('state', 'current')['label'] === 'Testing')
            ->assertViewHas('deviceProgress', fn (array $progress): bool => array_column($progress, 'label') === [
                'Received', 'Diagnosing', 'Waiting for Parts', 'Under Repair', 'Testing', 'Ready for Pickup', 'Completed', 'Released',
            ])
            ->assertViewHas('deviceProgress', fn (array $progress): bool => collect($progress)->firstWhere('label', 'Waiting for Parts')['state'] === 'optional')
            ->assertSee('Not needed');

        // Customer sees the actual workshop milestone.
        $this->get(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()
            ->assertViewHas('tracking', fn (array $tracking): bool => $tracking['current']['label'] === 'Testing')
            ->assertDontSee('role="progressbar"', false);

        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
            'work_performed' => 'Re-seated battery connector and verified boot stability.',
            'quality_checked' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(RepairTicket::STATUS_READY_FOR_PICKUP, $ticket->fresh()->status);
        $this->assertSame(0, StockMovement::query()->where('repair_ticket_id', $ticket->id)->count());
        $this->get(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'repair']))
            ->assertOk()
            ->assertViewHas('deviceProgress', fn (array $progress): bool => collect($progress)->firstWhere('state', 'current')['label'] === 'Ready for Pickup');

        // Manager cannot mutate diagnosis or schedule
        $this->actingAs($manager)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee('Operations Manager')
            ->assertDontSee('Save schedule');
    }

    public function test_quotation_builder_uses_live_inventory_part_prices_without_deducting_stock(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $ticket = RepairTicket::factory()->create([
            'status' => RepairTicket::STATUS_DIAGNOSING,
            'technician_id' => null,
        ]);
        $screen = Part::factory()->create([
            'code' => 'LCD-EST-01', 'compatible_model' => $ticket->device->brand_model,
            'name' => 'Samsung A54 OLED Assembly',
            'unit_price' => 2450.00,
            'stock_quantity' => 4,
        ]);
        $battery = Part::factory()->create([
            'code' => 'BAT-EST-01', 'compatible_model' => $ticket->device->brand_model,
            'name' => 'Samsung A54 Battery Pack',
            'unit_price' => 850.00,
            'stock_quantity' => 3,
        ]);

        $this->actingAs($tech)->patch(route('repairs.details', $ticket), [
            'inspection_form' => '1',
            'findings' => 'Cracked OLED panel and swollen battery',
            'recommended_repair' => 'Replace OLED assembly and battery pack',
        ])->assertRedirect(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'quotation']));

        $this->actingAs($tech)->get(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'quotation']))
            ->assertOk()
            ->assertSee('Repair Estimate')
            ->assertSee('id="q-part-picker"', false)
            ->assertSee('Samsung A54 OLED Assembly')
            ->assertSee('2,450.00');

        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Cracked OLED panel and swollen battery',
            'recommended_repair' => 'Replace OLED assembly and battery pack',
            'parts_confirmed' => '1',
            'parts_cost' => 1.00, // tampered client value must be ignored in favor of real inventory prices
            'labor_cost' => 600.00,
            'service_fee' => 0,
            'discount' => 0,
            'estimated_parts' => [
                ['part_id' => $screen->id, 'quantity' => 1],
                ['part_id' => $battery->id, 'quantity' => 2],
            ],
        ])->assertSessionHasNoErrors();

        $quotation = $ticket->fresh()->latestQuotation;
        $this->assertNotNull($quotation);
        // 2450 * 1 + 850 * 2 = 4150.00
        $this->assertSame('4150.00', (string) $quotation->parts_cost);
        $this->assertSame('4750.00', (string) $quotation->estimated_total);
        $this->assertStringContainsString('Samsung A54 OLED Assembly ×1 (₱2,450.00)', (string) $quotation->parts_summary);
        $this->assertStringContainsString('Samsung A54 Battery Pack ×2 (₱1,700.00)', (string) $quotation->parts_summary);

        // Inventory stock must NOT be deducted during diagnosis/quotation!
        $this->assertSame(4, $screen->fresh()->stock_quantity);
        $this->assertSame(3, $battery->fresh()->stock_quantity);
        $this->assertSame(0, StockMovement::query()->where('repair_ticket_id', $ticket->id)->count());

        // Customer portal shows itemized real parts & total
        $this->get(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()
            ->assertSee('Samsung A54 OLED Assembly ×1 (₱2,450.00)')
            ->assertSee('4,150.00')
            ->assertSee('4,750.00');
    }

    public function test_parts_replacement_estimate_without_any_part_is_rejected(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $ticket = RepairTicket::factory()->create([
            'status' => RepairTicket::STATUS_DIAGNOSING,
            'technician_id' => null,
            'findings' => 'Damaged LCD screen',
            'recommended_repair' => 'Replace LCD assembly',
        ]);

        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Damaged LCD screen',
            'recommended_repair' => 'Replace LCD assembly',
            'repair_type' => 'parts',
            'parts_cost' => '0.00',
            'labor_cost' => 500.00,
            'decision' => 'Pending',
            'estimate_version' => 1,
        ])->assertSessionHasErrors('estimated_parts');

        $this->assertSame(0, $ticket->quotations()->count());
        $this->assertSame(RepairTicket::STATUS_DIAGNOSING, $ticket->fresh()->status);
    }

    public function test_estimate_validates_stock_supports_labor_only_and_carries_parts_forward_to_repair_progress(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $ticket = RepairTicket::factory()->create([
            'status' => RepairTicket::STATUS_DIAGNOSING,
            'technician_id' => null,
            'findings' => 'Damaged LCD screen',
            'recommended_repair' => 'Replace LCD assembly',
        ]);
        $lcd = Part::factory()->create([
            'code' => 'LCD-CARRY-01',
            'name' => 'Tecno Camon 20 Pro LCD',
            'cost_price' => 500.00,
            'markup_percent' => 10.00,
            'unit_price' => 550.00,
            'stock_quantity' => 2,
        ]);

        // Requesting more than available inventory must fail validation
        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Damaged LCD screen',
            'recommended_repair' => 'Replace LCD assembly',
            'repair_type' => 'parts',
            'labor_cost' => 200.00,
            'estimated_parts' => [
                ['part_id' => $lcd->id, 'quantity' => 5],
            ],
        ])->assertSessionHasErrors('estimated_parts');

        // Approved estimate with real selling price (₱550 + ₱200 = ₱750) redirects to Repair Progress & does NOT deduct stock yet
        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Damaged LCD screen',
            'recommended_repair' => 'Replace LCD assembly',
            'repair_type' => 'parts',
            'parts_confirmed' => '1',
            'labor_cost' => 200.00,
            'estimate_version' => 1,
            'decision' => 'Approved',
            'decision_method' => RepairQuotation::STAFF_APPROVAL_METHODS[0],
            'approved_total' => 750.00,
            'estimated_parts' => [
                ['part_id' => $lcd->id, 'quantity' => 1],
            ],
        ])->assertRedirect(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'repair']));

        $quotation = $ticket->fresh()->approvedQuotation;
        $this->assertNotNull($quotation);
        $this->assertSame('550.00', (string) $quotation->parts_cost);
        $this->assertSame('750.00', (string) $quotation->estimated_total);
        $this->assertCount(1, $quotation->estimated_parts);
        $this->assertSame($lcd->id, $quotation->estimated_parts[0]['part_id']);
        $this->assertSame(2, $lcd->fresh()->stock_quantity);

        // Assign technician & start repair -> Repair Progress shows carried-forward part with one-click Install Part button
        $this->actingAs($manager)->post(route('repairs.assign', $ticket), [
            'technician_id' => $tech->id,
        ])->assertRedirect();

        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_IN_PROGRESS,
        ])->assertSessionHasNoErrors();

        $this->actingAs($tech)->get(route('repairs.show', ['repairTicket' => $ticket, 'tab' => 'repair']))
            ->assertOk()
            ->assertSee('Tecno Camon 20 Pro LCD')
            ->assertSee('Install Part');

        // Labor-only repair type ignores any parts and sets parts_cost to 0
        $laborTicket = RepairTicket::factory()->create([
            'status' => RepairTicket::STATUS_DIAGNOSING,
            'technician_id' => null,
        ]);
        $this->actingAs($tech)->post(route('repairs.quotations.store', $laborTicket), [
            'identified_problem' => 'Loose ribbon cable',
            'recommended_repair' => 'Re-seat connector',
            'repair_type' => 'labor',
            'parts_cost' => 999.00,
            'labor_cost' => 300.00,
            'estimated_parts' => [
                ['part_id' => $lcd->id, 'quantity' => 1],
            ],
        ])->assertSessionHasNoErrors();

        $laborQuote = $laborTicket->fresh()->latestQuotation;
        $this->assertSame('0.00', (string) $laborQuote->parts_cost);
        $this->assertNull($laborQuote->estimated_parts);
        $this->assertSame('300.00', (string) $laborQuote->estimated_total);
    }
}
