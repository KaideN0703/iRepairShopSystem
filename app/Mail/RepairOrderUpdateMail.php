<?php

namespace App\Mail;

use App\Models\RepairOrder;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RepairOrderUpdateMail extends Mailable
{
    /**
     * @param  list<string>  $devices
     * @param  array<string, string>  $details
     */
    public function __construct(
        public RepairOrder $order,
        public string $heading,
        public string $bodyText,
        public array $devices,
        public array $details = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->heading} · {$this->order->reference_number}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.repair-order-update',
            text: 'emails.repair-order-update-text',
        );
    }
}
