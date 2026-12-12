<?php

namespace App\Mail;

use App\Models\Part;
use App\Models\ShopSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LowStockAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Part $part,
        public string $shopName = 'iRepair Gadget Service Center',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Inventory Notice: {$this->part->name} ({$this->part->stock_quantity} remaining)"
        );
    }

    public function content(): Content
    {
        $this->part->loadMissing(['supplier']);
        $settings = ShopSetting::allKeyed();

        return new Content(
            view: 'emails.low-stock-alert',
            text: 'emails.low-stock-alert-text',
            with: [
                'branchName' => $settings['branch_name'] ?? '',
                'contactNumber' => $settings['contact_number'] ?? '',
            ],
        );
    }
}
