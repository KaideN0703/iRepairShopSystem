<?php

namespace App\Services;

use App\Mail\InquiryConvertedMail;
use App\Mail\InquiryOtpMail;
use App\Mail\InquiryReplyMail;
use App\Mail\InquirySubmittedMail;
use App\Mail\PasswordResetMail;
use App\Mail\PaymentReceiptMail;
use App\Mail\RepairOrderUpdateMail;
use App\Mail\RepairStatusUpdatedMail;
use App\Mail\TestEmailMail;
use App\Models\Inquiry;
use App\Models\InquiryMessage;
use App\Models\Invoice;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EmailService
{
    public function __construct(
        public AuditService $auditService,
    ) {}

    /**
     * Dynamically configure Laravel's mail manager from stored shop settings.
     */
    public function configureMailer(): void
    {
        $settings = ShopSetting::allKeyed();

        $mailer = (string) ($settings['mail_mailer'] ?? config('mail.default', 'log'));
        $fromAddress = (string) ($settings['mail_from_address'] ?? config('mail.from.address', 'noreply@irepair.com'));
        $fromName = (string) ($settings['mail_from_name'] ?? config('mail.from.name', 'iRepair Gadget Service Center'));

        Config::set('mail.default', $mailer);
        Config::set('mail.from.address', $fromAddress);
        Config::set('mail.from.name', $fromName);

        if ($mailer === 'smtp') {
            $encryption = (string) ($settings['mail_encryption'] ?? 'tls');
            $scheme = match ($encryption) {
                'ssl' => 'smtps',
                'none' => null,
                default => null,
            };

            Config::set('mail.mailers.smtp.host', (string) ($settings['mail_host'] ?? '127.0.0.1'));
            Config::set('mail.mailers.smtp.port', (int) ($settings['mail_port'] ?? 2525));
            Config::set('mail.mailers.smtp.scheme', $scheme);
            Config::set('mail.mailers.smtp.username', ! empty($settings['mail_username']) ? (string) $settings['mail_username'] : null);
            Config::set('mail.mailers.smtp.password', ! empty($settings['mail_password']) ? $this->readMailPassword((string) $settings['mail_password']) : null);
        }

        if (! app()->runningUnitTests() && method_exists(Mail::getFacadeRoot(), 'purge')) {
            Mail::purge();
        }
    }

    /**
     * Saved passwords are encrypted; the .env default and values from older backups are plain text.
     */
    private function readMailPassword(string $storedPassword): string
    {
        try {
            return Crypt::decryptString($storedPassword);
        } catch (DecryptException) {
            return $storedPassword;
        }
    }

    /**
     * Send a test email to verify mail delivery.
     *
     * @return array{success: bool, message: string}
     */
    public function sendTestEmail(string $recipient, User $actor): array
    {
        $this->configureMailer();

        $settings = ShopSetting::allKeyed();
        $shopName = (string) ($settings['shop_name'] ?? 'iRepair Gadget Service Center');
        $mailer = (string) ($settings['mail_mailer'] ?? config('mail.default', 'log'));
        $host = $mailer === 'smtp' ? (string) ($settings['mail_host'] ?? '127.0.0.1') : null;

        try {
            Mail::to($recipient)->send(new TestEmailMail(
                actorName: $actor->name,
                shopName: $shopName,
                mailDriver: $mailer,
                host: $host,
            ));

            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} sent a test email to {$recipient} via {$mailer}.",
                user: $actor,
            );

            SystemNotification::query()->create([
                'type' => 'Email test sent',
                'channel' => 'Email',
                'message' => "Test email was successfully sent to {$recipient} using the {$mailer} driver.",
                'is_read' => true,
            ]);

            $driverDetail = $mailer === 'log'
                ? 'Check storage/logs/laravel.log to view the recorded message.'
                : 'Please check the recipient inbox.';

            return [
                'success' => true,
                'message' => "Test email successfully sent to {$recipient} via {$mailer}! {$driverDetail}",
            ];
        } catch (Throwable $e) {
            Log::error("Failed to send test email to {$recipient}: {$e->getMessage()}", [
                'exception' => $e,
            ]);

            return [
                'success' => false,
                'message' => "Failed to deliver test email: {$e->getMessage()}",
            ];
        }
    }

    /**
     * Resend or send repair status update to customer.
     *
     * @return array{success: bool, message: string}
     */
    public function resendRepairStatus(RepairTicket $ticket, string $recipient, User $actor): array
    {
        $this->configureMailer();

        $ticket->loadMissing(['customer', 'device']);

        try {
            Mail::to($recipient)->send(new RepairStatusUpdatedMail($ticket));

            $this->auditService->logTicketEvent(
                $ticket,
                "Emailed repair status update ({$ticket->staffStatusLabel()}) to {$recipient}.",
                $actor
            );

            return [
                'success' => true,
                'message' => "Repair status update ({$ticket->staffStatusLabel()}) emailed to {$recipient}.",
            ];
        } catch (Throwable $e) {
            Log::error("Failed to send repair status email for ticket {$ticket->ticket_number} to {$recipient}: {$e->getMessage()}");

            SystemNotification::query()->create([
                'type' => 'Email delivery failed',
                'channel' => 'System',
                'message' => "Failed to deliver status email for {$ticket->ticket_number} to {$recipient}: {$e->getMessage()}",
                'repair_ticket_id' => $ticket->id,
                'is_read' => false,
            ]);

            return [
                'success' => false,
                'message' => "Could not send repair update email: {$e->getMessage()}",
            ];
        }
    }

    /**
     * Resend or send payment receipt to customer.
     *
     * @return array{success: bool, message: string}
     */
    public function resendPaymentReceipt(Invoice $invoice, string $recipient, User $actor): array
    {
        $this->configureMailer();

        $invoice->loadMissing(['customer', 'repairTicket.device', 'items']);

        try {
            Mail::to($recipient)->send(new PaymentReceiptMail($invoice));

            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} emailed receipt for {$invoice->invoice_number} to {$recipient}.",
                ticketNumber: $invoice->repairTicket?->ticket_number,
                user: $actor,
            );

            return [
                'success' => true,
                'message' => "Payment receipt for {$invoice->invoice_number} emailed to {$recipient}.",
            ];
        } catch (Throwable $e) {
            Log::error("Failed to email payment receipt for invoice {$invoice->invoice_number} to {$recipient}: {$e->getMessage()}");

            SystemNotification::query()->create([
                'type' => 'Email delivery failed',
                'channel' => 'System',
                'message' => "Failed to deliver payment receipt for {$invoice->invoice_number} to {$recipient}: {$e->getMessage()}",
                'repair_ticket_id' => $invoice->repair_ticket_id,
                'is_read' => false,
            ]);

            return [
                'success' => false,
                'message' => "Could not send payment receipt email: {$e->getMessage()}",
            ];
        }
    }

    /**
     * @param  list<string>  $devices
     * @param  array<string, string>  $details
     */
    public function sendRepairOrderUpdate(RepairOrder $order, string $heading, string $message, array $devices, array $details = []): void
    {
        $recipient = $order->customer?->email;
        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL) || ShopSetting::getValue('notification_channel', 'Email') !== 'Email') {
            return;
        }

        try {
            $this->configureMailer();
            Mail::to($recipient)->send(new RepairOrderUpdateMail($order, $heading, $message, $devices, $details));
        } catch (Throwable $exception) {
            Log::error("Could not send the repair order update for {$order->reference_number}: {$exception->getMessage()}");
        }
    }

    public function sendInquirySubmitted(Inquiry $inquiry, string $conversationUrl): void
    {
        $this->configureMailer();

        try {
            Mail::to($inquiry->customer_email)->send(new InquirySubmittedMail($inquiry, $conversationUrl));
        } catch (Throwable $e) {
            Log::error("Failed to send inquiry confirmation email for {$inquiry->reference_number}: {$e->getMessage()}");
        }
    }

    public function sendInquiryReply(Inquiry $inquiry, InquiryMessage $replyMessage, string $conversationUrl): void
    {
        $this->configureMailer();

        try {
            Mail::to($inquiry->customer_email)->send(new InquiryReplyMail($inquiry, $replyMessage, $conversationUrl));
        } catch (Throwable $e) {
            Log::error("Failed to send inquiry reply email for {$inquiry->reference_number}: {$e->getMessage()}");
        }
    }

    public function sendInquiryOtp(Inquiry $inquiry, string $otpCode): void
    {
        $this->configureMailer();

        try {
            Mail::to($inquiry->customer_email)->send(new InquiryOtpMail($inquiry, $otpCode));
        } catch (Throwable $e) {
            Log::error("Failed to send inquiry OTP email for {$inquiry->reference_number}: {$e->getMessage()}");
        }
    }

    public function sendInquiryConverted(Inquiry $inquiry, RepairTicket $ticket, string $conversationUrl): void
    {
        $this->configureMailer();

        try {
            Mail::to($inquiry->customer_email)->send(new InquiryConvertedMail($inquiry, $ticket, $conversationUrl));
        } catch (Throwable $e) {
            Log::error("Failed to send inquiry conversion email for {$inquiry->reference_number}: {$e->getMessage()}");
        }
    }

    /**
     * Send a password reset link email to an active staff member without logging sensitive tokens.
     */
    public function sendPasswordResetLink(User $user, string $token): bool
    {
        $this->configureMailer();

        $resetUrl = route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ]);

        $expireMinutes = (int) config('auth.passwords.users.expire', 30);

        try {
            Mail::to($user->email)->send(new PasswordResetMail(
                user: $user,
                resetUrl: $resetUrl,
                expireMinutes: $expireMinutes,
            ));

            return true;
        } catch (Throwable $e) {
            Log::error("Failed to send password reset email for user #{$user->id}: {$e->getMessage()}");

            return false;
        }
    }
}
