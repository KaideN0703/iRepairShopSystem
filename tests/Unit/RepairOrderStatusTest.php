<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\RepairTicketDevice;
use App\Models\RepairTicketLog;
use App\Services\CustomerPortalService;
use App\Services\RepairOrderService;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RepairOrderStatusTest extends TestCase
{
    /**
     * @param  list<array{status: string, handed_over?: bool, invoice_status?: string}>  $devices
     */
    #[DataProvider('orderOutcomes')]
    public function test_order_status_reflects_custody_and_payment(array $devices, string $expectedStatus, int $expectedBalance = 0): void
    {
        $jobs = [];
        foreach ($devices as $index => $device) {
            $job = new RepairTicket([
                'ticket_number' => 'JOB-1-'.($index + 1),
                'status' => $device['status'],
                'released_at' => ($device['handed_over'] ?? false) ? now() : null,
                'repair_order_release_id' => ($device['handed_over'] ?? false) ? 1 : null,
                'quotation_status' => isset($device['invoice_status']) ? 'Approved' : 'Pending',
                'approved_amount' => isset($device['invoice_status']) ? 125.50 : null,
                'quality_checked_at' => $device['status'] === RepairTicket::STATUS_READY_FOR_PICKUP ? now() : null,
            ]);
            $job->setRelation('ticketDevices', new Collection);
            $job->setRelation('latestQuotation', null);
            $job->setRelation('invoice', isset($device['invoice_status']) ? new Invoice([
                'payment_status' => $device['invoice_status'],
                'total_due' => 125.50,
            ]) : null);
            $jobs[] = $job;
        }

        $order = (new RepairOrder)->setRelation('jobs', new Collection($jobs));
        $summary = (new RepairOrderService)->summary($order);

        $this->assertSame($expectedStatus, $summary['status']);
        $this->assertSame($expectedBalance, $summary['balance']);
    }

    public function test_a_returned_legacy_ticket_overrides_stale_device_stages_in_the_order_summary(): void
    {
        $job = new RepairTicket([
            'ticket_number' => 'RS-2041',
            'status' => RepairTicket::STATUS_UNREPAIRABLE,
            'released_at' => now(),
        ]);
        $job->setRelation('ticketDevices', new Collection([
            new RepairTicketDevice(['status' => RepairTicket::STATUS_IN_PROGRESS]),
            new RepairTicketDevice(['status' => RepairTicket::STATUS_RECEIVED]),
        ]));
        $job->setRelation('latestQuotation', null);
        $job->setRelation('invoice', null);
        $order = (new RepairOrder)->setRelation('jobs', new Collection([$job]));

        $summary = (new RepairOrderService)->summary($order);

        $this->assertSame('Closed', $summary['status']);
        $this->assertSame(['Returned' => 2], $summary['stage_counts']);
    }

    public function test_legacy_repair_stages_have_the_same_customer_and_staff_labels_as_current_stages(): void
    {
        foreach (RepairTicket::GROUP_MAP as $stored => $canonical) {
            $legacy = new RepairTicket(['status' => $stored]);
            $current = new RepairTicket(['status' => $canonical]);
            $this->assertSame($current->staffStatusLabel(), $legacy->staffStatusLabel());
            $this->assertSame($current->portalStatusLabel(), $legacy->portalStatusLabel());
            $this->assertSame($current->nextStatus(), $legacy->nextStatus());
            $this->assertContains($stored, RepairTicket::storedStatusesFor($canonical));
        }
    }

    public function test_legacy_active_repair_can_enter_quality_check_but_completed_cannot_reopen(): void
    {
        $active = new RepairTicket(['status' => 'Under repair']);
        $completed = new RepairTicket(['status' => 'Completed']);

        $this->assertTrue($active->canTransitionTo(RepairTicket::STATUS_QUALITY_CHECK));
        $this->assertFalse($completed->canTransitionTo(RepairTicket::STATUS_IN_PROGRESS));
    }

    public function test_repair_timeline_uses_workflow_order_when_testing_pickup_and_release_share_timestamps(): void
    {
        $at = now()->startOfSecond();
        $ticket = new RepairTicket(['quality_checked_at' => $at, 'status' => RepairTicket::STATUS_RELEASED, 'released_at' => $at]);
        $ticket->setRelation('invoice', null);
        $ticket->created_at = $at->copy()->subDay();
        $logs = [];
        foreach (['Received', 'Testing', 'Ready for Pickup', 'Released'] as $id => $status) {
            $log = new RepairTicketLog(['new_status' => $status]);
            $log->id = $id + 1;
            $log->created_at = $id === 0 ? $ticket->created_at : $at;
            $logs[] = $log;
        }
        $ticket->setRelation('logs', new Collection($logs));
        $tracking = app(CustomerPortalService::class)->tracking($ticket);
        $this->assertSame(['Received', 'Diagnosing', 'Under Repair', 'Testing', 'Ready for Pickup', 'Released'], array_column($tracking['steps'], 'label'));
        $this->assertSame('Released', $tracking['current']['label']);
        $this->assertEquals($at, $tracking['steps'][3]['date']);
        $this->assertEquals($at, $tracking['steps'][4]['date']);
        $this->assertEquals($at, $tracking['steps'][5]['date']);
    }

    /**
     * @return array<string, array{list<array{status: string, handed_over?: bool, invoice_status?: string}>, string, int?}>
     */
    public static function orderOutcomes(): array
    {
        $received = ['status' => RepairTicket::STATUS_RECEIVED];
        $ongoing = ['status' => RepairTicket::STATUS_AWAITING_PARTS];
        $ready = ['status' => RepairTicket::STATUS_READY_FOR_PICKUP, 'invoice_status' => 'Unpaid'];
        $released = ['status' => RepairTicket::STATUS_RELEASED, 'handed_over' => true, 'invoice_status' => 'Paid'];
        $cancelled = ['status' => RepairTicket::STATUS_CANCELLED];

        return [
            'all newly received' => [[$received, $received], 'Received'],
            'waiting and received devices' => [[$ongoing, $received], 'Devices at different stages'],
            'approval and intake require different actors' => [[['status' => 'Awaiting Approval'], $received], 'Devices at different stages'],
            'waiting for assignment' => [[['status' => RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT]], 'Awaiting Technician Assignment'],
            'one repair ready while another is ongoing' => [[$ready, $ongoing], 'Partially Ready', 12550],
            'all remaining devices available for pickup' => [[$ready, $cancelled], 'Ready for Pickup', 12550],
            'handover takes precedence over readiness' => [[$released, $ready], 'Partially Released', 12550],
            'missing handover record prevents completion' => [[['status' => RepairTicket::STATUS_RELEASED, 'invoice_status' => 'Paid']], 'Handover record needed'],
            'outstanding charges prevent completion' => [[[...$released, 'invoice_status' => 'Unpaid']], 'Partially Released', 12550],
            'all repaired and released' => [[$released, $released], 'Completed'],
            'all cancelled and returned' => [[[...$cancelled, 'handed_over' => true]], 'Cancelled'],
            'mixed settled outcomes' => [[$released, [...$cancelled, 'handed_over' => true]], 'Closed'],
        ];
    }
}
