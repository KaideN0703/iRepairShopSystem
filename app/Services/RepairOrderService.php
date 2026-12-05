<?php

namespace App\Services;

use App\Models\RepairOrder;
use App\Models\RepairTicket;

class RepairOrderService
{
    /**
     * @return array{status: string, devices: int, diagnosing: int, ongoing: int, ready: int, released: int, returned: int, returns_due: int, returns: int, pending_estimates: int, pending_diagnosis: int, pending: int, approved: int, declined: int, charges: int, paid: int, balance: int}
     */
    public function summary(RepairOrder $order): array
    {
        $order->loadMissing(['jobs.ticketDevices', 'jobs.invoice', 'jobs.latestQuotation']);
        $totals = array_fill_keys(['devices', 'diagnosing', 'ongoing', 'ready', 'released', 'returned', 'returns_due', 'returns', 'pending_estimates', 'pending_diagnosis', 'pending', 'approved', 'declined', 'charges', 'paid', 'balance'], 0);
        $allReceived = true;
        $cancelled = $settled = 0;

        foreach ($order->jobs as $job) {
            $count = max($job->ticketDevices->count(), 1);
            $totals['devices'] += $count;
            $allReceived = $allReceived && $job->statusGroup() === RepairTicket::STATUS_RECEIVED;

            $invoice = $job->invoice;
            $paid = $invoice?->isPaid() ?? false;
            $charges = $paid || $job->isEligibleForPayment()
                || ($invoice !== null && $job->status === RepairTicket::STATUS_RELEASED && $job->hasApprovedQuotation());
            $balance = 0;
            if ($charges) {
                $amount = (int) round((float) ($invoice?->total_due ?? $job->approved_amount) * 100);
                $totals['charges'] += $amount;
                $totals['paid'] += $paid ? $amount : 0;
                $balance = $paid ? 0 : $amount;
                $totals['balance'] += $balance;
            }

            if ($job->latestQuotation?->isPending()) {
                $totals['pending'] += (int) round((float) $job->latestQuotation->estimated_total * 100);
                $totals['pending_estimates'] += $count;
            } elseif ($job->hasApprovedQuotation()) {
                $totals['approved'] += (int) round((float) $job->approved_amount * 100);
            } elseif ($job->latestQuotation?->isDeclined()) {
                $totals['declined'] += (int) round((float) $job->latestQuotation->estimated_total * 100);
            } elseif (! $job->isClosed()) {
                $totals['pending_diagnosis'] += $count;
            }

            if ($job->status === RepairTicket::STATUS_RELEASED) {
                $totals['released'] += $job->hasResolvedCustody() ? $count : 0;
                $settled += $job->hasResolvedCustody() && $balance === 0 ? $count : 0;
            } elseif ($job->isReturnOutcome()) {
                $totals['returns'] += $count;
                if ($job->hasResolvedCustody() && $balance === 0) {
                    $totals['returned'] += $count;
                    $settled += $count;
                    $cancelled += $job->isCancelled() ? $count : 0;
                } else {
                    $totals['returns_due'] += $count;
                }
            } elseif ($job->isReadyForPickup()) {
                $totals['ready'] += $count;
            } else {
                $totals['ongoing'] += $count;
                if (in_array($job->statusGroup(), [RepairTicket::STATUS_RECEIVED, RepairTicket::STATUS_DIAGNOSING], true)) {
                    $totals['diagnosing'] += $count;
                }
            }
        }

        $approvedUnpaid = max(0, $totals['approved'] - $totals['paid']);
        $combinedEstimates = $totals['approved'] + $totals['pending'];

        return ['status' => match (true) {
            $totals['devices'] === 0, $allReceived => 'Received',
            $settled === $totals['devices'] && $totals['released'] === $settled => 'Completed',
            $settled === $totals['devices'] && $cancelled === $settled => 'Cancelled',
            $settled === $totals['devices'] => 'Closed',
            $totals['released'] + $totals['returned'] > 0 => 'Partially Released',
            $totals['ready'] + $totals['returns_due'] > 0 && $totals['ongoing'] === 0 => 'Ready for Pickup',
            $totals['ready'] + $totals['returns_due'] > 0 => 'Partially Ready',
            default => 'In Progress',
        }, 'combined_estimates' => $combinedEstimates, 'approved_unpaid' => $approvedUnpaid] + $totals;
    }
}
