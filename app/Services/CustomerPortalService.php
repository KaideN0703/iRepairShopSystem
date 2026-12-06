<?php

namespace App\Services;

use App\Events\CustomerMessageSent;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\RepairTicket;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CustomerPortalService
{
    public function normalizeReference(string $reference): string
    {
        $cleaned = preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', $reference) ?? $reference;

        return strtoupper(trim($cleaned));
    }

    public function findReference(string $reference): ?RepairTicket
    {
        $ref = $this->normalizeReference($reference);
        if ($ref === '' || strlen($ref) > 50 || str_starts_with($ref, 'JOB-')) {
            return null;
        }

        return RepairTicket::query()
            ->with(['repairOrder', 'customer'])
            ->where(function ($query) use ($ref): void {
                $query->whereHas('repairOrder', fn ($order) => $order->where('reference_number', $ref)
                    ->whereColumn('repair_orders.customer_id', 'repair_tickets.customer_id'))
                    ->orWhere(fn ($legacy) => $legacy->whereNull('repair_order_id')->where('ticket_number', $ref));
            })
            ->orderBy('id')
            ->first();
    }

    public function grantAccess(Request $request, RepairTicket $ticket): void
    {
        $request->session()->put($this->accessKey($ticket), now()->addHours(2)->timestamp);
    }

    public function hasAccess(Request $request, RepairTicket $ticket): bool
    {
        return (int) $request->session()->get($this->accessKey($ticket), 0) > now()->timestamp;
    }

    private function accessKey(RepairTicket $ticket): string
    {
        return 'verified_repair_access_'.hash('sha256', $ticket->trackingReference().':'.$ticket->customer_id.':'.$ticket->customer?->mobile);
    }

    public function requiresPhoneVerification(RepairTicket $ticket): bool
    {
        $order = $ticket->repairOrder;

        return $order === null
            || $order->reference_number === $ticket->ticket_number
            || preg_match('/\AREP-[0-9]{4}-[0-9A-HJKMNP-TV-Z]{12}\z/', $order->reference_number) !== 1;
    }

    public function canOpenReference(Request $request, RepairTicket $ticket): bool
    {
        return ! $this->requiresPhoneVerification($ticket)
            || $request->user()?->can('view', $ticket)
            || $this->hasAccess($request, $ticket);
    }

    public function verifyLegacyAccess(Request $request, RepairTicket $ticket, string $phone): bool
    {
        $mobile = Customer::normalizeMobile((string) $ticket->customer?->mobile);
        if ($mobile === '' || ! hash_equals($mobile, Customer::normalizeMobile($phone))) {
            return false;
        }

        $this->grantAccess($request, $ticket);

        return true;
    }

    public function verifiedTicket(Request $request, string $reference, ?int $jobId = null): ?RepairTicket
    {
        $ticket = $this->findReference($reference);
        if ($ticket === null || ! $this->canOpenReference($request, $ticket)) {
            return null;
        }

        if ($jobId !== null && $jobId !== $ticket->id) {
            $order = $ticket->repairOrder;
            $ticket = $order?->jobs()->where('customer_id', $order->customer_id)->find($jobId);
            $ticket?->setRelation('repairOrder', $order);
        }

        return $ticket;
    }

    /** @return array{current: array{label: string, description: string}, steps: list<array{label: string, description: string, state: string, date: ?Carbon}>} */
    public function tracking(RepairTicket $ticket): array
    {
        $stages = [
            RepairTicket::STATUS_RECEIVED => ['Received', 'The shop has your device and will inspect it.'],
            RepairTicket::STATUS_DIAGNOSING => ['Diagnosing', 'A technician is finding the problem and preparing an estimate.'],
            RepairTicket::STATUS_AWAITING_PARTS => ['Waiting for Parts', 'Work will resume when the replacement parts arrive.'],
            RepairTicket::STATUS_IN_PROGRESS => ['Under Repair', 'A technician is working on your device.'],
            RepairTicket::STATUS_QUALITY_CHECK => ['Testing', 'The shop is checking that your device works as expected.'],
            RepairTicket::STATUS_READY_FOR_PICKUP => ['Ready for Pickup', 'Testing is complete. You can collect your device at the shop.'],
            RepairTicket::TRACKING_PAYMENT_SETTLED => ['Completed', 'Your payment is settled. The shop will record the handover when you collect your device.'],
            RepairTicket::STATUS_RELEASED => ['Released', 'The shop has handed over your device.'],
        ];

        $current = $ticket->trackingStatus();
        $paid = $ticket->invoice?->isPaid() ?? false;
        $dates = $ticket->trackingDates();
        $dates[RepairTicket::STATUS_QUALITY_CHECK] ??= $ticket->quality_checked_at;

        if ($current !== RepairTicket::STATUS_AWAITING_PARTS && ! isset($dates[RepairTicket::STATUS_AWAITING_PARTS])) {
            unset($stages[RepairTicket::STATUS_AWAITING_PARTS]);
        } elseif (isset($dates[RepairTicket::STATUS_AWAITING_PARTS], $dates[RepairTicket::STATUS_IN_PROGRESS])
            && $dates[RepairTicket::STATUS_IN_PROGRESS]->lt($dates[RepairTicket::STATUS_AWAITING_PARTS])) {
            $waiting = $stages[RepairTicket::STATUS_AWAITING_PARTS];
            unset($stages[RepairTicket::STATUS_AWAITING_PARTS]);
            $stages = array_slice($stages, 0, 3, true)
                + [RepairTicket::STATUS_AWAITING_PARTS => $waiting]
                + array_slice($stages, 3, null, true);
        }

        if (! isset($stages[$current])) {
            $extra = [$current => [$ticket->customerStageLabel(), $ticket->customerStageHint()]];
            if ($ticket->isReturnOutcome()) {
                $stages = array_intersect_key($stages, array_filter($dates)) + $extra;
                $dates[$current] = $ticket->released_at ?? ($dates[$current] ?? null);
            } else {
                $next = $current === RepairTicket::STATUS_ON_HOLD ? RepairTicket::STATUS_QUALITY_CHECK : RepairTicket::STATUS_IN_PROGRESS;
                $offset = array_search($next, array_keys($stages), true);
                if ($current !== RepairTicket::STATUS_ON_HOLD && isset($stages[RepairTicket::STATUS_AWAITING_PARTS])) {
                    $offset--;
                }
                $stages = array_slice($stages, 0, $offset, true) + $extra + array_slice($stages, $offset, null, true);
            }
        }

        $steps = ['complete' => [], 'current' => [], 'upcoming' => []];
        $upcoming = false;
        foreach ($stages as $key => [$label, $description]) {
            $state = match (true) {
                $key === $current => 'current',
                $key === RepairTicket::TRACKING_PAYMENT_SETTLED && ! $paid => 'upcoming',
                ! $upcoming || isset($dates[$key]) => 'complete',
                default => 'upcoming',
            };
            if ($key !== $current && ! $paid && $current === RepairTicket::STATUS_RELEASED && $key === RepairTicket::TRACKING_PAYMENT_SETTLED) {
                continue;
            }
            $steps[$state][] = ['label' => $label, 'description' => $description, 'state' => $state, 'date' => $state === 'upcoming' ? null : ($dates[$key] ?? null)];
            $upcoming = $upcoming || $key === $current;
        }

        return ['current' => ['label' => $stages[$current][0], 'description' => $stages[$current][1]], 'steps' => array_merge(...array_values($steps))];
    }

    /**
     * @param  Collection<int, RepairTicket>  $jobs
     * @return array{approved: ?int, paid: int, balance: ?int, due: int, status: string, note: string}
     */
    public function paymentSummary(Collection $jobs): array
    {
        $approved = null;
        $paid = $due = 0;
        $awaitingEstimate = false;

        foreach ($jobs as $job) {
            $invoice = $job->invoice;
            $isPaid = $invoice?->isPaid() ?? false;
            if (! $isPaid && ($job->isReturnOutcome() || (! $job->hasApprovedQuotation() && $job->approvedQuotation === null))) {
                $awaitingEstimate = $awaitingEstimate || ! $job->isClosed();

                continue;
            }

            $amount = (int) round((float) ($invoice?->total_due ?? $job->approvedQuotation?->estimated_total ?? $job->approved_amount ?? 0) * 100);
            $approved = ($approved ?? 0) + $amount;
            if ($isPaid) {
                $paid += $amount;
            } elseif ($job->isEligibleForPayment()) {
                $due += $amount;
            }
            $awaitingEstimate = $awaitingEstimate || $job->hasPendingRevision();
        }

        $balance = $approved === null ? null : max(0, $approved - $paid);
        [$status, $note] = match (true) {
            $due > 0 => ['Due at pickup', 'Pay ₱'.number_format($due / 100, 2).' at pickup for the devices that are ready.'],
            $balance > 0 && $awaitingEstimate => ['Not due yet', 'Some repair work is awaiting an estimate or approval. Pay for each device when it is ready for pickup.'],
            $balance > 0 => ['Not due yet', 'Pay for each device when it is ready for pickup.'],
            $awaitingEstimate => ['Awaiting estimate or approval', 'No payment is due right now.'],
            $approved !== null && $jobs->contains(fn (RepairTicket $job): bool => $job->invoice?->isPaid() ?? false) => ['Paid', 'Your recorded payments are settled.'],
            default => ['No payment due', 'There is no outstanding payment.'],
        };

        return compact('approved', 'paid', 'balance', 'due', 'status', 'note');
    }

    public function sendCustomerMessage(
        RepairTicket $ticket,
        ?string $body,
        ?UploadedFile $attachment = null,
        ?int $rating = null,
    ): CustomerMessage {
        $attachmentUrl = null;
        if ($attachment instanceof UploadedFile) {
            $stored = $attachment->store('portal-attachments', 'local');
            $attachmentUrl = $stored ?: null;
        }

        $ticket->loadMissing('customer');
        $text = trim((string) $body);
        if ($text === '' && $attachmentUrl !== null) {
            $text = 'Photo attached.';
        } elseif ($text === '' && $rating !== null) {
            $text = "Rated {$rating}/5 stars.";
        }

        $message = CustomerMessage::query()->create([
            'repair_ticket_id' => $ticket->id,
            'sender_type' => 'customer',
            'sender_name' => $ticket->customer?->name ?? 'Customer',
            'body' => $text,
            'attachment_path' => $attachmentUrl,
            'rating' => $rating,
            'is_read' => false,
        ]);

        event(new CustomerMessageSent($ticket, $message));

        return $message;
    }
}
