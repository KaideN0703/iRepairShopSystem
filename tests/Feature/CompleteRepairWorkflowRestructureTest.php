<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\Part;
use App\Models\RepairAssignment;
use App\Models\RepairTicket;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompleteRepairWorkflowRestructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_end_to_end_separated_intake_diagnosis_portal_approval_manager_assignment_and_release(): void
    {
        $techA = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $techB = User::query()->where('email', 'carlo@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $part = Part::query()->where('stock_quantity', '>=', 2)->firstOrFail();
        $initialStock = $part->stock_quantity;

        // 1. Technician A receives the device
        $this->actingAs($techA)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Ana Santos',
            'mobile' => '0917-888-1122',
            'email' => 'ana.santos@example.com',
            'address' => 'Makati City',
            'devices' => [
                [
                    'type' => 'Phone',
                    'brand_model' => 'iPhone 15',
                    'physical_condition' => 'Minor frame scuff, screen intact',
                    'problem_description' => 'Will not charge past 5%',
                    'has_previous_repair' => 'no',
                ],
            ],
        ])->assertRedirect();

        $ticket = RepairTicket::query()
            ->whereHas('customer', static fn ($q) => $q->where('email', 'ana.santos@example.com'))
            ->firstOrFail();

        $this->assertSame($techA->id, $ticket->received_by_user_id);
        $this->assertNull($ticket->technician_id);
        $this->assertSame('Received', $ticket->status);
        $this->assertSame('Minor frame scuff, screen intact', $ticket->physical_condition);

        // 2. Technician A diagnoses the device & submits Estimate v1
        $this->actingAs($techA)->patch(route('repairs.details', $ticket), [
            'findings' => 'Faulty USB-C charging port flex.',
            'recommended_repair' => 'Replace charging port assembly.',
        ])->assertRedirect();

        $this->assertSame('Diagnosing', $ticket->fresh()->status);
        $this->assertSame($techA->id, $ticket->fresh()->diagnosed_by_user_id);

        $this->actingAs($techA)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Faulty USB-C charging port flex.',
            'recommended_repair' => 'Replace charging port assembly.',
            'parts_confirmed' => '1',
            'parts_summary' => $part->name,
            'parts_cost' => '1500',
            'labor_cost' => '500',
            'service_fee' => '0',
            'discount' => '0',
        ])->assertRedirect();

        $ticket->refresh();
        $q1 = $ticket->quotations()->where('version', 1)->firstOrFail();
        $this->assertSame('Awaiting Customer Approval', $ticket->status);

        $this->verifyRepairTracking($ticket);

        // 3. Customer approves Estimate v1 directly from Customer Portal
        $this->post(route('portal.quotations.decision', $q1), [
            'ref' => $ticket->trackingReference(),
            'decision' => 'Approved',
            'decision_notes' => 'Approved online',
        ])->assertRedirect();

        $ticket->refresh();
        $q1->refresh();
        $this->assertSame('Awaiting Technician Assignment', $ticket->status);
        $this->assertSame('Approved', $q1->approval_status);
        $this->assertSame('Customer Portal', $q1->decision_method);
        $this->assertNull($q1->recorded_by_user_id);

        // 4. Unauthorized roles CANNOT assign technicians
        $this->actingAs($techA)->post(route('repairs.assign', $ticket), ['technician_id' => $techA->id])->assertForbidden();
        $this->actingAs($cashier)->post(route('repairs.assign', $ticket), ['technician_id' => $techB->id])->assertForbidden();

        // 5. Manager views assignment queue and assigns DIFFERENT technician (Tech B)
        $this->actingAs($manager)
            ->get(route('assignments.index'))
            ->assertOk()
            ->assertSee($ticket->ticket_number)
            ->assertSee($techA->name);

        $this->actingAs($manager)->post(route('repairs.assign', $ticket), [
            'technician_id' => $techB->id,
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame($techB->id, $ticket->technician_id);
        $this->assertSame('Assigned', $ticket->status);
        $this->assertCount(1, $ticket->assignments()->where('status', RepairAssignment::STATUS_ACTIVE)->get());

        // 6. Receiving/diagnosing Tech A CANNOT start repair or attach parts now that Tech B is assigned
        $this->actingAs($techA)->patch(route('repairs.status', $ticket), ['status' => 'In Progress'])->assertForbidden();
        $this->actingAs($techA)->post(route('repairs.parts.attach', $ticket), ['part_id' => $part->id, 'quantity' => 1])->assertForbidden();

        // 7. Assigned Tech B starts repair & deducts parts from inventory
        $this->actingAs($techB)->patch(route('repairs.status', $ticket), ['status' => 'In Progress'])->assertRedirect();
        $this->actingAs($techB)->post(route('repairs.parts.attach', $ticket), ['part_id' => $part->id, 'quantity' => 1])->assertRedirect();

        $this->assertSame($initialStock - 1, $part->fresh()->stock_quantity);
        $this->assertTrue(
            StockMovement::query()
                ->where('repair_ticket_id', $ticket->id)
                ->where('part_id', $part->id)
                ->where('user_id', $techB->id)
                ->where('type', 'used')
                ->exists()
        );

        // Insufficient stock is rejected atomically
        $this->actingAs($techB)->post(route('repairs.parts.attach', $ticket), [
            'part_id' => $part->id,
            'quantity' => 9999,
        ])->assertSessionHasErrors();

        // 8. Tech B discovers additional issue -> submits revised Estimate v2
        $this->actingAs($techB)->post(route('repairs.quotations.store', $ticket), [
            'identified_problem' => 'Charging IC also damaged.',
            'recommended_repair' => 'Replace charging port assembly and charging IC.',
            'parts_confirmed' => '1',
            'parts_cost' => '2500',
            'labor_cost' => '1000',
            'revision_reason' => 'Shorted charging IC found during current draw test.',
        ])->assertRedirect();

        $ticket->refresh();
        $q2 = $ticket->quotations()->where('version', 2)->firstOrFail();
        $this->assertSame('Awaiting Customer Approval', $ticket->status);

        $this->get(route('portal.track', ['ref' => $ticket->trackingReference()]))
            ->assertOk()
            ->assertSee('Estimate for your approval')
            ->assertSee('3,500.00')
            ->assertSee('aria-labelledby="confirmDecision-title"', false)
            ->assertSee('<input id="att" name="attachment" type="file" accept="image/*"', false)
            ->assertDontSee('Pending (v2)')
            ->assertDontSee('Pending (v1)');

        // Customer approves revised Estimate v2 via Portal -> returns to In Progress (already assigned to Tech B)
        $this->post(route('portal.quotations.decision', $q2), [
            'ref' => $ticket->trackingReference(),
            'decision' => 'Approved',
        ])->assertRedirect();

        $this->assertSame('In Progress', $ticket->fresh()->status);

        // 9. Tech B cannot mark Ready for Pickup without completion summary
        $this->actingAs($techB)->patch(route('repairs.status', $ticket), [
            'status' => 'Ready for Pickup',
            'quality_checked' => '1',
        ])->assertSessionHasErrors('work_performed');

        // Tech B marks Ready for Pickup with completion summary
        $this->actingAs($techB)->patch(route('repairs.status', $ticket), [
            'status' => 'Ready for Pickup',
            'quality_checked' => '1',
            'work_performed' => 'Replaced charging port assembly and IC; verified fast charging.',
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame('Ready for Pickup', $ticket->status);
        $this->assertSame($techB->id, $ticket->completed_by_user_id);
        $this->assertNotNull($ticket->completed_at);

        // 10. Cashier records payment & releases device
        $invoice = $ticket->invoice->fresh();
        $this->actingAs($cashier)->post(route('invoices.pay', $invoice), [
            'payment_method' => 'Cash',
            'amount_received' => (float) $invoice->total_due,
        ])->assertRedirect();

        $this->actingAs($cashier)->post(route('invoices.release', $invoice), [
            'received_by_name' => 'Ana Santos',
            'identity_confirmed' => '1',
        ])->assertRedirect();

        $ticket->refresh();
        $this->assertSame('Released', $ticket->status);
        $this->assertSame($cashier->id, $ticket->released_by_user_id);

        // Audit trail recorded key actions
        $this->assertTrue(AuditLog::query()->where('ticket_number', $ticket->ticket_number)->exists());
    }

    public function test_manager_reassignment_requires_reason_and_maintains_single_active_assignment(): void
    {
        $techA = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $techB = User::query()->where('email', 'carlo@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $customer = Customer::query()->firstOrFail();

        $ticket = RepairTicket::query()->create([
            'ticket_number' => 'RS-REASSIGN-1',
            'customer_id' => $customer->id,
            'device_id' => $customer->devices()->firstOrFail()->id,
            'received_by_user_id' => $techA->id,
            'diagnosed_by_user_id' => $techA->id,
            'technician_id' => null,
            'problem_description' => 'No power',
            'quotation_status' => 'Approved',
            'approved_amount' => 1500,
            'approved_quotation_version' => 1,
            'estimate_agreed' => true,
            'status' => RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
        ]);

        // First assignment by Manager
        $this->actingAs($manager)->post(route('repairs.assign', $ticket), [
            'technician_id' => $techA->id,
        ])->assertRedirect();

        // Reassignment without reason MUST fail
        $this->actingAs($manager)->post(route('repairs.assign', $ticket), [
            'technician_id' => $techB->id,
        ])->assertSessionHasErrors('reason');

        // Reassignment with reason succeeds and closes previous active assignment
        $this->actingAs($manager)->post(route('repairs.assign', $ticket), [
            'technician_id' => $techB->id,
            'reason' => 'Tech A is out sick; reassigning to Tech B.',
        ])->assertRedirect();

        $this->assertSame($techB->id, $ticket->fresh()->technician_id);
        $this->assertSame(1, $ticket->assignments()->where('status', RepairAssignment::STATUS_ACTIVE)->count());
        $this->assertSame(1, $ticket->assignments()->where('status', RepairAssignment::STATUS_REASSIGNED)->count());
    }

    public function test_customer_can_submit_repair_inquiry_from_portal(): void
    {
        $response = $this->post(route('portal.inquiries.store'), [
            'name' => 'Marco Inquiry',
            'phone' => '0917-555-4321',
            'email' => 'marco.inquiry@example.com',
            'device_type' => 'Laptop',
            'device_brand' => 'Apple',
            'device_model' => 'MacBook Air M2',
            'issue_category' => 'Board / Hardware Repair',
            'problem_description' => 'Keyboard backlight flickering intermittently',
        ]);

        $response->assertRedirect();

        $inquiry = Inquiry::query()
            ->where('customer_email', 'marco.inquiry@example.com')
            ->firstOrFail();

        $this->assertSame(Inquiry::STATUS_NEW, $inquiry->status);
        $this->assertNull($inquiry->converted_repair_id);
    }
}
