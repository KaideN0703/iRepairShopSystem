<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DeviceRepairHistory;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\User;
use App\Models\Warranty;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BusinessWorkflowSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_invoice_shortcut_never_generates_or_rewrites_an_invoice(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->sole();
        $invoice = Invoice::query()->where('payment_status', 'Unpaid')->whereHas('repairTicket.approvedQuotation')->whereHas('items')->firstOrFail();
        $lines = $invoice->items()->pluck('id')->all();

        $this->actingAs($admin)->get(route('invoices.for-ticket', $invoice->repairTicket))->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame($lines, $invoice->items()->pluck('id')->all());

        $ticket = $invoice->repairTicket;
        $invoice->delete();
        $this->get(route('invoices.for-ticket', $ticket))->assertNotFound();
        $this->assertNull($ticket->invoice()->first());

        $this->actingAs(User::query()->where('email', 'lea@irepair.com')->sole())
            ->post(route('invoices.recover', $ticket))->assertForbidden();
        $this->actingAs($admin)->post(route('invoices.recover', $ticket))->assertSessionHasNoErrors();
        $recovered = $ticket->invoice()->sole();
        $recoveredLines = $recovered->items()->pluck('id')->all();
        $this->post(route('invoices.recover', $ticket))->assertRedirect(route('invoices.show', $recovered));
        $this->assertSame($recoveredLines, $recovered->items()->pluck('id')->all());
    }

    public function test_complete_walk_in_business_workflow_from_intake_to_cashier_release_with_previous_repair_history(): void
    {
        Mail::fake();

        $techA = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $techB = User::query()->where('email', 'carlo@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $part = Part::query()->where('code', 'P-003')->firstOrFail();

        // 1. Technician A registers walk-in customer + device with Previous Repair History = Yes,
        //    and attempts to spoof technician_id = techB->id (must be ignored & auto-assigned to techA).
        $intakeResponse = $this->actingAs($techA)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Marco Villanueva',
            'mobile' => '0917-444-8821',
            'email' => 'marco.v@example.com',
            'address' => 'Pasig City',
            'technician_id' => $techB->id,
            'devices' => [
                [
                    'type' => 'Phone',
                    'brand_model' => 'iPhone 14 Pro',
                    'serial_imei' => 'IMEI-77889900',
                    'accessories' => 'Clear case',
                    'problem_description' => 'Screen flickers green and battery heats up.',
                    'has_previous_repair' => 'yes',
                    'previous_problem' => 'Dropped on tile floor last year',
                    'previous_repair_performed' => 'Aftermarket LCD replacement',
                    'previous_repair_date' => 'March 2025',
                    'previous_repair_provider' => 'Mall kiosk',
                    'is_same_problem' => 'yes',
                    'additional_info' => 'Flicker started two weeks ago.',
                ],
            ],
        ]);

        $intakeResponse->assertRedirect();

        $customer = Customer::query()->where('email', 'marco.v@example.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('customer_id', $customer->id)->firstOrFail();

        // Receiving technician recorded as received_by_user_id; technician_id remains null until Manager assignment
        $this->assertSame($techA->id, $ticket->received_by_user_id);
        $this->assertNull($ticket->technician_id);
        $this->assertSame('Received', $ticket->status);
        $this->assertSame('Pending', $ticket->quotation_status);

        // Previous repair history stored separately and linked to both device & ticket
        $history = $ticket->previousRepairHistory;
        $this->assertNotNull($history);
        $this->assertSame($ticket->device_id, $history->device_id);
        $this->assertSame('yes', $history->has_previous_repair);
        $this->assertSame('Dropped on tile floor last year', $history->previous_problem);
        $this->assertSame('Aftermarket LCD replacement', $history->previous_repair_performed);
        $this->assertSame('March 2025', $history->previous_repair_date);
        $this->assertSame('Mall kiosk', $history->previous_repair_provider);
        $this->assertSame('yes', $history->is_same_problem);
        $this->assertNull($ticket->findings);

        // Duplicate customer check: submitting same mobile (different spacing) reuses existing customer without duplicating
        $countBefore = Customer::query()->count();
        $this->actingAs($techA)->post(route('customers.store'), [
            'name' => 'Marco Duplicate',
            'mobile' => '0917 444 8821',
        ])->assertRedirect(route('repairs.create', ['customer_id' => $customer->id]))
            ->assertSessionHas('status_message');
        $this->assertSame($countBefore, Customer::query()->count());

        // Returning visit on SAME device with 'not_sure' preserves previous history row without overwriting
        $this->actingAs($techA)->post(route('repairs.store'), [
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'mobile' => $customer->mobile,
            'email' => $customer->email,
            'address' => $customer->address,
            'devices' => [
                [
                    'existing_device_id' => $ticket->device_id,
                    'type' => 'Phone',
                    'brand_model' => 'iPhone 14 Pro',
                    'problem_description' => 'Secondary speaker check',
                    'has_previous_repair' => 'not_sure',
                    'previous_problem' => 'Should be cleared when not_sure',
                ],
            ],
        ])->assertRedirect();

        $allDeviceHistories = DeviceRepairHistory::query()->where('device_id', $ticket->device_id)->get();
        $this->assertCount(2, $allDeviceHistories);
        $this->assertSame('Dropped on tile floor last year', $history->fresh()->previous_problem);
        $secondHistory = $allDeviceHistories->firstWhere('has_previous_repair', 'not_sure');
        $this->assertNotNull($secondHistory);
        $this->assertNull($secondHistory->previous_problem);

        // 2. Technician A records initial inspection & separate technical diagnosis
        $this->actingAs($techA)->patch(route('repairs.details', $ticket), [
            'inspection_form' => '1',
            'powers_on' => '1',
            'accessories_received' => '1',
            'findings' => 'Confirmed damaged OLED flex connector and swollen battery cell.',
            'recommended_repair' => 'Replace OLED assembly and OEM battery.',
            'customer_explanation' => 'We will fit a genuine display module and new battery.',
            'technician_remarks' => 'INTERNAL-ONLY-NOTE: Previous kiosk left missing EMI shield screw.',
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame('Diagnosing', $ticket->status);
        $this->assertSame($techA->id, $ticket->diagnosed_by_user_id);
        $this->assertNotSame($ticket->problem_description, $ticket->findings);

        // 3. Before customer approval & assignment, Technician CANNOT start In Progress or attach parts
        $this->actingAs($techA)->patch(route('repairs.status', $ticket), [
            'status' => 'In Progress',
        ])->assertForbidden();

        $this->actingAs($techA)->post(route('repairs.parts.attach', $ticket), [
            'part_id' => $part->id,
            'quantity' => 1,
        ])->assertForbidden();

        // 4. Technician prepares Quotation v1 -> status moves to Awaiting Customer Approval
        $this->actingAs($techA)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Damaged OLED assembly and swollen battery.',
            'recommended_repair' => 'Replace OLED panel and battery.',
            'parts_confirmed' => '1',
            'parts_summary' => 'OLED assembly + OEM battery',
            'parts_cost' => '3200',
            'labor_cost' => '800',
            'service_fee' => '0',
            'discount' => '0',
        ])->assertRedirect();

        $ticket->refresh();
        $q1 = RepairQuotation::query()->where('repair_ticket_id', $ticket->id)->where('version', 1)->firstOrFail();
        $this->assertSame('Awaiting Customer Approval', $ticket->status);
        $this->assertSame('Pending', $ticket->quotation_status);
        $this->assertEqualsWithDelta(4000.00, (float) $q1->estimated_total, 0.01);

        // Cashier CANNOT generate or view an invoice for a pending-approval ticket
        $this->actingAs($cashier)->get(route('invoices.for-ticket', $ticket))->assertForbidden();

        // 5. Technician records verbal/in-person Customer Approval -> moves to Awaiting Technician Assignment
        $this->actingAs($techA)->post(route('repairs.quotations.decision', [$ticket, $q1]), [
            'decision' => 'Approved',
            'decision_notes' => 'Customer verbally approved at the front counter.',
        ])->assertRedirect();

        $ticket->refresh();
        $q1->refresh();
        $this->assertSame('Approved', $q1->approval_status);
        $this->assertNotNull($q1->decided_at);
        $this->assertSame($techA->id, $q1->recorded_by_user_id);
        $this->assertSame('Approved', $ticket->quotation_status);
        $this->assertSame(1, $ticket->approved_quotation_version);
        $this->assertEqualsWithDelta(4000.00, (float) $ticket->approved_amount, 0.01);
        $this->assertSame('Awaiting Technician Assignment', $ticket->status);
        $this->assertNotNull($ticket->invoice);

        // Manager assigns Technician A to perform the repair -> status moves to Assigned
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $this->actingAs($manager)->post(route('repairs.assign', $ticket), [
            'technician_id' => $techA->id,
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame($techA->id, $ticket->technician_id);
        $this->assertSame('Assigned', $ticket->status);

        // Cashier STILL cannot view or pay an Approved ticket while repair status is Assigned (not Ready for Pickup)
        $this->actingAs($cashier)->get(route('invoices.show', $ticket->invoice))->assertForbidden();

        // 6. Technician starts repair and attaches part now that repair is approved & assigned
        $this->actingAs($techA)->patch(route('repairs.status', $ticket), [
            'status' => 'In Progress',
        ])->assertRedirect();

        $this->actingAs($techA)->post(route('repairs.parts.attach', $ticket), [
            'part_id' => $part->id,
            'quantity' => 1,
        ])->assertRedirect();

        // 7. Step 8: Technician discovers additional fault -> revised quotation v2 REQUIRES revision_reason
        $this->actingAs($techA)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Charging IC also shorted.',
            'recommended_repair' => 'Replace OLED, battery, and Tristar charging IC.',
            'parts_confirmed' => '1',
            'parts_cost' => '4000',
            'labor_cost' => '1200',
            'service_fee' => '0',
            'discount' => '0',
        ])->assertSessionHasErrors('revision_reason');

        // Submit revised quotation v2 with reason -> pauses work at Awaiting Customer Approval
        $this->actingAs($techA)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Charging IC also shorted.',
            'recommended_repair' => 'Replace OLED, battery, and Tristar charging IC.',
            'parts_confirmed' => '1',
            'parts_summary' => 'OLED + battery + charging IC',
            'parts_cost' => '4000',
            'labor_cost' => '1200',
            'service_fee' => '0',
            'discount' => '0',
            'revision_reason' => 'Shorted charging IC discovered during bench power draw test.',
        ])->assertRedirect();

        $ticket->refresh();
        $q2 = RepairQuotation::query()->where('repair_ticket_id', $ticket->id)->where('version', 2)->firstOrFail();
        $this->assertSame('Awaiting Customer Approval', $ticket->status);
        $this->assertSame('Pending', $q2->approval_status);

        // Cannot mark Ready for Pickup while revision v2 is still pending approval
        $this->actingAs($techA)->patch(route('repairs.status', $ticket), [
            'status' => 'Ready for Pickup',
            'quality_checked' => '1',
            'work_performed' => 'Completed',
        ])->assertSessionHasErrors('status');

        // Customer approves revised quotation v2 -> v1 preserved, approved total updated to 5200
        $this->actingAs($techA)->post(route('repairs.quotations.decision', [$ticket, $q2]), [
            'decision' => 'Approved',
            'decision_notes' => 'Customer approved revised amount by phone.',
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame(2, $ticket->approved_quotation_version);
        $this->assertEqualsWithDelta(5200.00, (float) $ticket->approved_amount, 0.01);
        $this->assertSame('Approved', $q1->fresh()->approval_status);
        $this->assertEqualsWithDelta(4000.00, (float) $q1->fresh()->estimated_total, 0.01);

        // 8. Step 9: Technician marks Ready for Pickup with completion summary
        $this->actingAs($techA)->patch(route('repairs.status', $ticket), [
            'status' => 'Ready for Pickup',
            'quality_checked' => '1',
            'work_performed' => 'Replaced OLED assembly, battery, and charging IC; tested full boot and charging.',
            'note' => 'All tests passed.',
            'notify_customer' => '1',
        ])->assertRedirect();

        $ticket->refresh();
        $invoice = $ticket->invoice->fresh();
        $this->assertSame('Ready for Pickup', $ticket->status);
        $this->assertEqualsWithDelta(5200.00, (float) $invoice->total_due, 0.01);

        // Technician CANNOT mark Released or access Cashier invoice
        $this->actingAs($techA)->patch(route('repairs.status', $ticket), ['status' => 'Released'])
            ->assertSessionHasErrors('status');
        $this->actingAs($techA)->get(route('invoices.show', $invoice))->assertForbidden();

        // 9. Step 10: Cashier sees eligible ticket in payment queue
        $this->actingAs($cashier)
            ->get(route('invoices.index', ['tab' => 'queue']))
            ->assertOk()
            ->assertSee($ticket->trackingReference())
            ->assertSee('5,200.00');

        // Cashier CANNOT release BEFORE payment
        $this->actingAs($cashier)->post(route('invoices.release', $invoice), ['identity_confirmed' => '1'])
            ->assertSessionHasErrors('release');

        // Cashier CANNOT underpay or tamper with approved amount via arbitrary discount field
        $this->actingAs($cashier)->post(route('invoices.pay', $invoice), [
            'payment_method' => 'Cash',
            'amount_received' => '1000',
            'discount' => '4200',
        ])->assertSessionHasErrors('amount_received');
        $this->assertFalse($invoice->fresh()->isPaid());

        // Cashier records full payment via GCash
        $this->actingAs($cashier)->post(route('invoices.pay', $invoice), [
            'payment_method' => 'GCash',
            'amount_received' => '5200',
            'payment_reference' => 'GCASH-889912',
            'payment_verified' => '1',
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
        $this->assertSame($cashier->id, $invoice->processed_by_user_id);
        $this->assertEqualsWithDelta(5200.00, (float) $invoice->total_due, 0.01);
        $this->assertSame('Ready for Pickup', $ticket->fresh()->status);

        // Duplicate payment MUST be rejected
        $this->actingAs($cashier)->post(route('invoices.pay', $invoice), [
            'payment_method' => 'Cash',
            'amount_received' => '5200',
        ])->assertSessionHasErrors('amount_received');

        // 10. Step 11: Cashier completes device release after payment -> marks Released + creates Warranty
        $this->actingAs($cashier)->post(route('invoices.release', $invoice), [
            'received_by_name' => 'Marco Villanueva',
            'identity_confirmed' => '1',
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame('Released', $ticket->status);
        $this->assertSame($cashier->id, $ticket->released_by_user_id);
        $this->assertNotNull($ticket->released_at);
        $this->assertTrue(Warranty::query()->where('repair_ticket_id', $ticket->id)->exists());

        // 11. Customer tracking portal shows accurate statuses and NEVER exposes internal technician_remarks
        $this->verifyRepairTracking($ticket);
        $this->get(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()
            ->assertSee('Released')
            ->assertSee('Approved')
            ->assertSee('Amount paid')
            ->assertSee('5,200.00')
            ->assertDontSee('INTERNAL-ONLY-NOTE');
    }

    public function test_declined_initial_quotation_blocks_repair_and_excludes_ticket_from_cashier_queue(): void
    {
        $techA = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $this->actingAs($techA)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Decline Test Customer',
            'mobile' => '0917-123-7744',
            'email' => 'decline.test@example.com',
            'address' => 'Poblacion, Quezon City',
            'devices' => [
                [
                    'type' => 'Phone',
                    'brand_model' => 'Galaxy S23',
                    'problem_description' => 'Motherboard water damage',
                    'has_previous_repair' => 'no',
                ],
            ],
        ])->assertRedirect();

        $customer = Customer::query()->where('name', 'Decline Test Customer')->firstOrFail();
        $ticket = RepairTicket::query()->where('customer_id', $customer->id)->firstOrFail();

        $this->actingAs($techA)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Corroded mainboard power rails.',
            'recommended_repair' => 'Board-level IC rework.',
            'parts_confirmed' => '1',
            'parts_cost' => '4500',
            'labor_cost' => '2500',
        ])->assertRedirect();

        $q1 = $ticket->quotations()->firstOrFail();

        // Customer declines estimate
        $this->actingAs($techA)->post(route('repairs.quotations.decision', [$ticket, $q1]), [
            'decision' => 'Declined',
            'decision_notes' => 'Customer decided not to repair.',
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame('Estimate Declined', $ticket->status);
        $this->assertSame('Declined', $ticket->quotation_status);
        $this->assertNotNull($q1->fresh()->decided_at);

        // Normal repair work is blocked
        $this->actingAs($techA)->patch(route('repairs.status', $ticket), [
            'status' => 'In Progress',
        ])->assertForbidden();

        $this->actingAs($techA)->patch(route('repairs.status', $ticket), [
            'status' => 'Ready for Pickup',
            'quality_checked' => '1',
        ])->assertForbidden();

        // Excluded from Cashier payment queue & Cashier blocked from opening/paying invoice
        $this->actingAs($cashier)
            ->get(route('invoices.index', ['tab' => 'queue']))
            ->assertOk()
            ->assertDontSee($ticket->ticket_number);

        $this->assertNull($ticket->invoice);

        $this->actingAs($cashier)
            ->get(route('invoices.for-ticket', $ticket))
            ->assertForbidden();
    }

    public function test_declined_revised_quotation_preserves_previously_approved_quotation_and_amount(): void
    {
        $techA = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $this->actingAs($techA)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Revision Decline Customer',
            'mobile' => '0917-555-6633',
            'email' => 'revision.decline@example.com',
            'address' => 'Poblacion, Quezon City',
            'devices' => [
                [
                    'type' => 'Laptop',
                    'brand_model' => 'ThinkPad T14',
                    'problem_description' => 'Battery replacement needed',
                    'has_previous_repair' => 'no',
                ],
            ],
        ])->assertRedirect();

        $customer = Customer::query()->where('name', 'Revision Decline Customer')->firstOrFail();
        $ticket = RepairTicket::query()->where('customer_id', $customer->id)->firstOrFail();

        // Approve v1 (₱2,500)
        $this->actingAs($techA)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Degraded battery cell.',
            'recommended_repair' => 'Replace internal battery.',
            'parts_confirmed' => '1',
            'parts_cost' => '2000',
            'labor_cost' => '500',
        ])->assertRedirect();
        $q1 = $ticket->quotations()->where('version', 1)->firstOrFail();

        $this->actingAs($techA)->post(route('repairs.quotations.decision', [$ticket, $q1]), [
            'decision' => 'Approved',
        ])->assertRedirect();

        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $this->actingAs($manager)->post(route('repairs.assign', $ticket), [
            'technician_id' => $techA->id,
        ])->assertRedirect();

        // Propose optional v2 (₱4,500) and customer declines v2
        $this->actingAs($techA)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Worn fan bearing found during teardown.',
            'recommended_repair' => 'Battery + cooling fan assembly replacement.',
            'parts_confirmed' => '1',
            'parts_cost' => '3500',
            'labor_cost' => '1000',
            'revision_reason' => 'Noisy cooling fan bearing.',
        ])->assertRedirect();
        $q2 = $ticket->quotations()->where('version', 2)->firstOrFail();
        $this->assertSame(RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL, $ticket->ticketDevices()->sole()->status);

        $this->actingAs($techA)->post(route('repairs.quotations.decision', [$ticket, $q2]), [
            'decision' => 'Declined',
            'decision_notes' => 'Customer wants battery only.',
        ])->assertRedirect();

        // Prior v1 approval & ₱2,500 amount MUST be preserved and ticket returns to In Progress
        $ticket->refresh();
        $this->assertSame('Approved', $ticket->quotation_status);
        $this->assertSame(1, $ticket->approved_quotation_version);
        $this->assertEqualsWithDelta(2500.00, (float) $ticket->approved_amount, 0.01);
        $this->assertSame('In Progress', $ticket->status);
        $this->assertSame(RepairTicket::STATUS_IN_PROGRESS, $ticket->ticketDevices()->sole()->status);
        $this->assertSame('Declined', $q2->fresh()->approval_status);
        $this->assertSame('Approved', $q1->fresh()->approval_status);
    }

    public function test_technician_cannot_view_or_modify_another_technicians_assigned_repairs(): void
    {
        $techB = User::query()->where('email', 'carlo@irepair.com')->firstOrFail();
        // RS-2041 is assigned to Jun (Technician A)
        $techATicket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();
        $part = Part::query()->firstOrFail();
        $q1 = $techATicket->quotations()->firstOrFail();

        // List views exclude Technician A's ticket
        $this->actingAs($techB)->get(route('dashboard'))->assertOk()->assertDontSee('RS-2041');
        $this->actingAs($techB)->get(route('repairs.index'))->assertOk()->assertDontSee('RS-2041');

        // Direct drawer param cannot expose Technician A's ticket
        $this->actingAs($techB)
            ->get(route('repairs.index', ['ticket' => 'RS-2041']))
            ->assertOk()
            ->assertDontSee('data-ticket-drawer', false);

        // Scan lookup cannot open Technician A's ticket
        $this->actingAs($techB)
            ->post(route('scan.lookup'), ['code' => 'RS-2041', 'mode' => 'lookup'])
            ->assertSessionHas('error_message');

        // Every direct backend endpoint returns 403 Forbidden
        $this->actingAs($techB)->get(route('repairs.show', $techATicket))->assertForbidden();
        $this->actingAs($techB)->patch(route('repairs.details', $techATicket), ['findings' => 'Tampered'])->assertForbidden();
        $this->actingAs($techB)->patch(route('repairs.status', $techATicket), ['status' => 'Ready for pickup'])->assertForbidden();
        $this->actingAs($techB)->post(route('repairs.quotations.store', $techATicket), [
            'identified_problem' => 'Hack',
            'recommended_repair' => 'Hack',
            'labor_cost' => '100',
        ])->assertForbidden();
        $this->actingAs($techB)->post(route('repairs.quotations.decision', [$techATicket, $q1]), [
            'decision' => 'Approved',
        ])->assertForbidden();
        $this->actingAs($techB)->post(route('repairs.parts.attach', $techATicket), ['part_id' => $part->id, 'quantity' => 1])->assertForbidden();
        $this->actingAs($techB)->post(route('repairs.notes.store', $techATicket), ['note' => 'Unauthorized note'])->assertForbidden();
        $this->actingAs($techB)->post(route('repairs.photos.store', $techATicket), [
            'stage' => 'during',
            'photo' => UploadedFile::fake()->image('hack.jpg'),
        ])->assertForbidden();
        $this->actingAs($techB)->post(route('repairs.messages.reply', $techATicket), ['body' => 'Unauthorized reply'])->assertForbidden();
        $this->actingAs($techB)->post(route('repairs.resend-email', $techATicket))->assertForbidden();
    }

    public function test_cashier_is_blocked_from_repairs_customers_devices_inventory_and_invoice_item_tampering(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();
        $readyInvoice = Invoice::query()->where('invoice_number', 'INV-2039')->firstOrFail();
        $inProgressInvoice = Invoice::query()->where('invoice_number', 'INV-2041')->firstOrFail();
        $part = Part::query()->firstOrFail();

        // Repair, device, customer, inventory, supplier endpoints are strictly forbidden
        $this->actingAs($cashier)->get(route('repairs.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('repairs.create'))->assertForbidden();
        $this->actingAs($cashier)->get(route('repairs.show', $ticket))->assertForbidden();
        $this->actingAs($cashier)->post(route('repairs.store'), [])->assertForbidden();
        $this->actingAs($cashier)->patch(route('repairs.details', $ticket), [])->assertForbidden();
        $this->actingAs($cashier)->patch(route('repairs.status', $ticket), ['status' => 'Ready for pickup'])->assertForbidden();
        $this->actingAs($cashier)->post(route('repairs.quotations.store', $ticket), [])->assertForbidden();
        $this->actingAs($cashier)->get(route('devices.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('customers.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('customers.store'), ['name' => 'Hack', 'mobile' => '0917-000-0000'])->assertForbidden();
        $this->actingAs($cashier)->get(route('parts.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('parts.store'), ['name' => 'Hack'])->assertForbidden();
        $this->actingAs($cashier)->post(route('parts.stock', $part), ['type' => 'in', 'quantity' => 5])->assertForbidden();
        $this->actingAs($cashier)->get(route('suppliers.index'))->assertForbidden();

        // Cashier CANNOT open in-progress (not Ready for pickup) invoice
        $this->actingAs($cashier)->get(route('invoices.show', $inProgressInvoice))->assertForbidden();

        // Cashier CANNOT alter line items on an eligible Ready-for-Pickup invoice
        $this->actingAs($cashier)->post(route('invoices.items.store', $readyInvoice), [
            'description' => 'Arbitrary fee',
            'quantity' => 1,
            'unit_price' => 500,
        ])->assertForbidden();

        // Cashier CAN view eligible Ready-for-Pickup invoice and does NOT see internal technician remarks
        $this->actingAs($cashier)
            ->get(route('invoices.show', $readyInvoice))
            ->assertOk()
            ->assertSee('INV-2039')
            ->assertDontSee('Add line item')
            ->assertDontSee('Back to repair');
    }

    public function test_manager_has_strictly_read_only_monitoring_access_and_cannot_mutate_operational_records(): void
    {
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $ticket = RepairTicket::query()->where('ticket_number', 'RS-2041')->firstOrFail();
        $readyInvoice = Invoice::query()->where('invoice_number', 'INV-2039')->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $part = Part::query()->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $q1 = $ticket->quotations()->firstOrFail();

        // Manager CAN monitor all allowed read-only pages
        $monitoringUrls = [
            route('dashboard'),
            route('repairs.index'),
            route('repairs.show', $ticket),
            route('devices.index'),
            route('customers.index'),
            route('technicians.index'),
            route('parts.index'),
            route('suppliers.index'),
            route('invoices.index'),
            route('invoices.show', $readyInvoice),
            route('warranty.index'),
            route('reports.index'),
            route('audit.index'),
            route('notifications.index'),
        ];

        foreach ($monitoringUrls as $url) {
            $this->actingAs($manager)->get($url)->assertOk();
        }

        // Manager UI shows Operations Manager & assignment tools, without technician/cashier mutation buttons
        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Operations Manager')
            ->assertDontSee('Register repair')
            ->assertDontSee('New repair');

        $this->actingAs($manager)
            ->get(route('repairs.show', $ticket))
            ->assertOk()
            ->assertSee('Operations Manager')
            ->assertSee('Device Status Progress')
            ->assertDontSee('Save inspection &amp; diagnosis', false)
            ->assertDontSee('Save progress update');

        $this->actingAs($manager)
            ->get(route('invoices.show', $readyInvoice))
            ->assertOk()
            ->assertDontSee('Confirm payment')
            ->assertDontSee('Add line item');

        // Direct backend write attempts outside Manager's authority MUST return 403 Forbidden
        $this->actingAs($manager)->get(route('repairs.create'))->assertForbidden();
        $this->actingAs($manager)->post(route('customers.store'), ['name' => 'Blocked', 'mobile' => '0917-000-1111'])->assertForbidden();
        $this->actingAs($manager)->patch(route('customers.update', $customer), ['name' => 'Blocked', 'mobile' => $customer->mobile])->assertForbidden();
        $this->actingAs($manager)->post(route('repairs.store'), [])->assertForbidden();
        $this->actingAs($manager)->post(route('repairs.quick-store'), ['customer_name' => 'X', 'device_model' => 'Y'])->assertForbidden();
        $this->actingAs($manager)->patch(route('repairs.details', $ticket), ['findings' => 'Manager override'])->assertForbidden();
        $this->actingAs($manager)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'X',
            'recommended_repair' => 'Y',
            'labor_cost' => '100',
        ])->assertForbidden();
        $this->actingAs($manager)->patch(route('repairs.status', $ticket), ['status' => 'Ready for Pickup'])->assertForbidden();
        $this->actingAs($manager)->post(route('repairs.parts.attach', $ticket), ['part_id' => $part->id, 'quantity' => 1])->assertForbidden();
        $this->actingAs($manager)->post(route('repairs.notes.store', $ticket), ['note' => 'Blocked'])->assertForbidden();
        $this->actingAs($manager)->post(route('repairs.photos.store', $ticket), [
            'stage' => 'during',
            'photo' => UploadedFile::fake()->image('blocked.jpg'),
        ])->assertForbidden();
        $this->actingAs($manager)->post(route('repairs.messages.reply', $ticket), ['body' => 'Blocked'])->assertForbidden();
        $this->actingAs($manager)->post(route('repairs.resend-email', $ticket))->assertForbidden();
        $this->actingAs($manager)->post(route('invoices.pay', $readyInvoice), [
            'payment_method' => 'Cash',
            'amount_received' => '2000',
        ])->assertForbidden();
        $this->actingAs($manager)->post(route('invoices.release', $readyInvoice))->assertForbidden();
        $this->actingAs($manager)->post(route('invoices.items.store', $readyInvoice), [
            'description' => 'Blocked',
            'quantity' => 1,
            'unit_price' => 100,
        ])->assertForbidden();
        $this->actingAs($manager)->post(route('parts.store'), ['name' => 'Blocked Part'])->assertForbidden();
        $this->actingAs($manager)->post(route('parts.stock', $part), ['type' => 'in', 'quantity' => 1])->assertForbidden();
        $this->actingAs($manager)->post(route('parts.reorder', $part))->assertForbidden();
        $this->actingAs($manager)->delete(route('parts.destroy', $part))->assertForbidden();
        $this->actingAs($manager)->post(route('suppliers.store'), ['name' => 'Blocked Supplier'])->assertForbidden();
        $this->actingAs($manager)->post(route('suppliers.purchases.store'), [
            'purchase_date' => 'Today',
            'supplier_name' => 'X',
            'part_name' => 'Y',
            'quantity' => 1,
            'total_cost' => 10,
        ])->assertForbidden();
        $this->actingAs($manager)->patch(route('technicians.update', $tech), ['specialty' => 'Blocked'])->assertForbidden();
        $this->actingAs($manager)->post(route('warranty.claims.store'), ['warranty_id' => 1, 'issue_description' => 'Blocked'])->assertForbidden();
    }
}
