<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Models\ShopSetting;
use App\Models\Warranty;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentReceiptMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Invoice $invoice,
    ) {}

    public function envelope(): Envelope
    {
        $shopName = (string) ShopSetting::getValue('shop_name', 'iRepair Gadget Service Center');

        return new Envelope(subject: "Payment Receipt {$this->invoice->invoice_number} — {$shopName}");
    }

    public function content(): Content
    {
        $this->invoice->loadMissing(['customer', 'repairTicket.device', 'items']);
        $settings = ShopSetting::allKeyed();

        return new Content(
            view: 'emails.payment-receipt',
            text: 'emails.payment-receipt-text',
            with: [
                'tender' => $this->invoice->tender(),
                'shopName' => $settings['shop_name'] ?? 'iRepair Gadget Service Center',
                'branchName' => $settings['branch_name'] ?? '',
                'contactNumber' => $settings['contact_number'] ?? '',
                'warrantyDays' => $this->invoice->repairTicket?->warranty?->durationDays()
                    ?? (int) ($settings['warranty_days'] ?? Warranty::DEFAULT_DURATION_DAYS),
            ],
        );
    }
}
