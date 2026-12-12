<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Services\ReportAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomersReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_visits_repairs_and_latest_reference_per_customer(): void
    {
        $repeat = Customer::factory()->create(['name' => 'Repeat Customer']);
        $order = RepairOrder::query()->create(['customer_id' => $repeat->id, 'reference_number' => 'REP-2026-REPORTTEST01']);
        RepairTicket::factory()->count(2)->create(['customer_id' => $repeat->id, 'repair_order_id' => $order->id]);
        RepairTicket::factory()->create(['customer_id' => $repeat->id, 'ticket_number' => 'RS-6601']);
        $firstTimer = Customer::factory()->create(['name' => 'First Timer']);
        RepairTicket::factory()->create(['customer_id' => $firstTimer->id, 'ticket_number' => 'RS-6602']);
        Customer::factory()->create(['name' => 'No Repairs Yet']);

        $report = app(ReportAnalyticsService::class)->buildReportTab('Customers');

        $rows = collect($report['rows'])->keyBy(0);
        $this->assertSame(['Repeat Customer', '2', '3', 'RS-6601'], $rows['Repeat Customer']);
        $this->assertSame(['First Timer', '1', '1', 'RS-6602'], $rows['First Timer']);
        $this->assertSame(['No Repairs Yet', '0', '0', '-'], $rows['No Repairs Yet']);
        $this->assertSame(
            [['n' => 3, 'label' => 'Customers'], ['n' => 4, 'label' => 'Device repairs'], ['n' => 1, 'label' => 'Repeat customers']],
            $report['tiles'],
        );
    }
}
