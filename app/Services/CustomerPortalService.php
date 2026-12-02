<?php

namespace App\Services;

use App\Events\CustomerMessageSent;
use App\Models\CustomerMessage;
use App\Models\RepairTicket;
use Illuminate\Http\UploadedFile;

class CustomerPortalService
{
    public function lookupTicket(string $reference, ?string $mobileLast4 = null): ?RepairTicket
    {
        $cleaned = preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', $reference) ?? $reference;
        $normalizedRef = strtoupper(trim($cleaned));

        if ($normalizedRef === '') {
            return null;
        }

        return RepairTicket::query()
            ->with(['customer', 'device', 'ticketDevices.device', 'technician', 'photos', 'messages', 'invoice', 'partsUsed', 'latestQuotation', 'approvedQuotation', 'review.images'])
            ->whereRaw('UPPER(ticket_number) = ?', [$normalizedRef])
            ->first();
    }

    public function sendCustomerMessage(
        RepairTicket $ticket,
        ?string $body,
        ?UploadedFile $attachment = null,
        ?int $rating = null,
    ): CustomerMessage {
        $attachmentUrl = null;
        if ($attachment instanceof UploadedFile) {
            $stored = $attachment->store('portal-attachments', 'public');
            $attachmentUrl = '/storage/'.$stored;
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
