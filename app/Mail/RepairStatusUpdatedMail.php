<?php

namespace App\Mail;

use App\Models\RepairTicket;
use App\Models\ShopSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RepairStatusUpdatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public RepairTicket $ticket,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->ticket->isReadyForPickup()
            ? "Ready for pickup: Repair {$this->ticket->trackingReference()}"
            : "Repair status update for {$this->ticket->trackingReference()}: {$this->ticket->portalStatusLabel()}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $this->ticket->loadMissing(['customer', 'device']);
        $settings = ShopSetting::allKeyed();

        return new Content(
            view: 'emails.repair-status',
            text: 'emails.repair-status-text',
            with: [
                'shopName' => $settings['shop_name'] ?? 'iRepair Gadget Service Center',
                'branchName' => $settings['branch_name'] ?? '',
                'contactNumber' => $settings['contact_number'] ?? '',
            ],
        );
    }
}
