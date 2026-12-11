<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Device;
use App\Models\Inquiry;
use App\Models\MonthlyRevenue;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffWorkflowNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_device_directory_preserves_the_selected_customer_and_device(): void
    {
        $admin = User::where('email', 'admin@irepair.com')->firstOrFail();
        $device = Device::firstOrFail();
        $url = route('repairs.create', ['customer_id' => $device->customer_id, 'device_id' => $device->id]);

        $this->actingAs($admin)->get(route('devices.index'))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertViewHas('prefillDeviceId', $device->id);
        $this->get(route('repairs.create', ['device_id' => $device->id]))->assertOk()->assertViewHas('prefillDeviceId', null);
    }

    public function test_assignment_queue_links_and_customer_approval_filters_preserve_the_selected_repair(): void
    {
        $manager = User::where('email', 'lea@irepair.com')->firstOrFail();
        $assignment = RepairTicket::firstOrFail();
        $assignment->update(['technician_id' => null, 'status' => RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT, 'quotation_status' => 'Approved']);
        $pending = RepairTicket::whereKeyNot($assignment->id)->firstOrFail();
        $pending->update(['status' => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL, 'quotation_status' => 'Pending']);

        $dashboard = $this->actingAs($manager)->get(route('dashboard', ['group' => 'Awaiting customer approval']));
        $dashboard->assertOk()
            ->assertSee(route('assignments.index', ['q' => $assignment->ticket_number]))
            ->assertViewHas('benchTickets', fn ($tickets) => $tickets->contains($pending) && ! $tickets->contains($assignment));
        $this->get(route('repairs.index', ['status' => RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT]))
            ->assertOk()->assertViewHas('tickets', fn ($tickets) => $tickets->contains($assignment) && ! $tickets->contains($pending));
    }

    public function test_technician_due_summary_counts_only_their_own_overdue_or_due_today_repairs(): void
    {
        $technician = User::where('email', 'jun@irepair.com')->firstOrFail();
        $otherTechnician = User::where('role', 'Technician')->whereKeyNot($technician->id)->firstOrFail();
        RepairTicket::query()->update(['due_date' => today()->addWeek(), 'due_label' => null]);
        $mineOverdue = RepairTicket::factory()->create(['technician_id' => $technician->id, 'status' => RepairTicket::STATUS_IN_PROGRESS, 'due_date' => today()->subDay()]);
        $mineDueToday = RepairTicket::factory()->create(['technician_id' => $technician->id, 'status' => RepairTicket::STATUS_IN_PROGRESS, 'due_date' => today()]);
        RepairTicket::factory()->create(['technician_id' => $technician->id, 'status' => RepairTicket::STATUS_IN_PROGRESS, 'due_date' => today()->addDays(3)]);
        RepairTicket::factory()->create(['technician_id' => $otherTechnician->id, 'status' => RepairTicket::STATUS_IN_PROGRESS, 'due_date' => today()->subDay()]);

        $this->actingAs($technician)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('benchDueCount', 2)
            ->assertSee($mineOverdue->ticket_number)
            ->assertSee($mineDueToday->ticket_number)
            ->assertSee('Due today or overdue');
    }

    public function test_technician_dashboard_keeps_customer_approval_out_of_intake_and_diagnosis(): void
    {
        $technician = User::where('email', 'jun@irepair.com')->firstOrFail();
        $awaitingApproval = RepairTicket::firstOrFail();
        $awaitingApproval->update([
            'status' => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
            'technician_id' => null,
        ]);

        $this->actingAs($technician)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('intakeDiagnosisTickets', fn ($tickets) => ! $tickets->contains($awaitingApproval));

        $this->get(route('repairs.index', ['scope' => 'diagnoses', 'q' => $awaitingApproval->ticket_number]))
            ->assertOk()
            ->assertViewHas('tickets', fn ($tickets): bool => $tickets->isEmpty());

        $this->get(route('dashboard', ['q' => 'no-matching-device-or-ticket']))
            ->assertOk()
            ->assertViewHas('groupTiles', fn (array $groups): bool => array_sum(array_column($groups, 'count')) === 0);
    }

    public function test_admin_overdue_shortcut_only_lists_unfinished_repairs_past_due(): void
    {
        $admin = User::where('email', 'admin@irepair.com')->firstOrFail();
        $overdue = RepairTicket::factory()->create(['due_date' => today()->subDay()]);
        $dueToday = RepairTicket::factory()->create(['due_date' => today()]);
        $ready = RepairTicket::factory()->create([
            'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
            'due_date' => today()->subDay(),
        ]);
        $closed = RepairTicket::factory()->create([
            'status' => RepairTicket::STATUS_RELEASED,
            'due_date' => today()->subDay(),
        ]);
        $url = route('repairs.index', ['status' => 'overdue']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee($url)
            ->assertViewHas('overdueCount', 1);
        $this->get($url)->assertOk()->assertViewHas('tickets', fn ($tickets): bool => $tickets->contains($overdue)
            && ! $tickets->contains($dueToday)
            && ! $tickets->contains($ready)
            && ! $tickets->contains($closed));
    }

    public function test_admin_stock_alert_opens_a_list_of_low_and_out_of_stock_parts(): void
    {
        $admin = User::where('email', 'admin@irepair.com')->firstOrFail();
        $atThreshold = Part::factory()->create(['code' => 'TEST-THRESHOLD', 'stock_quantity' => 2, 'reorder_level' => 2]);
        $outOfStock = Part::factory()->create(['code' => 'TEST-OUT', 'stock_quantity' => 0, 'reorder_level' => 2]);
        $inStock = Part::factory()->create(['code' => 'TEST-IN-STOCK', 'stock_quantity' => 3, 'reorder_level' => 2]);
        $url = route('parts.index', ['status' => 'reorder']);

        $dashboard = $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee($url);
        $this->get($url)->assertOk()->assertViewHas('parts', fn ($parts): bool => $parts->total() === $dashboard->viewData('lowStockAlertCount')
            && $parts->contains($atThreshold)
            && $parts->contains($outOfStock)
            && ! $parts->contains($inStock));
    }

    public function test_admin_revenue_uses_paid_invoice_totals_for_today_and_each_month(): void
    {
        $this->travelTo(now()->setDate(2027, 2, 5));
        $admin = User::where('email', 'admin@irepair.com')->firstOrFail();
        MonthlyRevenue::query()->create(['year' => 2027, 'month_number' => 2, 'month_short' => 'Feb', 'amount' => 90000]);
        $ticket = RepairTicket::factory()->create();
        $ticket->invoice()->create([
            'invoice_number' => 'INV-DASHBOARD-2027',
            'customer_id' => $ticket->customer_id,
            'total_due' => 2300,
            'payment_status' => 'Paid',
            'paid_at' => now(),
        ]);
        $earlierTicket = RepairTicket::factory()->create();
        $earlierTicket->invoice()->create([
            'invoice_number' => 'INV-DASHBOARD-JAN',
            'customer_id' => $earlierTicket->customer_id,
            'total_due' => 1900,
            'payment_status' => 'Paid',
            'paid_at' => now()->subMonth(),
        ]);
        $unpaidTicket = RepairTicket::factory()->create();
        $unpaidTicket->invoice()->create([
            'invoice_number' => 'INV-DASHBOARD-UNPAID',
            'customer_id' => $unpaidTicket->customer_id,
            'total_due' => 4900,
        ]);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertViewHas('revenueToday', 2300.0)
            ->assertViewHas('monthlyRevenue', fn (array $months): bool => array_column($months, 'amount') === [1900.0, 2300.0])
            ->assertViewHas('dailyRevenue', fn (array $days): bool => count($days) === 30
                && end($days) === ['date' => '2027-02-05', 'amount' => 2300.0]
                && array_sum(array_column($days, 'amount')) === 2300.0);
    }

    public function test_income_reports_use_paid_invoices_for_every_calendar_month_in_the_period(): void
    {
        $this->travelTo(now()->setDate(2027, 4, 10));
        $manager = User::where('email', 'lea@irepair.com')->firstOrFail();
        MonthlyRevenue::query()->create(['year' => 2027, 'month_number' => 2, 'month_short' => 'Feb', 'amount' => 90000]);
        foreach ([['INV-JAN', 1900, now()->setDate(2027, 1, 15)], ['INV-APR-A', 2000.50, now()], ['INV-APR-B', 299.50, now()], ['INV-UNPAID', 4900, null]] as [$number, $total, $paidAt]) {
            $ticket = RepairTicket::factory()->create();
            $ticket->invoice()->create([
                'invoice_number' => $number,
                'customer_id' => $ticket->customer_id,
                'total_due' => $total,
                'payment_status' => $paidAt ? 'Paid' : 'Unpaid',
                'paid_at' => $paidAt,
            ]);
        }

        $yearToDate = $this->actingAs($manager)->get(route('reports.index', ['tab' => 'Income']))->assertOk();
        $this->assertSame([1900.0, 0.0, 0.0, 2300.0], array_column($yearToDate->viewData('incomeSeries'), 'amount'));
        $this->assertSame(['Jan 2027', '1900.00'], $yearToDate->viewData('reportData')['rows'][0]);
        $this->assertSame('₱4,200.00', $yearToDate->viewData('reportData')['tiles'][0]['n']);
        $this->assertSame('₱2,300.00', $yearToDate->viewData('reportData')['tiles'][2]['n']);

        $lastThreeMonths = $this->get(route('reports.index', ['tab' => 'Income', 'period' => '3m']))->assertOk();
        $this->assertSame(['Feb', 'Mar', 'Apr'], array_column($lastThreeMonths->viewData('incomeSeries'), 'month'));
        $this->assertSame([0.0, 0.0, 2300.0], array_column($lastThreeMonths->viewData('incomeSeries'), 'amount'));

        $this->get(route('dashboard'))->assertOk()->assertViewHas('ytdIncomeTotal', 4200.0);
    }

    public function test_admin_dashboard_distinguishes_intake_devices_from_orders_and_limits_recent_repairs(): void
    {
        $this->travelTo(today()->setDate(2027, 2, 5));
        $admin = User::where('email', 'admin@irepair.com')->firstOrFail();
        $before = $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $customer = Customer::factory()->create();
        $order = RepairOrder::begin($customer);
        $oldRepair = RepairTicket::factory()->for($customer)->create(['created_at' => today()->subDay()]);
        $orderJobs = RepairTicket::factory()->count(2)->for($customer)->for($order)->create();
        foreach ($orderJobs as $job) {
            $job->ticketDevices()->create([
                'device_id' => $job->device_id,
                'problem_description' => $job->problem_description,
                'status' => $job->status,
            ]);
        }
        $orderJobs->first()->ticketDevices()->create([
            'device_id' => Device::factory()->for($customer)->create()->id,
            'problem_description' => 'Legacy second device',
            'status' => RepairTicket::STATUS_RECEIVED,
        ]);
        $legacyJobs = RepairTicket::factory()->count(4)->create();
        $legacyJobs[0]->update(['status' => 'Under repair']);
        $legacyJobs[1]->update(['status' => RepairTicket::STATUS_IN_PROGRESS]);
        $legacyJobs[2]->update(['status' => 'Completed']);
        $lastFive = $orderJobs->take(-1)->concat($legacyJobs)->reverse()->pluck('id')->values()->all();

        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('devicesReceivedToday', 7)
            ->assertViewHas('activeRepairCount', $before->viewData('activeRepairCount') + 6)
            ->assertViewHas('readyForPickupCount', $before->viewData('readyForPickupCount') + 1)
            ->assertViewHas('repairStatusCounts', fn (array $counts): bool => $counts[RepairTicket::STATUS_IN_PROGRESS]
                === ($before->viewData('repairStatusCounts')[RepairTicket::STATUS_IN_PROGRESS] ?? 0) + 2
                && ! isset($counts['Under repair']) && ! isset($counts['Completed']))
            ->assertViewHas('recentRepairs', fn ($repairs): bool => $repairs->pluck('id')->all() === $lastFive && ! $repairs->contains($oldRepair))
            ->assertSee('View all repairs')
            ->assertDontSee('admin-queue-search', false);
    }

    public function test_inquiry_status_is_rechecked_when_prefilled_intake_is_submitted(): void
    {
        $admin = User::where('email', 'admin@irepair.com')->firstOrFail();
        $inquiry = Inquiry::create([
            'reference_number' => 'INQ-TEST-HANDOFF', 'customer_name' => 'Nora Cruz',
            'customer_email' => 'nora@example.com', 'customer_phone' => '09171234567',
            'device_type' => 'Phone', 'device_brand' => 'Apple', 'device_model' => 'iPhone',
            'issue_category' => 'Screen', 'problem_description' => 'Broken screen',
            'status' => Inquiry::STATUS_CLOSED, 'access_token_hash' => hash('sha256', 'test-handoff'),
        ]);

        $this->actingAs($admin)->post(route('repairs.store'), [
            'inquiry_id' => $inquiry->id, 'customer_mode' => 'new', 'name' => $inquiry->customer_name,
            'email' => $inquiry->customer_email, 'mobile' => $inquiry->customer_phone, 'address' => 'Test street',
            'devices' => [['type' => 'Phone', 'brand_model' => 'Apple iPhone', 'problem_description' => 'Broken screen']],
        ])->assertSessionHasErrors('inquiry_id');

        $this->assertNull($inquiry->fresh()->converted_repair_id);
    }

    public function test_linked_inquiry_cannot_be_converted_to_another_customers_order(): void
    {
        $admin = User::where('role', 'Administrator')->firstOrFail();
        [$owner, $otherCustomer] = Customer::query()->limit(2)->get()->all();
        $inquiry = Inquiry::create([
            'reference_number' => 'INQ-LINKED-OWNER',
            'customer_id' => $owner->id,
            'customer_name' => $owner->name,
            'customer_email' => $owner->email,
            'customer_phone' => $owner->mobile,
            'device_type' => 'Phone', 'device_brand' => 'Apple', 'device_model' => 'iPhone',
            'issue_category' => 'Screen', 'problem_description' => 'Broken screen',
            'status' => Inquiry::STATUS_NEW, 'access_token_hash' => hash('sha256', 'linked-owner'),
        ]);

        $this->actingAs($admin)->post(route('repairs.store'), [
            'inquiry_id' => $inquiry->id, 'customer_mode' => 'existing', 'customer_id' => $otherCustomer->id,
            'email' => 'another-customer@example.test', 'mobile' => '09171234568', 'address' => 'Test street',
            'devices' => [['type' => 'Phone', 'brand_model' => 'Apple iPhone', 'problem_description' => 'Broken screen']],
        ])->assertSessionHasErrors('customer_id');

        $this->assertSame($owner->id, $inquiry->fresh()->customer_id);
        $this->assertNull($inquiry->fresh()->converted_repair_id);
    }

    public function test_cashier_viewing_converted_inquiry_gets_order_link_instead_of_forbidden_workbench_link(): void
    {
        $cashier = User::where('role', 'Cashier')->firstOrFail();
        $device = Device::firstOrFail();
        $order = RepairOrder::create([
            'reference_number' => 'REP-2026-CASHIER01',
            'customer_id' => $device->customer_id,
            'received_by_user_id' => $cashier->id,
        ]);
        $ticket = RepairTicket::create([
            'ticket_number' => 'JOB-2026-9901',
            'repair_order_id' => $order->id,
            'customer_id' => $device->customer_id,
            'device_id' => $device->id,
            'problem_description' => 'Cracked glass',
            'status' => RepairTicket::STATUS_RECEIVED,
        ]);

        $inquiry = Inquiry::create([
            'reference_number' => 'INQ-CASHIER-LINK',
            'customer_name' => 'Ana Lim',
            'customer_email' => 'ana@example.com',
            'customer_phone' => '09171234568',
            'device_type' => 'Phone',
            'device_brand' => 'Samsung',
            'device_model' => 'S24',
            'issue_category' => 'Screen',
            'problem_description' => 'Cracked glass',
            'status' => Inquiry::STATUS_CONVERTED_TO_REPAIR,
            'converted_repair_id' => $ticket->id,
            'access_token_hash' => hash('sha256', 'cashier-link'),
        ]);

        $response = $this->actingAs($cashier)->get(route('inquiries.index', ['inquiry' => $inquiry->id]));
        $response->assertOk()
            ->assertSee(route('repair-orders.show', $order))
            ->assertDontSee(route('repairs.show', $ticket));
    }

    public function test_inventory_staff_scanning_repair_order_reference_gets_error_message_instead_of_forbidden(): void
    {
        $inv = User::where('role', 'Inventory Staff')->firstOrFail();
        $device = Device::firstOrFail();
        $order = RepairOrder::create([
            'reference_number' => 'REP-2026-INVSCAN01',
            'customer_id' => $device->customer_id,
            'received_by_user_id' => $inv->id,
        ]);
        RepairTicket::create([
            'ticket_number' => 'JOB-2026-9902',
            'repair_order_id' => $order->id,
            'customer_id' => $device->customer_id,
            'device_id' => $device->id,
            'problem_description' => 'Battery drain',
            'status' => RepairTicket::STATUS_RECEIVED,
        ]);

        $this->actingAs($inv)
            ->from(route('parts.index'))
            ->post(route('scan.lookup'), [
                'code' => $order->reference_number,
                'mode' => 'lookup',
            ])
            ->assertRedirect(route('parts.index'))
            ->assertSessionHas('error_message');
    }

    public function test_repairs_page_filters_received_today_via_search_bar_dropdown(): void
    {
        $this->travelTo(today()->setDate(2027, 3, 10));
        $admin = User::where('email', 'admin@irepair.com')->firstOrFail();
        $todayTicket = RepairTicket::factory()->create(['created_at' => now()]);
        $yesterdayTicket = RepairTicket::factory()->create(['created_at' => now()->subDay()]);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee(route('repairs.index', ['status' => 'received_today']));

        $response = $this->actingAs($admin)->get(route('repairs.index', ['status' => 'received_today']));
        $response->assertOk()
            ->assertSee('id="repairs-status-filter"', false)
            ->assertSee('Received today (1)')
            ->assertSee('Active repairs (')
            ->assertSee('Intake &amp; diagnosis (', false)
            ->assertDontSee('aria-label="Repair queues"', false)
            ->assertViewHas('receivedTodayCount', 1)
            ->assertViewHas('tickets', fn ($tickets): bool => $tickets->contains($todayTicket) && ! $tickets->contains($yesterdayTicket));
    }

    public function test_command_palette_quick_actions_follow_each_roles_permissions(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('New repair intake')
            ->assertSee('Show low and out-of-stock parts');

        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('New repair intake');

        $this->actingAs($cashier)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Scan a barcode or job number')
            ->assertDontSee('New repair intake')
            ->assertDontSee('Show low and out-of-stock parts');
    }
}
