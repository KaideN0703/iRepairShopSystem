<?php

namespace Tests\Feature;

use App\Mail\CustomerReplyMail;
use App\Mail\PaymentReceiptMail;
use App\Mail\RepairStatusUpdatedMail;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\Inquiry;
use App\Models\Part;
use App\Models\RepairAssignment;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\RepairOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SystemAuditEndToEndTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
        Storage::fake('local');
    }

    private function staff(string $emailPrefix): User
    {
        return User::query()->where('email', $emailPrefix.'@irepair.com')->firstOrFail();
    }

    public function test_scenario_a_standard_single_device_repair_end_to_end(): void
    {
        $tech = $this->staff('jun');
        $manager = $this->staff('lea');
        $cashier = $this->staff('cashier');
        $part = Part::query()->where('code', 'P-006')->firstOrFail(); // LCD iPhone 12 OLED
        $stockBefore = $part->stock_quantity;

        // 1. Register new customer + phone
        $intakeKey = (string) Str::uuid();
        $this->actingAs($tech)->post(route('repairs.store'), [
            'intake_key' => $intakeKey,
            'customer_mode' => 'new',
            'name' => 'Elena Cruz',
            'mobile' => '09171112233',
            'email' => 'elena.cruz@example.com',
            'address' => 'Brgy. Poblacion, Cotabato City',
            'devices' => [[
                'type' => 'Phone',
                'brand_model' => 'iPhone 12',
                'serial_imei' => '356789012345678',
                'accessories' => 'Clear case',
                'physical_condition' => 'Cracked glass, frame clean',
                'problem_description' => 'Display flickering and touch dead on right side',
                'photo' => UploadedFile::fake()->image('intake.jpg'),
                'has_previous_repair' => 'no',
            ]],
        ])->assertSessionHasNoErrors();

        $customer = Customer::query()->where('email', 'elena.cruz@example.com')->sole();
        $order = $customer->repairOrders()->sole();
        $ticket = $order->jobs()->sole();

        $this->assertSame(RepairTicket::STATUS_RECEIVED, $ticket->status);
        $this->assertSame($tech->id, $ticket->received_by_user_id);
        $this->assertCount(1, $ticket->photos);

        // 2. Diagnose device
        $this->actingAs($tech)->patch(route('repairs.details', $ticket), [
            'findings' => 'OLED panel fractured; digitizer unresponsive.',
            'recommended_repair' => 'Replace iPhone 12 OLED display assembly.',
            'customer_explanation' => 'Your screen needs a full display replacement.',
        ])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(RepairTicket::STATUS_DIAGNOSING, $ticket->status);
        $this->assertSame($tech->id, $ticket->diagnosed_by_user_id);
        $this->assertNotNull($ticket->diagnosed_at);

        // 3. Prepare quotation (must NOT deduct inventory)
        $this->actingAs($tech)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'OLED panel fractured; digitizer unresponsive.',
            'recommended_repair' => 'Replace iPhone 12 OLED display assembly.',
            'parts_confirmed' => '1',
            'parts_summary' => $part->name,
            'parts_cost' => '2000.00',
            'labor_cost' => '500.00',
            'service_fee' => '0.00',
            'discount' => '0.00',
        ])->assertSessionHasNoErrors();

        $this->assertSame($stockBefore, $part->fresh()->stock_quantity);
        $ticket->refresh();
        $this->assertSame(RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL, $ticket->status);
        $quotation = $ticket->latestQuotation;
        $this->assertNotNull($quotation);

        // 4. Customer approves via portal
        auth()->logout();
        $this->post(route('portal.quotations.decision', $quotation), [
            'ref' => $order->reference_number,
            'decision' => 'Approved',
            'decision_notes' => 'Go ahead please',
        ])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT, $ticket->status);
        $this->assertSame($stockBefore, $part->fresh()->stock_quantity);

        // 5. Manager assigns technician
        $this->actingAs($manager)->post(route('repairs.assign', $ticket), [
            'technician_id' => $tech->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(RepairTicket::STATUS_ASSIGNED, $ticket->fresh()->status);

        // 6. Technician starts repair and consumes part
        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_IN_PROGRESS,
        ])->assertSessionHasNoErrors();

        $this->actingAs($tech)->post(route('repairs.parts.attach', $ticket), [
            'part_id' => $part->id,
            'quantity' => 1,
            'operation_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        $this->assertSame($stockBefore - 1, $part->fresh()->stock_quantity);

        // 7. Quality Checking -> Ready for Pickup
        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_QUALITY_CHECK,
            'note' => 'Testing touch, True Tone, Face ID.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RepairTicket::STATUS_QUALITY_CHECK, $ticket->fresh()->status);

        $this->actingAs($tech)->patch(route('repairs.status', $ticket), [
            'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
            'quality_checked' => '1',
            'work_performed' => 'Replaced OLED assembly and verified touch/display.',
        ])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(RepairTicket::STATUS_READY_FOR_PICKUP, $ticket->status);
        $this->assertNotNull($ticket->quality_checked_at);
        Mail::assertSent(RepairStatusUpdatedMail::class);

        // 8. Cashier collects payment & releases device
        $invoice = $ticket->invoice->fresh();
        $this->assertSame(2500.0, (float) $invoice->total_due);

        $this->actingAs($cashier)->post(route('invoices.pay', $invoice), [
            'payment_method' => 'Cash',
            'amount_received' => '3000.00',
        ])->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
        $this->assertSame(500.0, (float) $invoice->change_given);
        Mail::assertSent(PaymentReceiptMail::class);

        $this->actingAs($cashier)->post(route('invoices.release', $invoice), [
            'received_by_name' => 'Elena Cruz',
            'identity_confirmed' => '1',
            'returned_accessories' => 'Clear case',
        ])->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(RepairTicket::STATUS_RELEASED, $ticket->status);
        $this->assertNotNull($ticket->warranty);

        // 9. Customer portal immediately reflects Released
        auth()->logout();
        $this->get(route('portal.track', ['ref' => $order->reference_number]))
            ->assertOk()
            ->assertSee('The shop has handed over your device.');
    }

    public function test_scenario_b_c_d_multi_device_order_matches_three_device_simulation(): void
    {
        $techA = $this->staff('jun');
        $techB = User::factory()->create(['name' => 'Tech B', 'role' => 'Technician', 'is_active' => true]);
        $techC = User::factory()->create(['name' => 'Tech C', 'role' => 'Technician', 'is_active' => true]);
        $manager = $this->staff('lea');
        $cashier = $this->staff('cashier');

        $lcdPart = Part::query()->where('code', 'P-006')->firstOrFail();
        $batPart = Part::query()->where('code', 'P-001')->firstOrFail();

        // Register 1 customer with 3 devices under ONE reference number
        $this->actingAs($techA)->post(route('repairs.store'), [
            'intake_key' => (string) Str::uuid(),
            'customer_mode' => 'new',
            'name' => 'Sample Customer',
            'mobile' => '09179990001',
            'email' => 'sample.multi@example.com',
            'address' => 'Davao City',
            'devices' => [
                ['type' => 'Phone', 'brand_model' => 'iPhone 12', 'problem_description' => 'LCD cracked'],
                ['type' => 'Tablet', 'brand_model' => 'Samsung Tablet', 'problem_description' => 'Battery drains fast'],
                ['type' => 'Laptop', 'brand_model' => 'ASUS Laptop', 'problem_description' => 'Speaker rattling'],
            ],
        ])->assertSessionHasNoErrors();

        $order = Customer::query()->where('email', 'sample.multi@example.com')->sole()->repairOrders()->sole();
        [$iphone, $tablet, $laptop] = $order->jobs()->get()->all();

        // Prepare quotations for all 3 devices: 2500, 1500, 500
        $this->actingAs($techA)->post(route('repairs.quotations.store', $iphone), [
            'identified_problem' => 'Broken LCD',
            'recommended_repair' => 'LCD replacement',
            'parts_confirmed' => '1',
            'parts_cost' => '2000.00',
            'labor_cost' => '500.00',
        ])->assertSessionHasNoErrors();

        $this->actingAs($techB)->post(route('repairs.quotations.store', $tablet), [
            'identified_problem' => 'Degraded battery',
            'recommended_repair' => 'Battery replacement',
            'parts_confirmed' => '1',
            'parts_cost' => '1000.00',
            'labor_cost' => '500.00',
        ])->assertSessionHasNoErrors();

        $this->actingAs($techC)->post(route('repairs.quotations.store', $laptop), [
            'identified_problem' => 'Loose speaker connector',
            'recommended_repair' => 'Speaker troubleshooting',
            'parts_confirmed' => '1',
            'parts_cost' => '0.00',
            'labor_cost' => '500.00',
        ])->assertSessionHasNoErrors();

        // Customer approves iPhone & Tablet, leaves ASUS Laptop awaiting approval
        auth()->logout();
        $this->post(route('portal.quotations.decision', $iphone->fresh()->latestQuotation), [
            'ref' => $order->reference_number, 'decision' => 'Approved',
        ])->assertSessionHasNoErrors();
        $this->post(route('portal.quotations.decision', $tablet->fresh()->latestQuotation), [
            'ref' => $order->reference_number, 'decision' => 'Approved',
        ])->assertSessionHasNoErrors();

        // Manager assigns Tech A to iPhone, Tech B to Tablet; cannot assign unapproved Laptop
        $this->actingAs($manager)->post(route('repairs.assign', $iphone), ['technician_id' => $techA->id])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('repairs.assign', $tablet), ['technician_id' => $techB->id])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('repairs.assign', $laptop), ['technician_id' => $techC->id])->assertSessionHasErrors('technician_id');

        // Tech A repairs iPhone (consumes LCD), QC, Ready for Pickup
        $this->actingAs($techA)->patch(route('repairs.status', $iphone), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertSessionHasNoErrors();
        $this->actingAs($techA)->post(route('repairs.parts.attach', $iphone), ['part_id' => $lcdPart->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->actingAs($techA)->patch(route('repairs.status', $iphone), ['status' => RepairTicket::STATUS_QUALITY_CHECK])->assertSessionHasNoErrors();
        $this->actingAs($techA)->patch(route('repairs.status', $iphone), [
            'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
            'quality_checked' => '1',
            'work_performed' => 'LCD replaced and tested.',
        ])->assertSessionHasNoErrors();

        // Tech B starts Tablet repair (consumes battery) -> stays In Progress
        $this->actingAs($techB)->patch(route('repairs.status', $tablet), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertSessionHasNoErrors();
        $this->actingAs($techB)->post(route('repairs.parts.attach', $tablet), ['part_id' => $batPart->id, 'quantity' => 1])->assertSessionHasNoErrors();

        // Cashier collects partial payment for iPhone ONLY and releases iPhone ONLY
        $this->actingAs($cashier)->post(route('repair-orders.pay', $order), [
            'devices' => [$iphone->id],
            'payment_method' => 'Cash',
            'amount_received' => '2500.00',
        ])->assertSessionHasNoErrors();

        $this->actingAs($cashier)->post(route('repair-orders.release', $order), [
            'devices' => [$iphone->id],
            'recipient' => 'Sample Customer',
            'identity_confirmed' => '1',
        ])->assertSessionHasNoErrors();

        // Audit the exact state matching the uploaded 3-device benchmark!
        $summary = app(RepairOrderService::class)->summary($order->fresh());
        $this->assertSame('Partially Released', $summary['status']);
        $this->assertSame(3, $summary['devices']);
        $this->assertSame(1, $summary['released']);
        $this->assertSame(250000, $summary['paid']);
        $this->assertSame(400000, $summary['approved']); // 2500 + 1500
        $this->assertSame(50000, $summary['pending']);   // 500
        // NOTE: Audit finding check — summary['balance'] only reflects Ready-for-Pickup charges, NOT approved unpaid in-progress charges (1500)!
        $this->assertSame(0, $summary['balance']);

        // Verify global AuditLog is written when paying via RepairOrderController::pay
        $this->assertTrue(
            AuditLog::query()->where('ticket_number', $iphone->ticket_number)->where('action_text', 'like', '%recorded Cash payment%')->exists(),
            'HandlePaymentRecorded now logs AuditLog entries when paying via repair-orders.pay'
        );

        // Customer portal shows all 3 devices under ONE reference number
        auth()->logout();
        $this->get(route('portal.track', ['ref' => $order->reference_number]))
            ->assertOk()
            ->assertSee('iPhone 12')
            ->assertSee('Samsung Tablet')
            ->assertSee('ASUS Laptop')
            ->assertSee('Partially Released');

        // Scenario C check: Decline ASUS Laptop -> verify it cannot proceed to repair while Tablet stays active
        $this->post(route('portal.quotations.decision', $laptop->fresh()->latestQuotation), [
            'ref' => $order->reference_number, 'decision' => 'Declined',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RepairTicket::STATUS_ESTIMATE_DECLINED, $laptop->fresh()->status);
        $this->assertSame(RepairTicket::STATUS_IN_PROGRESS, $tablet->fresh()->status);
        $this->actingAs($manager)->post(route('repairs.assign', $laptop), ['technician_id' => $techC->id])->assertForbidden();
    }

    public function test_scenario_e_f_g_h_i_j_k_l_business_rules_and_audit_probes(): void
    {
        $techA = $this->staff('jun');
        $techB = User::factory()->create(['name' => 'Tech B', 'role' => 'Technician', 'is_active' => true]);
        $manager = $this->staff('lea');
        $cashier = $this->staff('cashier');
        $admin = $this->staff('admin');
        $inventoryStaff = $this->staff('inventory');

        // Create a part with ONLY 1 stock left
        $scarcePart = Part::query()->create([
            'code' => 'P-SCARCE',
            'name' => 'Battery Rare Model',
            'category' => Part::CATEGORY_BATTERY,
            'cost_price' => 500,
            'markup_percent' => 20,
            'unit_price' => 600,
            'stock_quantity' => 1,
            'reorder_level' => 2,
        ]);

        // Intake two devices for the same customer across two orders (also tests Scenario J returning customer)
        $this->actingAs($techA)->post(route('repairs.store'), [
            'intake_key' => (string) Str::uuid(),
            'customer_mode' => 'new',
            'name' => 'Returning Client',
            'mobile' => '09172223344',
            'email' => 'returning@example.com',
            'address' => 'Quezon City',
            'devices' => [
                ['type' => 'Laptop', 'brand_model' => 'Dell XPS 13', 'problem_description' => 'Fan noisy, needs cleaning'],
                ['type' => 'Phone', 'brand_model' => 'Galaxy S23', 'problem_description' => 'No power'],
            ],
        ])->assertSessionHasNoErrors();

        $customer = Customer::query()->where('email', 'returning@example.com')->sole();
        $order1 = $customer->repairOrders()->sole();
        [$laptopJob, $phoneJob] = $order1->jobs()->get()->all();

        // Scenario J: Returning customer registers a second order -> reuses customer, no duplicate
        $this->actingAs($techA)->post(route('repairs.store'), [
            'intake_key' => (string) Str::uuid(),
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'mobile' => '09172223344',
            'email' => 'returning@example.com',
            'address' => 'Quezon City',
            'devices' => [
                ['type' => 'Tablet', 'brand_model' => 'iPad Air', 'problem_description' => 'Dead motherboard'],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, Customer::query()->where('email', 'returning@example.com')->count());
        $this->assertSame(2, $customer->repairOrders()->count());
        $tabletJob = $customer->repairOrders()->latest('id')->first()->jobs()->sole();

        // Scenario G: Labor-only repair (Dell XPS 13)
        $this->actingAs($techA)->post(route('repairs.quotations.store', $laptopJob), [
            'identified_problem' => 'Dust buildup in cooling fan',
            'recommended_repair' => 'Internal cleaning and thermal repaste',
            'parts_confirmed' => '1',
            'parts_cost' => '0',
            'labor_cost' => '800',
        ])->assertSessionHasNoErrors();

        // Normal quote for phoneJob
        $this->actingAs($techA)->post(route('repairs.quotations.store', $phoneJob), [
            'identified_problem' => 'Shorted charging IC',
            'recommended_repair' => 'Replace charging IC',
            'parts_confirmed' => '1',
            'parts_cost' => '600',
            'labor_cost' => '900',
        ])->assertSessionHasNoErrors();

        // Approve both
        $this->actingAs($manager)->post(route('repairs.quotations.decision', [$laptopJob, $laptopJob->fresh()->latestQuotation]), ['decision' => 'Approved'])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('repairs.quotations.decision', [$phoneJob, $phoneJob->fresh()->latestQuotation]), ['decision' => 'Approved'])->assertSessionHasNoErrors();

        // Scenario E: Claim + Reassignment
        $this->actingAs($techA)->post(route('repairs.claim', $laptopJob))->assertSessionHasNoErrors();
        // Simultaneous/second claim by Tech B must fail
        $this->actingAs($techB)->post(route('repairs.claim', $laptopJob))->assertSessionHasErrors('technician_id');
        // Reassignment without reason fails
        $this->actingAs($manager)->post(route('repairs.assign', $laptopJob), ['technician_id' => $techB->id])->assertSessionHasErrors('reason');
        // Reassignment with reason succeeds
        $this->actingAs($manager)->post(route('repairs.assign', $laptopJob), ['technician_id' => $techB->id, 'reason' => 'Workload balancing'])->assertSessionHasNoErrors();
        $this->assertSame($techB->id, $laptopJob->fresh()->technician_id);
        $this->assertSame(1, $laptopJob->assignments()->where('status', RepairAssignment::STATUS_REASSIGNED)->count());
        // Tech A is now blocked
        $this->actingAs($techA)->patch(route('repairs.status', $laptopJob), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertForbidden();

        // Complete labor-only repair -> verify NO stock movement
        $this->actingAs($techB)->patch(route('repairs.status', $laptopJob), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertSessionHasNoErrors();
        // An immediate QC and a separately queued QC both require recorded quality evidence.
        $completionResponse = $this->actingAs($techB)->patch(route('repairs.status', $laptopJob), [
            'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
            'quality_checked' => '1',
            'work_performed' => 'Cleaned fan and replaced thermal paste.',
        ]);
        $completionResponse->assertSessionHasNoErrors();
        $this->assertNotNull($laptopJob->fresh()->quality_checked_at);
        $this->assertSame(0, StockMovement::query()->where('repair_ticket_id', $laptopJob->id)->count());

        // Pay & release labor-only laptopJob -> creates Warranty (Scenario K)
        $this->actingAs($cashier)->post(route('invoices.pay', $laptopJob->fresh()->invoice), [
            'payment_method' => 'GCash',
            'amount_received' => '800',
            'payment_reference' => 'GC-9988',
            'payment_verified' => '1',
        ])->assertSessionHasNoErrors();
        $this->actingAs($cashier)->post(route('invoices.release', $laptopJob->fresh()->invoice), [
            'received_by_name' => 'Returning Client',
            'identity_confirmed' => '1',
        ])->assertSessionHasNoErrors();

        $warranty = $laptopJob->fresh()->warranty;
        $this->assertNotNull($warranty);

        // Scenario K: Cashier registers warranty claim (Technician & Manager cannot register)
        $this->actingAs($techB)->post(route('warranty.claims.store'), [
            'warranty_id' => $warranty->id,
            'issue_description' => 'Blocked tech registration',
        ])->assertForbidden();
        $this->actingAs($cashier)->post(route('warranty.claims.store'), [
            'warranty_id' => $warranty->id,
            'issue_description' => 'Fan rattling again after 2 days.',
        ])->assertSessionHasNoErrors();
        $claim = $warranty->claims()->sole();
        // Manager & Tech cannot resolve/toggle legacy admin override
        $this->actingAs($manager)->patch(route('warranty.claims.toggle', $claim))->assertForbidden();
        $this->actingAs($admin)->patch(route('warranty.claims.toggle', $claim))->assertSessionHasNoErrors();
        // Expired warranty claim is forwarded to Manager exception approval
        $warranty->update(['expires_at' => now()->subDay()->toDateString()]);
        $this->actingAs($cashier)->post(route('warranty.claims.store'), [
            'warranty_id' => $warranty->id,
            'issue_description' => 'Late claim requiring manager exception',
        ])->assertSessionHasNoErrors();
        $expiredClaim = $warranty->claims()->latest('id')->firstOrFail();
        $this->assertSame(WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL, $expiredClaim->status);

        // Scenario F & H: Phone job consumes scarce part (qty 1 -> stock 0), then second attempt fails & Waiting for parts works
        $this->actingAs($manager)->post(route('repairs.assign', $phoneJob), ['technician_id' => $techA->id])->assertSessionHasNoErrors();
        $this->actingAs($techA)->patch(route('repairs.status', $phoneJob), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertSessionHasNoErrors();

        $opKey = (string) Str::uuid();
        $this->actingAs($techA)->post(route('repairs.parts.attach', $phoneJob), [
            'part_id' => $scarcePart->id, 'quantity' => 1, 'operation_key' => $opKey,
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $scarcePart->fresh()->stock_quantity);

        // Duplicate submit with same operation_key is idempotent (no double deduction)
        $this->actingAs($techA)->post(route('repairs.parts.attach', $phoneJob), [
            'part_id' => $scarcePart->id, 'quantity' => 1, 'operation_key' => $opKey,
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $scarcePart->fresh()->stock_quantity);

        // Second distinct attempt when stock is 0 fails -> stock stays 0 (never negative)
        $this->actingAs($techA)->post(route('repairs.parts.attach', $phoneJob), [
            'part_id' => $scarcePart->id, 'quantity' => 1, 'operation_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors();
        $this->assertSame(0, $scarcePart->fresh()->stock_quantity);

        // Set Waiting for parts
        $this->actingAs($techA)->patch(route('repairs.status', $phoneJob), [
            'status' => RepairTicket::STATUS_AWAITING_PARTS,
            'note' => 'Waiting for replacement IC from supplier.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RepairTicket::STATUS_AWAITING_PARTS, $phoneJob->fresh()->status);

        // Scenario H: Revised quotation requires reason & blocks repair until approved
        $this->actingAs($techA)->post(route('repairs.quotations.store', $phoneJob), [
            'identified_problem' => 'PMIC also shorted',
            'recommended_repair' => 'Replace charging IC and PMIC',
            'parts_confirmed' => '1',
            'parts_cost' => '1200',
            'labor_cost' => '1300',
        ])->assertSessionHasErrors('revision_reason');

        $this->actingAs($techA)->post(route('repairs.quotations.store', $phoneJob), [
            'identified_problem' => 'PMIC also shorted',
            'recommended_repair' => 'Replace charging IC and PMIC',
            'parts_confirmed' => '1',
            'parts_cost' => '1200',
            'labor_cost' => '1300',
            'revision_reason' => 'Secondary PMIC short detected after charging IC replacement.',
        ])->assertSessionHasNoErrors();

        $phoneJob->refresh();
        $this->assertSame(RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL, $phoneJob->status);
        // Tech cannot advance repair while revision is pending
        $this->actingAs($techA)->patch(route('repairs.status', $phoneJob), [
            'status' => RepairTicket::STATUS_IN_PROGRESS,
        ])->assertSessionHasErrors('status');

        // Scenario I + Inventory Leak Probe: Cancel phoneJob AFTER part was already attached!
        $this->actingAs($manager)->post(route('repairs.cancel', $phoneJob), [
            'reason' => 'Customer cancelled due to higher revision cost.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RepairTicket::STATUS_CANCELLED, $phoneJob->fresh()->status);
        // Verify cancelling a job auto-returns attached parts to stock
        $this->assertSame(1, $scarcePart->fresh()->stock_quantity);
        $this->assertSame(0, $phoneJob->partsUsed()->count());

        // Scenario I: Unrepairable device (tabletJob)
        $this->actingAs($techA)->patch(route('repairs.status', $tabletJob), ['status' => RepairTicket::STATUS_DIAGNOSING])->assertSessionHasNoErrors();
        $this->actingAs($techA)->patch(route('repairs.status', $tabletJob), ['status' => RepairTicket::STATUS_UNREPAIRABLE])->assertSessionHasErrors('note');
        $this->actingAs($techA)->patch(route('repairs.status', $tabletJob), [
            'status' => RepairTicket::STATUS_UNREPAIRABLE,
            'note' => 'Severe multi-layer PCB corrosion.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RepairTicket::STATUS_UNREPAIRABLE, $tabletJob->fresh()->status);
        // Counter returns unrepairable device -> status stays Unrepairable, released_at set, NO warranty
        $this->actingAs($cashier)->post(route('repair-orders.release', $tabletJob->repairOrder), [
            'devices' => [$tabletJob->id],
            'recipient' => 'Returning Client',
            'identity_confirmed' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RepairTicket::STATUS_UNREPAIRABLE, $tabletJob->fresh()->status);
        $this->assertNotNull($tabletJob->fresh()->released_at);
        $this->assertNull($tabletJob->fresh()->warranty);

        // Scenario L: Security RBAC probes
        $this->actingAs($cashier)->get(route('repairs.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('parts.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('customers.index'))->assertForbidden();
        $this->actingAs($techA)->get(route('invoices.index'))->assertForbidden();
        $this->actingAs($techA)->get(route('users.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('repairs.create'))->assertForbidden();
        $this->actingAs($inventoryStaff)->get(route('repairs.index'))->assertForbidden();
        $this->actingAs($inventoryStaff)->get(route('settings.index'))->assertForbidden();
    }

    public function test_scenario_f_and_l_two_technicians_competing_for_last_stock_and_portal_unverified_decision(): void
    {
        $techA = $this->staff('jun');
        $techB = User::factory()->create(['name' => 'Tech B', 'role' => 'Technician', 'is_active' => true]);
        $manager = $this->staff('lea');

        $lastUnitPart = Part::query()->create([
            'code' => 'P-LAST1',
            'name' => 'Last Screen Unit',
            'category' => Part::CATEGORY_LCD,
            'cost_price' => 1000,
            'markup_percent' => 10,
            'unit_price' => 1100,
            'stock_quantity' => 1,
            'reorder_level' => 2,
        ]);

        // Create two independent approved tickets assigned to Tech A and Tech B
        $this->actingAs($techA)->post(route('repairs.store'), [
            'intake_key' => (string) Str::uuid(),
            'customer_mode' => 'new',
            'name' => 'Stock Race Customer',
            'mobile' => '09173334455',
            'email' => 'race@example.com',
            'address' => 'Cebu City',
            'devices' => [
                ['type' => 'Phone', 'brand_model' => 'Phone One', 'problem_description' => 'Broken screen', 'agreed_estimate' => '1500', 'estimate_agreed' => '1'],
                ['type' => 'Phone', 'brand_model' => 'Phone Two', 'problem_description' => 'Broken screen', 'agreed_estimate' => '1500', 'estimate_agreed' => '1'],
            ],
        ])->assertSessionHasNoErrors();

        $order = Customer::query()->where('email', 'race@example.com')->sole()->repairOrders()->sole();
        [$job1, $job2] = $order->jobs()->get()->all();

        $this->actingAs($manager)->post(route('repairs.assign', $job1), ['technician_id' => $techA->id])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('repairs.assign', $job2), ['technician_id' => $techB->id])->assertSessionHasNoErrors();
        $this->actingAs($techA)->patch(route('repairs.status', $job1), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertSessionHasNoErrors();
        $this->actingAs($techB)->patch(route('repairs.status', $job2), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertSessionHasNoErrors();

        // Tech A consumes the last unit
        $this->actingAs($techA)->post(route('repairs.parts.attach', $job1), [
            'part_id' => $lastUnitPart->id, 'quantity' => 1, 'operation_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $lastUnitPart->fresh()->stock_quantity);

        // Tech B tries to consume the same last unit -> blocked cleanly, stock stays 0
        $this->actingAs($techB)->post(route('repairs.parts.attach', $job2), [
            'part_id' => $lastUnitPart->id, 'quantity' => 1, 'operation_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors();
        $this->assertSame(0, $lastUnitPart->fresh()->stock_quantity);

        // AUDIT PROBE: Technician can self-approve their own quotation via Staff Assisted decision!
        $this->actingAs($techA)->post(route('repairs.store'), [
            'intake_key' => (string) Str::uuid(),
            'customer_mode' => 'new',
            'name' => 'Self Approve Probe',
            'mobile' => '09174445566',
            'email' => 'selfapprove@example.com',
            'address' => 'Manila',
            'devices' => [
                ['type' => 'Phone', 'brand_model' => 'Pixel 7', 'problem_description' => 'No sound'],
            ],
        ])->assertSessionHasNoErrors();
        $probeJob = Customer::query()->where('email', 'selfapprove@example.com')->sole()->repairTickets()->sole();
        $this->actingAs($techA)->post(route('repairs.quotations.store', $probeJob), [
            'identified_problem' => 'Dead speaker',
            'recommended_repair' => 'Replace speaker',
            'labor_cost' => '1200',
        ])->assertSessionHasNoErrors();
        $this->actingAs($techA)->post(route('repairs.quotations.decision', [$probeJob, $probeJob->fresh()->latestQuotation]), [
            'decision' => 'Approved',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Approved', $probeJob->fresh()->quotation_status);

        // Legacy estimate approvals require phone confirmation.
        $legacyTicket = RepairTicket::query()->whereNull('repair_order_id')->first();
        if ($legacyTicket) {
            $legacyQuote = $legacyTicket->quotations()->create([
                'version' => ((int) $legacyTicket->quotations()->max('version')) + 1,
                'identified_problem' => 'Probe issue',
                'recommended_repair' => 'Probe repair',
                'parts_cost' => 0,
                'labor_cost' => 999,
                'service_fee' => 0,
                'discount' => 0,
                'estimated_total' => 999,
                'approval_status' => 'Pending',
            ]);
            $legacyTicket->update(['status' => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL, 'quotation_status' => 'Pending']);
            auth()->logout();
            $this->flushSession();
            $this->post(route('portal.quotations.decision', $legacyQuote), [
                'ref' => $legacyTicket->ticket_number,
                'decision' => 'Approved',
            ])->assertSessionHas('portal_error');
            $this->assertSame('Pending', $legacyQuote->fresh()->approval_status);

            $this->verifyRepairTracking($legacyTicket);
            $this->post(route('portal.quotations.decision', $legacyQuote), [
                'ref' => $legacyTicket->ticket_number,
                'decision' => 'Approved',
            ])->assertSessionHasNoErrors();
            $this->assertSame('Approved', $legacyQuote->fresh()->approval_status);
        }
    }

    public function test_inquiry_e2e_and_additional_critical_audit_probes(): void
    {
        $tech = $this->staff('jun');
        $cashier = $this->staff('cashier');
        $admin = $this->staff('admin');

        // 1. Customer submits inquiry via public landing page endpoint
        $submit = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Inquiry Walkin',
            'email' => 'inquiry.e2e@example.com',
            'phone' => '09175556677',
            'device_type' => 'Phone',
            'device_brand' => 'Samsung',
            'device_model' => 'Galaxy A54',
            'issue_category' => 'Screen / Display Issue',
            'problem_description' => 'Green vertical line appeared after drop.',
        ]);
        $submit->assertCreated();
        $ref = $submit->json('reference_number');
        $convUrl = $submit->json('conversation_url');

        // Staff replies to inquiry
        $inquiry = Inquiry::query()->where('reference_number', $ref)->sole();
        $this->actingAs($tech)->post(route('inquiries.messages.store', $inquiry), [
            'message' => 'Please bring the phone in for free initial inspection.',
        ])->assertSessionHasNoErrors();

        // Customer views conversation via token link
        auth()->logout();
        $this->get($convUrl)->assertOk()->assertSee('Please bring the phone in for free initial inspection.');

        // Staff converts inquiry into repair order -> reuses customer, links inquiry
        $this->actingAs($tech)->post(route('inquiries.convert.store', $inquiry), [
            'name' => 'Inquiry Walkin',
            'mobile' => '09175556677',
            'email' => 'inquiry.e2e@example.com',
            'address' => 'Cotabato City',
            'devices' => [[
                'type' => 'Phone',
                'brand_model' => 'Samsung Galaxy A54',
                'problem_description' => 'Green vertical line appeared after drop.',
            ]],
        ])->assertSessionHasNoErrors();

        $inquiry->refresh();
        $this->assertNotNull($inquiry->converted_repair_id);
        $this->assertSame(1, Customer::query()->where('email', 'inquiry.e2e@example.com')->count());

        // 2. Verify Technician does NOT receive cost_price or markup_percent via /parts/scan JSON
        $part = Part::query()->where('code', 'P-001')->firstOrFail();
        $part->update(['cost_price' => 987.65, 'markup_percent' => 15.0]);
        $scanResponse = $this->actingAs($tech)->postJson(route('parts.scan'), ['code' => $part->code]);
        $scanResponse->assertOk();
        $this->assertArrayNotHasKey('cost_price', $scanResponse->json('part'));
        $this->assertArrayNotHasKey('markup_percent', $scanResponse->json('part'));

        // 3. Verify route binding requires ticket_number (and /parts dropdown now submits ticket_number)
        $ticket = RepairTicket::query()->findOrFail($inquiry->converted_repair_id);
        $this->actingAs($tech)->post('/repairs/'.$ticket->id.'/parts', [
            'part_id' => $part->id,
            'quantity' => 1,
        ])->assertNotFound();

        // 4. AUDIT PROBE: Cashier can view RepairOrder via /repair-orders/{order}
        $order = $ticket->repairOrder;
        $this->actingAs($cashier)->get(route('repair-orders.show', $order))->assertOk();

        // 5. Verify Ready-for-Pickup email subject matches canonical Title Case status
        $ticket->update(['status' => RepairTicket::STATUS_READY_FOR_PICKUP]);
        $readyMail = new RepairStatusUpdatedMail($ticket->fresh(['customer', 'device', 'repairOrder']));
        $this->assertStringContainsString('Ready for pickup:', $readyMail->envelope()->subject);

        // 6. Verify CustomerReplyMail emits customer-facing REP-* trackingReference instead of JOB-*
        $replyMessage = new CustomerMessage([
            'sender_type' => 'staff',
            'sender_name' => 'Jun Reyes, technician',
            'body' => 'Your device is checked.',
        ]);
        $replyMail = new CustomerReplyMail($ticket->fresh(['customer', 'device', 'repairOrder']), $replyMessage);
        $this->assertStringContainsString('REP-', $replyMail->envelope()->subject);
        $this->assertStringNotContainsString('JOB-', $replyMail->envelope()->subject);

        // 7. Verify quickStore no longer hardcodes fake phone 09170001234 and populates intake_receipt
        $this->actingAs($tech)->post(route('repairs.quick-store'), [
            'customer_name' => 'Quick Walkin User',
            'device_model' => 'Vivo Y20',
        ])->assertRedirect();
        $quickCustomer = Customer::query()->where('name', 'Quick Walkin User')->sole();
        $this->assertNotSame('09170001234', $quickCustomer->mobile);
        $this->assertNotNull($quickCustomer->repairOrders()->sole()->intake_receipt);

        // 8. AUDIT PROBE: Deactivated user retains authenticated access on existing session
        $deactivatedTech = User::factory()->create(['role' => 'Technician', 'is_active' => true]);
        $this->actingAs($deactivatedTech);
        $deactivatedTech->update(['is_active' => false]);
        $this->get(route('repairs.index'))->assertOk();

        // 9. AUDIT PROBE: /gallery redirects to reviews.index (making staff/gallery.blade.php orphaned dead code)
        $this->actingAs($admin)->get(route('gallery.index'))->assertRedirect(route('reviews.index'));
    }
}
