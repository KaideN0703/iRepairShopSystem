<?php

namespace App\Listeners;

use App\Events\PaymentRecorded;
use App\Mail\PaymentReceiptMail;
use App\Models\SystemNotification;
use App\Services\AuditService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class HandlePaymentRecorded
{
    public function __construct(
        public AuditService $auditService,
    ) {}

    public function handle(PaymentRecorded $event): void
    {
        $invoice = $event->invoice->loadMissing(['customer', 'repairTicket']);

        $this->auditService->log(
            category: 'user',
            actionText: "{$event->actorName} recorded {$invoice->payment_method} payment of ₱".number_format((float) $invoice->total_due, 2)." for {$invoice->invoice_number}.",
            ticketNumber: $invoice->repairTicket?->ticket_number,
            actorName: $event->actorName,
        );

        if ($invoice->customer?->email && filter_var($invoice->customer->email, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($invoice->customer->email)->send(new PaymentReceiptMail($invoice));
            } catch (\Throwable $e) {
                Log::error("Failed to email payment receipt for invoice {$invoice->invoice_number} to {$invoice->customer->email}: {$e->getMessage()}");

                SystemNotification::query()->create([
                    'type' => 'Email delivery failed',
                    'channel' => 'System',
                    'message' => "Could not deliver payment receipt for {$invoice->invoice_number} to {$invoice->customer->email}: {$e->getMessage()}",
                    'repair_ticket_id' => $invoice->repair_ticket_id,
                    'is_read' => false,
                ]);
            }
        }
    }
}
