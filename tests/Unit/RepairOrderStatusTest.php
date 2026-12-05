<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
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
            'one job awaiting parts' => [[$ongoing, $received], 'In Progress'],
            'one repair ready while another is ongoing' => [[$ready, $ongoing], 'Partially Ready', 12550],
            'all remaining devices available for pickup' => [[$ready, $cancelled], 'Ready for Pickup', 12550],
            'handover takes precedence over readiness' => [[$released, $ready], 'Partially Released', 12550],
            'missing handover record prevents completion' => [[['status' => RepairTicket::STATUS_RELEASED, 'invoice_status' => 'Paid']], 'In Progress'],
            'outstanding charges prevent completion' => [[[...$released, 'invoice_status' => 'Unpaid']], 'Partially Released', 12550],
            'all repaired and released' => [[$released, $released], 'Completed'],
            'all cancelled and returned' => [[[...$cancelled, 'handed_over' => true]], 'Cancelled'],
            'mixed settled outcomes' => [[$released, [...$cancelled, 'handed_over' => true]], 'Closed'],
        ];
    }
}
