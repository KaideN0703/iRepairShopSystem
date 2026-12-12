<?php

namespace App\Listeners;

use App\Events\PaymentRecorded;
use App\Mail\PaymentReceiptMail;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use App\Services\AuditService;
use App\Services\EmailService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class HandlePaymentRecorded
{
    public function __construct(
        public AuditService $auditService,
        public EmailService $emailService,
    ) {}

    public function handle(PaymentRecorded $event): void
    {
        if ($event->payment !== null) {
            $payment = $event->payment->loadMissing(['order.customer', 'invoices.repairTicket']);
            $amount = (float) $payment->amount_received - (float) $payment->change_given;

            foreach ($payment->invoices as $inv) {
                $this->auditService->log(
                    category: 'user',
                    actionText: "{$event->actorName} recorded {$payment->payment_method} payment of ₱".number_format((float) $inv->total_due, 2)." for {$inv->invoice_number} ({$payment->receiptNumber()}).",
                    ticketNumber: $inv->repairTicket?->ticket_number,
                    actorName: $event->actorName,
                );
            }

            $this->emailService->sendRepairOrderUpdate(
                $payment->order,
                'Payment received',
                "Receipt {$payment->receiptNumber()} confirms payment of ₱".number_format($amount, 2).'.',
                $payment->invoices->map(fn ($invoice): string => $invoice->paid_device_label.' · ₱'.number_format((float) $invoice->total_due, 2))->all(),
                array_filter([
                    'Customer' => $payment->order->intake_receipt['customer'] ?? $payment->order->customer->name,
                    'Date' => $payment->created_at->format('M j, Y g:i a'),
                    'Payment method' => $payment->payment_method,
                    'Transaction reference' => $payment->payment_reference,
                    'Amount received' => '₱'.number_format((float) $payment->amount_received, 2),
                    'Change' => '₱'.number_format((float) $payment->change_given, 2),
                ]),
            );

            return;
        }

        $invoice = $event->invoice->loadMissing(['customer', 'repairTicket']);

        $this->auditService->log(
            category: 'user',
            actionText: "{$event->actorName} recorded {$invoice->payment_method} payment of ₱".number_format((float) $invoice->total_due, 2)." for {$invoice->invoice_number}.",
            ticketNumber: $invoice->repairTicket?->ticket_number,
            actorName: $event->actorName,
        );

        $channel = (string) ShopSetting::getValue('notification_channel', 'Email');
        if ($channel === 'Email' && $invoice->customer?->email && filter_var($invoice->customer->email, FILTER_VALIDATE_EMAIL)) {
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
