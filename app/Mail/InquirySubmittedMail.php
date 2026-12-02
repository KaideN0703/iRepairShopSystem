<?php

namespace App\Mail;

use App\Models\Inquiry;
use App\Models\ShopSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InquirySubmittedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Inquiry $inquiry,
        public string $conversationUrl,
    ) {}

    public function envelope(): Envelope
    {
        $shopName = (string) ShopSetting::getValue('shop_name', 'iRepair Gadget Service Center');

        return new Envelope(subject: "Inquiry Received ({$this->inquiry->reference_number}) — {$shopName}");
    }

    public function content(): Content
    {
        $settings = ShopSetting::allKeyed();

        return new Content(
            view: 'emails.inquiry-submitted',
            text: 'emails.inquiry-submitted-text',
            with: [
                'shopName' => $settings['shop_name'] ?? 'iRepair Gadget Service Center',
                'branchName' => $settings['branch_name'] ?? '',
                'contactNumber' => $settings['contact_number'] ?? '',
            ],
        );
    }
}
