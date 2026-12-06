<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\RepairTicketDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class RepairOrderService
{
    /**
     * @return array{status: string, stage_counts: array<string, int>, combined_estimates: int, approved_unpaid: int, devices: int, diagnosing: int, ongoing: int, ready: int, released: int, returned: int, returns_due: int, returns: int, pending_estimates: int, pending_diagnosis: int, pending: int, approved: int, declined: int, charges: int, paid: int, balance: int}
     */
    public function summary(RepairOrder $order): array
    {
        $order->loadMissing(['jobs.ticketDevices', 'jobs.invoice', 'jobs.latestQuotation']);
        $totals = array_fill_keys(['devices', 'diagnosing', 'ongoing', 'ready', 'released', 'returned', 'returns_due', 'returns', 'pending_estimates', 'pending_diagnosis', 'pending', 'approved', 'declined', 'charges', 'paid', 'balance'], 0);
        $stageCounts = [];
        $cancelled = $settled = 0;

        foreach ($order->jobs as $job) {
            $count = max($job->ticketDevices->count(), 1);
            $totals['devices'] += $count;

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

            // Modern jobs own one device. Older orders can track several device stages under one job.
            $statuses = $job->ticketDevices->count() > 1
                ? $job->ticketDevices->map(fn (RepairTicketDevice $device): string => $job->statusForDevice($device))->all()
                : [$job->status];
            foreach ($statuses as $storedStatus) {
                $status = RepairTicket::canonicalStatus($storedStatus);
                $stage = RepairTicket::workflowStepLabel($status);
                if ($status === RepairTicket::STATUS_RELEASED) {
                    if ($job->hasResolvedCustody()) {
                        $totals['released']++;
                        $settled += $balance === 0 ? 1 : 0;
                    } else {
                        $stage = 'Handover record needed';
                    }
                } elseif (in_array($status, RepairTicket::RETURN_STATUSES, true)) {
                    $totals['returns']++;
                    if ($job->hasResolvedCustody() && $balance === 0) {
                        $stage = 'Returned';
                        $totals['returned']++;
                        $settled++;
                        $cancelled += $status === RepairTicket::STATUS_CANCELLED ? 1 : 0;
                    } else {
                        $stage = 'Available for return';
                        $totals['returns_due']++;
                    }
                } elseif ($status === RepairTicket::STATUS_READY_FOR_PICKUP) {
                    $totals['ready']++;
                } elseif (in_array($status, [RepairTicket::STATUS_IN_PROGRESS, RepairTicket::STATUS_QUALITY_CHECK], true)) {
                    $totals['ongoing']++;
                } elseif ($status === RepairTicket::STATUS_DIAGNOSING) {
                    $totals['diagnosing']++;
                }
                $stageCounts[$stage] = ($stageCounts[$stage] ?? 0) + 1;
            }
        }

        $approvedUnpaid = max(0, $totals['approved'] - $totals['paid']);
        $combinedEstimates = $totals['approved'] + $totals['pending'];

        return ['status' => match (true) {
            $totals['devices'] === 0 => 'Received',
            $settled === $totals['devices'] && $totals['released'] === $settled => 'Completed',
            $settled === $totals['devices'] && $cancelled === $settled => 'Cancelled',
            $settled === $totals['devices'] => 'Closed',
            $totals['released'] + $totals['returned'] > 0 => 'Partially Released',
            $totals['ready'] > 0 && $totals['devices'] === $totals['ready'] + $totals['returns_due'] => 'Ready for Pickup',
            count($stageCounts) === 1 => array_key_first($stageCounts),
            $totals['ready'] + $totals['returns_due'] > 0 => 'Partially Ready',
            default => 'Devices at different stages',
        }, 'stage_counts' => $stageCounts, 'combined_estimates' => $combinedEstimates, 'approved_unpaid' => $approvedUnpaid] + $totals;
    }

    /**
     * @param  Collection<int, RepairTicket>  $jobs
     * @return list<array{label: string, url: string}>
     */
    public function documentLinks(RepairOrder $order, Collection $jobs, User $user): array
    {
        $links = [];
        if ($order->canViewIntakeReceipt($user)) {
            $links[] = ['label' => 'Intake receipt', 'url' => route('repair-orders.receipt', $order)];
        }
        if ($jobs->contains(static fn (RepairTicket $job): bool => $job->latestQuotation || $job->approvedQuotation)) {
            $links[] = ['label' => 'Consolidated quotation', 'url' => route('repair-orders.quotation', $order)];
        }
        if ($user->can('viewAny', Invoice::class)) {
            $order->loadMissing(['payments', 'releases']);
            foreach ($order->payments as $payment) {
                $links[] = ['label' => 'Payment receipt '.$payment->receiptNumber(), 'url' => route('repair-orders.payment-receipt', [$order, $payment])];
            }
            foreach ($order->releases as $release) {
                $links[] = ['label' => 'Release acknowledgment '.$release->acknowledgmentNumber(), 'url' => route('repair-orders.release-receipt', [$order, $release])];
            }
        }

        return $links;
    }
}
