<?php

namespace App\Mail;

use App\Models\ShopSetting;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $resetUrl,
        public int $expireMinutes = 30,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Reset your RepairLink password',
        );
    }

    public function firstName(): string
    {
        $parts = preg_split('/\s+/', trim($this->user->name)) ?: [];

        return trim((string) ($parts[0] ?? ''));
    }

    public function content(): Content
    {
        $settings = ShopSetting::allKeyed();

        return new Content(
            view: 'emails.password-reset',
            text: 'emails.password-reset-text',
            with: [
                'firstName' => $this->firstName(),
                'requestedAtPht' => now('Asia/Manila')->format('M j, Y · g:i A').' (PHT)',
                'branchName' => $settings['branch_name'] ?? '',
                'contactNumber' => $settings['contact_number'] ?? '',
            ],
        );
    }
}
