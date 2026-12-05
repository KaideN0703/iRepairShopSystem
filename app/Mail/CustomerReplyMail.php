<?php

namespace App\Mail;

use App\Models\CustomerMessage;
use App\Models\RepairTicket;
use App\Models\ShopSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerReplyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public RepairTicket $ticket,
        public CustomerMessage $replyMessage,
    ) {}

    public function envelope(): Envelope
    {
        $this->ticket->loadMissing(['repairOrder']);
        $shopName = (string) ShopSetting::getValue('shop_name', 'iRepair Gadget Service Center');

        return new Envelope(subject: "Message regarding repair {$this->ticket->trackingReference()} — {$shopName}");
    }

    public function content(): Content
    {
        $this->ticket->loadMissing(['customer', 'device', 'repairOrder']);
        $settings = ShopSetting::allKeyed();

        return new Content(
            view: 'emails.customer-reply',
            text: 'emails.customer-reply-text',
            with: [
                'shopName' => $settings['shop_name'] ?? 'iRepair Gadget Service Center',
                'branchName' => $settings['branch_name'] ?? '',
                'contactNumber' => $settings['contact_number'] ?? '',
            ],
        );
    }
}
