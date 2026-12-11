<?php

namespace App\Mail;

use App\Models\ShopSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TestEmailMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $actorName,
        public string $shopName,
        public string $mailDriver,
        public ?string $host = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Test email: email settings are working',
        );
    }

    public function firstName(): string
    {
        $parts = preg_split('/\s+/', trim($this->actorName)) ?: [];

        return trim((string) ($parts[0] ?? ''));
    }

    public function sentViaLabel(): string
    {
        $driver = strtolower(trim($this->mailDriver));

        if ($driver !== 'smtp') {
            return match ($driver) {
                'log' => 'Local Log',
                'sendmail' => 'Sendmail',
                default => strtoupper($driver ?: 'SMTP'),
            };
        }

        $host = strtolower(trim((string) $this->host));

        $provider = match (true) {
            str_contains($host, 'gmail') || str_contains($host, 'google') => 'Gmail',
            str_contains($host, 'mailtrap') => 'Mailtrap',
            str_contains($host, 'outlook') || str_contains($host, 'office365') || str_contains($host, 'live.com') => 'Outlook',
            str_contains($host, 'yahoo') => 'Yahoo',
            str_contains($host, 'sendgrid') => 'SendGrid',
            str_contains($host, 'mailgun') => 'Mailgun',
            str_contains($host, 'postmark') => 'Postmark',
            str_contains($host, 'resend') => 'Resend',
            str_contains($host, 'amazonaws') => 'Amazon SES',
            default => 'Custom',
        };

        return "{$provider} (SMTP)";
    }

    public function content(): Content
    {
        $settings = ShopSetting::allKeyed();

        return new Content(
            view: 'emails.test-email',
            text: 'emails.test-email-text',
            with: [
                'firstName' => $this->firstName(),
                'sentVia' => $this->sentViaLabel(),
                'sentAtPht' => now('Asia/Manila')->format('M j, Y · g:i A').' (PHT)',
                'branchName' => $settings['branch_name'] ?? '',
                'contactNumber' => $settings['contact_number'] ?? '',
            ],
        );
    }
}
