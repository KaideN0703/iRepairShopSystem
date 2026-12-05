<?php

namespace App\Services;

use App\Events\CustomerMessageSent;
use App\Models\CustomerMessage;
use App\Models\RepairTicket;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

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
                $query->whereHas('repairOrder', fn ($order) => $order->where('reference_number', $ref))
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
        return 'repair_access_'.hash('sha256', $ticket->trackingReference().':'.$ticket->customer_id.':'.$ticket->customer?->mobile);
    }

    public function verifiedTicket(Request $request, string $reference, ?int $jobId = null): ?RepairTicket
    {
        $ticket = $this->findReference($reference);
        if ($ticket === null) {
            return null;
        }

        if ($jobId !== null && $jobId !== $ticket->id) {
            $order = $ticket->repairOrder;
            $ticket = $order?->jobs()->where('customer_id', $order->customer_id)->find($jobId);
            $ticket?->setRelation('repairOrder', $order);
        }

        return $ticket;
    }

    /** @return list<array{label: string, date: Carbon}> */
    public function timeline(RepairTicket $ticket): array
    {
        $events = [['label' => 'Device Received', 'date' => $ticket->created_at]];
        $previous = RepairTicket::STATUS_RECEIVED;
        $qualityIndex = null;
        foreach ($ticket->logs->sortBy('id') as $log) {
            if ($log->new_status === null || $log->created_at === null) {
                continue;
            }
            $status = RepairTicket::canonicalStatus($log->new_status);
            if ($status === $previous) {
                continue;
            }
            if ($status === RepairTicket::STATUS_READY_FOR_PICKUP && $ticket->quality_checked_at?->equalTo($log->created_at)) {
                $qualityIndex = count($events);
            }
            $events[] = ['label' => RepairTicket::customerLabelForStatus($status), 'date' => $log->created_at];
            $previous = $status;
        }

        if ($ticket->quality_checked_at !== null) {
            array_splice($events, $qualityIndex ?? count($events), 0, [['label' => 'Quality check passed', 'date' => $ticket->quality_checked_at]]);
        }
        if ($ticket->released_at && $ticket->isReturnOutcome()) {
            $events[] = ['label' => 'Device returned', 'date' => $ticket->released_at];
        }

        return collect($events)->whereNotNull('date')->sortBy('date')->values()->all();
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
