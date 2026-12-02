<?php

namespace App\Mail;

use App\Models\DatabaseBackup;
use App\Models\ShopSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;

class DatabaseBackupMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public DatabaseBackup $backup,
        public string $filePath,
        public string $triggerSource = 'Automated Schedule',
        public string $channel = 'email',
        public ?string $actorName = null,
    ) {}

    public function envelope(): Envelope
    {
        $settings = ShopSetting::allKeyed();
        $shopName = $settings['shop_name'] ?? 'iRepair Gadget Service Center';

        return new Envelope(
            subject: "{$shopName} — Automated Database Off-Site Backup ({$this->backup->name})",
        );
    }

    public function content(): Content
    {
        $settings = ShopSetting::allKeyed();

        return new Content(
            view: 'emails.database-backup',
            text: 'emails.database-backup-text',
            with: [
                'shopName' => $settings['shop_name'] ?? 'iRepair Gadget Service Center',
                'branchName' => $settings['branch_name'] ?? '',
                'contactNumber' => $settings['contact_number'] ?? '',
                'backup' => $this->backup,
                'triggerSource' => $this->triggerSource,
                'channel' => $this->channel,
                'actorName' => $this->actorName ?? 'Scheduled Automator',
                'databaseDriver' => strtoupper((string) config('database.default', 'sqlite')),
                'retentionDays' => (int) ($settings['backup_retention_days'] ?? 30),
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if (File::exists($this->filePath)) {
            return [
                Attachment::fromPath($this->filePath)
                    ->as($this->backup->filename)
                    ->withMime('application/octet-stream'),
            ];
        }

        return [];
    }
}
