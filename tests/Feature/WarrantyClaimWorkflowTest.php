<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class WarrantyClaimWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
    }

    private function staff(string $prefix): User
    {
        return User::query()->where('email', $prefix.'@irepair.com')->firstOrFail();
    }

    /**
     * Helper: Create a released multi-device repair order with independent release dates.
     *
     * @return array{RepairOrder, RepairTicket, RepairTicket}
     */
    private function createMultiDeviceReleasedOrder(Carbon $device1ReleaseDate, Carbon $device2ReleaseDate): array
    {
        $tech = $this->staff('jun');
        $manager = $this->staff('lea');
        $cashier = $this->staff('cashier');

        $this->travelTo($device1ReleaseDate->copy()->subDay());

        $this->actingAs($tech)->post(route('repairs.store'), [
            'intake_key' => (string) Str::uuid(),
            'customer_mode' => 'new',
            'name' => 'Warranty Test Customer',
            'mobile' => '09171239988',
            'email' => 'warranty.customer@example.com',
            'address' => 'Cotabato City',
            'devices' => [
                ['type' => 'Phone', 'brand_model' => 'iPhone 12', 'problem_description' => 'Cracked OLED screen'],
                ['type' => 'Tablet', 'brand_model' => 'Samsung Tab S7', 'problem_description' => 'Battery drains rapidly'],
            ],
        ])->assertSessionHasNoErrors();

        $order = Customer::query()->where('email', 'warranty.customer@example.com')->sole()->repairOrders()->sole();
        [$device1, $device2] = $order->jobs()->get()->all();

        foreach ([[$device1, 'LCD replacement', '2500.00'], [$device2, 'Battery replacement', '1500.00']] as [$job, $repairDesc, $cost]) {
            $this->actingAs($tech)->post(route('repairs.quotations.store', $job), [
                'identified_problem' => $job->problem_description,
                'recommended_repair' => $repairDesc,
                'parts_confirmed' => '1',
                'parts_cost' => '1000.00',
                'labor_cost' => (string) ((float) $cost - 1000.0),
            ])->assertSessionHasNoErrors();
            $this->actingAs($manager)->post(route('repairs.quotations.decision', [$job, $job->fresh()->latestQuotation]), ['decision' => 'Approved'])->assertSessionHasNoErrors();
            $this->actingAs($manager)->post(route('repairs.assign', $job), ['technician_id' => $tech->id])->assertSessionHasNoErrors();
            $this->actingAs($tech)->patch(route('repairs.status', $job), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertSessionHasNoErrors();
            $this->actingAs($tech)->patch(route('repairs.status', $job), ['status' => RepairTicket::STATUS_QUALITY_CHECK])->assertSessionHasNoErrors();
            $this->actingAs($tech)->patch(route('repairs.status', $job), [
                'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
                'quality_checked' => '1',
                'work_performed' => $repairDesc.' completed.',
            ])->assertSessionHasNoErrors();
        }

        // Release Device 1 on device1ReleaseDate
        $this->travelTo($device1ReleaseDate);
        $this->actingAs($cashier)->post(route('repair-orders.pay', $order), [
            'devices' => [$device1->id],
            'payment_method' => 'Cash',
            'amount_received' => '2500.00',
        ])->assertSessionHasNoErrors();
        $this->actingAs($cashier)->post(route('repair-orders.release', $order), [
            'devices' => [$device1->id],
            'recipient' => 'Warranty Test Customer',
            'identity_confirmed' => '1',
        ])->assertSessionHasNoErrors();

        // Release Device 2 on device2ReleaseDate (independent warranty clock!)
        $this->travelTo($device2ReleaseDate);
        $this->actingAs($cashier)->post(route('repair-orders.pay', $order), [
            'devices' => [$device2->id],
            'payment_method' => 'Cash',
            'amount_received' => '1500.00',
        ])->assertSessionHasNoErrors();
        $this->actingAs($cashier)->post(route('repair-orders.release', $order), [
            'devices' => [$device2->id],
            'recipient' => 'Warranty Test Customer',
            'identity_confirmed' => '1',
        ])->assertSessionHasNoErrors();

        return [$order->fresh(), $device1->fresh('warranty'), $device2->fresh('warranty')];
    }

    public function test_warranty_lookup_shows_no_coverage_term_before_release(): void
    {
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_RECEIVED]);

        $this->actingAs($this->staff('cashier'))
            ->getJson(route('warranty.lookup', ['q' => $ticket->ticket_number]))
            ->assertOk()
            ->assertJsonPath('devices.0.warranty_id', null)
            ->assertJsonPath('devices.0.duration_days', null)
            ->assertJsonPath('devices.0.remaining_label', 'Not released');
    }

    public function test_complete_cashier_to_technician_to_cashier_active_warranty_workflow_with_inventory_and_no_renewal(): void
    {
        $cashier = $this->staff('cashier');
        $tech = $this->staff('jun');
        $part = Part::query()->where('code', 'P-006')->firstOrFail();
        $initialStock = $part->stock_quantity;

        $releaseDay = Carbon::parse('2026-12-05 10:00:00');
        [$order, $iphone, $tablet] = $this->createMultiDeviceReleasedOrder($releaseDay, $releaseDay->copy()->addDays(3));

        // 1. Verify independent 7-day warranties per device in multi-device repair order
        $iphoneWarranty = $iphone->warranty;
        $tabletWarranty = $tablet->warranty;
        $this->assertNotNull($iphoneWarranty);
        $this->assertNotNull($tabletWarranty);
        $this->assertSame(7, $iphoneWarranty->durationDays());
        $this->assertSame('2026-12-05', $iphoneWarranty->starts_at->toDateString());
        $this->assertSame('2026-12-12', $iphoneWarranty->expires_at->toDateString());
        $this->assertSame('2026-12-08', $tabletWarranty->starts_at->toDateString());
        $this->assertSame('2026-12-15', $tabletWarranty->expires_at->toDateString());

        // 2. Cashier looks up repair order via AJAX endpoint (multi-device lookup)
        $this->travelTo(Carbon::parse('2026-12-09 14:00:00'));
        $lookup = $this->actingAs($cashier)->getJson(route('warranty.lookup', ['q' => $order->reference_number]));
        $lookup->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('customer.name', 'Warranty Test Customer')
            ->assertJsonPath('registered_devices', 2)
            ->assertJsonPath('devices.0.warranty_status', 'Active')
            ->assertJsonPath('devices.0.duration_days', 7);

        // 3. Cashier registers warranty claim for iPhone 12
        $this->actingAs($cashier)->post(route('warranty.claims.store'), [
            'warranty_id' => $iphoneWarranty->id,
            'issue_description' => 'The screen suddenly stopped responding to touch.',
            'physical_condition' => 'No new scratches or cracks.',
            'received_accessories' => 'Clear silicone case',
        ])->assertSessionHasNoErrors();

        $claim = WarrantyClaim::query()->where('warranty_id', $iphoneWarranty->id)->sole();
        $this->assertSame(WarrantyClaim::STATUS_PENDING_INSPECTION, $claim->status);
        $this->assertTrue($claim->is_within_warranty);
        $this->assertSame(3, $claim->remaining_days_at_submission);
        $this->assertFalse($claim->is_expired_exception);
        $this->assertSame($iphone->device_id, $claim->device_id);
        $this->assertSame(0.0, (float) $claim->amount_due);

        // 4. Duplicate active warranty claim for same device MUST be blocked
        $this->actingAs($cashier)->post(route('warranty.claims.store'), [
            'warranty_id' => $iphoneWarranty->id,
            'issue_description' => 'Duplicate complaint',
        ])->assertSessionHasErrors('warranty_id');

        // 5. Cashier page renders clean 3-function UI without technical controls
        $this->actingAs($cashier)->get(route('warranty.index'))
            ->assertOk()
            ->assertSee('Warranty Claims')
            ->assertSee('+ New Claim')
            ->assertSee($claim->claim_number);
        $this->actingAs($cashier)->get(route('warranty.claims.show', $claim))
            ->assertOk()
            ->assertDontSee('Approve warranty repair')
            ->assertDontSee('Consume part from inventory');

        // 6. Technician starts inspection, approves covered warranty repair, starts repair
        $this->actingAs($tech)->post(route('warranty.claims.start-inspection', $claim))->assertSessionHasNoErrors();
        $this->assertSame(WarrantyClaim::STATUS_UNDER_INSPECTION, $claim->fresh()->status);

        $this->actingAs($tech)->post(route('warranty.claims.inspect', $claim), [
            'inspection_findings' => 'Replacement LCD digitizer flex defective; no physical damage.',
            'eligibility_decision' => WarrantyClaim::ELIGIBILITY_COVERED,
        ])->assertSessionHasNoErrors();
        $this->assertSame(WarrantyClaim::STATUS_APPROVED, $claim->fresh()->status);
        // Stock NOT deducted on approval!
        $this->assertSame($initialStock, $part->fresh()->stock_quantity);

        $this->actingAs($tech)->post(route('warranty.claims.start-repair', $claim))->assertSessionHasNoErrors();
        $this->assertSame(WarrantyClaim::STATUS_IN_PROGRESS, $claim->fresh()->status);

        // 7. Technician consumes replacement part from inventory -> stock deducts, ₱0.00 customer charge
        $opKey = (string) Str::uuid();
        $this->actingAs($tech)->post(route('warranty.claims.parts.attach', $claim), [
            'part_id' => $part->id,
            'quantity' => 1,
            'operation_key' => $opKey,
        ])->assertSessionHasNoErrors();

        $this->assertSame($initialStock - 1, $part->fresh()->stock_quantity);
        $claimPart = $claim->partsUsed()->sole();
        $this->assertSame(0.0, (float) $claimPart->unit_price);
        $this->assertTrue(
            StockMovement::query()
                ->where('warranty_claim_id', $claim->id)
                ->where('repair_ticket_id', $iphone->id)
                ->where('type', StockMovement::TYPE_USED)
                ->exists()
        );

        // Return unused part test & re-attach
        $this->actingAs($tech)->delete(route('warranty.claims.parts.remove', [$claim, $claimPart]))->assertSessionHasNoErrors();
        $this->assertSame($initialStock, $part->fresh()->stock_quantity);

        $this->actingAs($tech)->post(route('warranty.claims.parts.attach', $claim), [
            'part_id' => $part->id,
            'quantity' => 1,
            'operation_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->assertSame($initialStock - 1, $part->fresh()->stock_quantity);

        $this->actingAs($tech)->post(route('warranty.claims.parts.attach', $claim), [
            'part_id' => $part->id,
            'quantity' => $initialStock,
            'operation_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('quantity');
        $this->assertSame($initialStock - 1, $part->fresh()->stock_quantity);
        $this->assertCount(1, $claim->partsUsed()->get());

        // 8. Quality checking failure keeps claim In Progress; passing moves to Ready for Pickup
        $this->actingAs($tech)->post(route('warranty.claims.quality-check', $claim), [
            'work_performed' => 'Installed new OLED display.',
            'qc_passed' => '0',
            'qc_notes' => 'Proximity sensor misaligned; reseating.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(WarrantyClaim::STATUS_IN_PROGRESS, $claim->fresh()->status);

        $this->actingAs($tech)->post(route('warranty.claims.quality-check', $claim), [
            'work_performed' => 'Installed replacement OLED and reseated proximity sensor.',
            'qc_passed' => '1',
            'qc_notes' => 'Touch, display, Face ID, and proximity sensor passed.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(WarrantyClaim::STATUS_READY_FOR_PICKUP, $claim->fresh()->status);

        // 9. Cashier sees claim in Ready for Pickup queue & releases device with all 3 checkboxes
        $this->actingAs($cashier)->get(route('warranty.index', ['tab' => 'ready']))
            ->assertOk()
            ->assertSee($claim->claim_number)
            ->assertSee('Release');

        // Missing release confirmation checkboxes MUST fail
        $this->actingAs($cashier)->post(route('warranty.claims.release', $claim), [
            'released_to_name' => 'Warranty Test Customer',
            'identity_verified' => '1',
        ])->assertSessionHasErrors(['accessories_returned', 'customer_acknowledged']);

        $this->actingAs($cashier)->post(route('warranty.claims.release', $claim), [
            'released_to_name' => 'Warranty Test Customer',
            'identity_verified' => '1',
            'accessories_returned' => '1',
            'customer_acknowledged' => '1',
        ])->assertSessionHasNoErrors();

        $claim->refresh();
        $this->assertSame(WarrantyClaim::STATUS_CLOSED, $claim->status);
        $this->assertSame(0.0, (float) $claim->amount_due);
        $this->assertNotNull($claim->released_at);
        $this->assertNotNull($claim->closed_at);

        // 10. Original warranty expiration MUST NOT be renewed or extended, and original ticket history preserved!
        $iphoneWarranty->refresh();
        $this->assertSame('2026-12-05', $iphoneWarranty->starts_at->toDateString());
        $this->assertSame('2026-12-12', $iphoneWarranty->expires_at->toDateString());
        $this->assertSame(RepairTicket::STATUS_RELEASED, $iphone->fresh()->status);
        $this->assertSame(2500.0, (float) $iphone->fresh()->invoice->total_due);
    }

    public function test_eligibility_is_validated_by_submission_date_not_inspection_date(): void
    {
        $cashier = $this->staff('cashier');
        $tech = $this->staff('jun');

        $releaseDay = Carbon::parse('2026-12-05 10:00:00');
        [, $iphone] = $this->createMultiDeviceReleasedOrder($releaseDay, $releaseDay);
        $warranty = $iphone->warranty;

        // Customer submits claim on the exact 7th calendar day (Dec 12) -> STILL Active!
        $this->travelTo(Carbon::parse('2026-12-12 17:00:00'));
        $this->assertTrue($warranty->isActive());
        $this->assertSame('Active', $warranty->statusLabel());

        $this->actingAs($cashier)->post(route('warranty.claims.store'), [
            'warranty_id' => $warranty->id,
            'issue_description' => 'Display ghost touch started on day 7.',
        ])->assertSessionHasNoErrors();

        $claim = WarrantyClaim::query()->where('warranty_id', $warranty->id)->sole();
        $this->assertTrue($claim->is_within_warranty);
        $this->assertSame(WarrantyClaim::STATUS_PENDING_INSPECTION, $claim->status);

        // Technician inspects 3 days LATER (Dec 15 — past expiration!) -> STILL eligible because submitted on Dec 12!
        $this->travelTo(Carbon::parse('2026-12-15 10:00:00'));
        $this->assertFalse($warranty->isActive());
        $this->assertSame('Expired', $warranty->statusLabel());

        $this->actingAs($tech)->get(route('warranty.claims.show', $claim))->assertSee('Inspection findings');
        $this->post(route('warranty.claims.inspect', $claim), [
            'inspection_findings' => 'Defective digitizer verified.',
            'eligibility_decision' => WarrantyClaim::ELIGIBILITY_COVERED,
            'begin_repair' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(WarrantyClaim::STATUS_IN_PROGRESS, $claim->fresh()->status);
        $this->assertSame([
            WarrantyClaim::STATUS_UNDER_INSPECTION, WarrantyClaim::STATUS_APPROVED, WarrantyClaim::STATUS_IN_PROGRESS,
        ], $claim->logs()->reorder('id')->whereNotNull('previous_status')->pluck('new_status')->all());
    }

    public function test_a_technician_cannot_use_express_repair_on_another_technicians_inspection(): void
    {
        $releaseDay = Carbon::parse('2026-12-05 10:00:00');
        [, $ticket] = $this->createMultiDeviceReleasedOrder($releaseDay, $releaseDay);
        $this->actingAs($this->staff('cashier'))->post(route('warranty.claims.store'), [
            'warranty_id' => $ticket->warranty->id,
            'issue_description' => 'Display stopped responding to touch.',
        ])->assertSessionHasNoErrors();
        $claim = $ticket->warranty->claims()->sole();
        $assignedTech = $this->staff('jun');
        $this->actingAs($assignedTech)->post(route('warranty.claims.start-inspection', $claim))->assertSessionHasNoErrors();

        $this->actingAs($this->staff('carlo'))->post(route('warranty.claims.inspect', $claim), [
            'inspection_findings' => 'Defective digitizer verified.',
            'eligibility_decision' => WarrantyClaim::ELIGIBILITY_COVERED,
            'begin_repair' => '1',
        ])->assertSessionHasErrors('begin_repair');

        $claim->refresh();
        $this->assertSame($assignedTech->id, $claim->assigned_technician_id);
        $this->assertSame(WarrantyClaim::STATUS_UNDER_INSPECTION, $claim->status);
        $this->assertNull($claim->inspected_at);
    }

    public function test_expired_warranty_requires_manager_exception_approval_before_inspection(): void
    {
        $cashier = $this->staff('cashier');
        $tech = $this->staff('jun');
        $manager = $this->staff('lea');

        $releaseDay = Carbon::parse('2026-12-05 10:00:00');
        [, $iphone] = $this->createMultiDeviceReleasedOrder($releaseDay, $releaseDay);
        $warranty = $iphone->warranty;

        // Day 8 (Dec 13) -> Warranty is Expired!
        $this->travelTo(Carbon::parse('2026-12-13 10:00:00'));
        $this->assertFalse($warranty->isActive());
        $this->assertSame('Expired', $warranty->statusLabel());

        $this->actingAs($cashier)->post(route('warranty.claims.store'), [
            'warranty_id' => $warranty->id,
            'issue_description' => 'Touch stopped working one day after expiry.',
        ])->assertSessionHasNoErrors();

        $claim = WarrantyClaim::query()->where('warranty_id', $warranty->id)->sole();
        $this->assertFalse($claim->is_within_warranty);
        $this->assertTrue($claim->is_expired_exception);
        $this->assertSame(WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL, $claim->status);

        // Technician CANNOT start inspection while awaiting Manager exception approval
        $this->actingAs($tech)->post(route('warranty.claims.start-inspection', $claim))->assertSessionHasErrors('status');

        // Manager approves expired warranty exception -> moves to Pending Inspection
        $this->actingAs($manager)->post(route('warranty.claims.manager-decision', $claim), [
            'decision' => 'approved',
            'manager_notes' => '1-day grace exception approved for returning customer.',
        ])->assertSessionHasNoErrors();

        $this->assertSame(WarrantyClaim::STATUS_PENDING_INSPECTION, $claim->fresh()->status);

        // Now Technician can inspect & approve covered repair!
        $this->actingAs($tech)->post(route('warranty.claims.start-inspection', $claim))->assertSessionHasNoErrors();
        $this->actingAs($tech)->post(route('warranty.claims.inspect', $claim), [
            'inspection_findings' => 'Verified defective panel.',
            'eligibility_decision' => WarrantyClaim::ELIGIBILITY_COVERED,
        ])->assertSessionHasNoErrors();
        $this->assertSame(WarrantyClaim::STATUS_APPROVED, $claim->fresh()->status);
    }

    public function test_rejected_claim_requires_reason_and_supports_return_or_new_paid_repair_order(): void
    {
        $cashier = $this->staff('cashier');
        $tech = $this->staff('jun');

        $releaseDay = Carbon::parse('2026-12-05 10:00:00');
        [, $iphone, $tablet] = $this->createMultiDeviceReleasedOrder($releaseDay, $releaseDay);

        $this->travelTo(Carbon::parse('2026-12-07 10:00:00'));

        // Claim 1 (iPhone): Rejected -> Customer retrieves device unrepaired
        $this->actingAs($cashier)->post(route('warranty.claims.store'), [
            'warranty_id' => $iphone->warranty->id,
            'issue_description' => 'Screen went black.',
        ])->assertSessionHasNoErrors();
        $claim1 = WarrantyClaim::query()->where('warranty_id', $iphone->warranty->id)->sole();

        $this->actingAs($tech)->post(route('warranty.claims.start-inspection', $claim1))->assertSessionHasNoErrors();
        // Missing rejection reason MUST fail
        $this->actingAs($tech)->post(route('warranty.claims.inspect', $claim1), [
            'inspection_findings' => 'Cracked corner from drop.',
            'eligibility_decision' => WarrantyClaim::ELIGIBILITY_NOT_COVERED,
        ])->assertSessionHasErrors('rejection_reason');

        $this->actingAs($tech)->post(route('warranty.claims.inspect', $claim1), [
            'inspection_findings' => 'Visible physical impact crack at bottom-right corner.',
            'eligibility_decision' => WarrantyClaim::ELIGIBILITY_NOT_COVERED,
            'rejection_reason' => 'Physical impact damage is excluded from repair warranty.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(WarrantyClaim::STATUS_REJECTED, $claim1->fresh()->status);

        // Cashier returns rejected device unrepaired and closes claim
        $this->actingAs($cashier)->post(route('warranty.claims.release', $claim1), [
            'released_to_name' => 'Warranty Test Customer',
            'identity_verified' => '1',
            'accessories_returned' => '1',
            'customer_acknowledged' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame(WarrantyClaim::STATUS_CLOSED, $claim1->fresh()->status);

        // Claim 2 (Tablet): Rejected -> Customer proceeds with a new paid repair order
        $this->actingAs($cashier)->post(route('warranty.claims.store'), [
            'warranty_id' => $tablet->warranty->id,
            'issue_description' => 'Won\'t turn on.',
        ])->assertSessionHasNoErrors();
        $claim2 = WarrantyClaim::query()->where('warranty_id', $tablet->warranty->id)->sole();

        $this->actingAs($tech)->post(route('warranty.claims.start-inspection', $claim2))->assertSessionHasNoErrors();
        $this->actingAs($tech)->post(route('warranty.claims.inspect', $claim2), [
            'inspection_findings' => 'Liquid corrosion found on motherboard.',
            'eligibility_decision' => WarrantyClaim::ELIGIBILITY_NOT_COVERED,
            'rejection_reason' => 'Liquid damage is outside battery replacement warranty.',
        ])->assertSessionHasNoErrors();

        $ordersBefore = RepairOrder::query()->count();
        $this->actingAs($cashier)->post(route('warranty.claims.convert-paid', $claim2), [
            'customer_approved_paid_repair' => '1',
            'notes' => 'Customer requested paid motherboard cleaning estimate.',
        ])->assertSessionHasNoErrors();

        $claim2->refresh();
        $this->assertSame(WarrantyClaim::STATUS_CLOSED, $claim2->status);
        $this->assertSame($ordersBefore + 1, RepairOrder::query()->count());
        $this->assertNotNull($claim2->converted_repair_order_id);
        $this->assertSame(RepairTicket::STATUS_RECEIVED, $claim2->convertedRepairTicket->status);
        $this->assertSame($tablet->device_id, $claim2->convertedRepairTicket->device_id);
    }

    public function test_strict_backend_role_permissions_for_warranty_workflow(): void
    {
        $cashier = $this->staff('cashier');
        $tech = $this->staff('jun');
        $manager = $this->staff('lea');
        $inventory = $this->staff('inventory');
        $part = Part::query()->firstOrFail();

        $releaseDay = Carbon::parse('2026-12-05 10:00:00');
        [, $iphone] = $this->createMultiDeviceReleasedOrder($releaseDay, $releaseDay);

        $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));

        // Inventory staff blocked completely
        $this->actingAs($inventory)->get(route('warranty.index'))->assertForbidden();

        // Technician & Manager CANNOT lookup or register claims
        $this->actingAs($tech)->getJson(route('warranty.lookup', ['q' => $iphone->trackingReference()]))->assertForbidden();
        $this->actingAs($tech)->post(route('warranty.claims.store'), [
            'warranty_id' => $iphone->warranty->id,
            'issue_description' => 'Unauthorized',
        ])->assertForbidden();
        $this->actingAs($manager)->post(route('warranty.claims.store'), [
            'warranty_id' => $iphone->warranty->id,
            'issue_description' => 'Unauthorized',
        ])->assertForbidden();

        // Cashier registers claim
        $this->actingAs($cashier)->post(route('warranty.claims.store'), [
            'warranty_id' => $iphone->warranty->id,
            'issue_description' => 'Screen flicker.',
        ])->assertSessionHasNoErrors();
        $claim = WarrantyClaim::query()->where('warranty_id', $iphone->warranty->id)->sole();

        // Cashier & Manager CANNOT inspect, start repair, attach parts, or submit QC
        foreach ([$cashier, $manager] as $nonTech) {
            $this->actingAs($nonTech)->post(route('warranty.claims.start-inspection', $claim))->assertForbidden();
            $this->actingAs($nonTech)->post(route('warranty.claims.inspect', $claim), [
                'inspection_findings' => 'Blocked',
                'eligibility_decision' => WarrantyClaim::ELIGIBILITY_COVERED,
            ])->assertForbidden();
            $this->actingAs($nonTech)->post(route('warranty.claims.start-repair', $claim))->assertForbidden();
            $this->actingAs($nonTech)->post(route('warranty.claims.parts.attach', $claim), [
                'part_id' => $part->id, 'quantity' => 1,
            ])->assertForbidden();
            $this->actingAs($nonTech)->post(route('warranty.claims.quality-check', $claim), [
                'work_performed' => 'Blocked', 'qc_passed' => '1',
            ])->assertForbidden();
        }

        // Cashier & Technician CANNOT make Manager exception/dispute decisions
        $this->actingAs($cashier)->post(route('warranty.claims.manager-decision', $claim), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($tech)->post(route('warranty.claims.manager-decision', $claim), ['decision' => 'approved'])->assertForbidden();

        // Technician & Manager CANNOT release devices or convert rejected claims
        foreach ([$tech, $manager] as $nonCashier) {
            $this->actingAs($nonCashier)->post(route('warranty.claims.release', $claim), [
                'identity_verified' => '1', 'accessories_returned' => '1', 'customer_acknowledged' => '1',
            ])->assertForbidden();
            $this->actingAs($nonCashier)->post(route('warranty.claims.convert-paid', $claim), [
                'customer_approved_paid_repair' => '1',
            ])->assertForbidden();
        }
    }
}
