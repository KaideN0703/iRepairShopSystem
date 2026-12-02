<?php

use App\Models\ShopSetting;
use App\Services\EmailService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('mail:test {email?}', function () {
    app(EmailService::class)->configureMailer();

    $email = $this->argument('email') ?: (config('mail.from.address') ?: 'irepairshop2026@gmail.com');
    $driver = config('mail.default');
    $host = config('mail.mailers.smtp.host');
    $port = config('mail.mailers.smtp.port');

    $this->info("Testing mail delivery to {$email} via {$driver} ({$host}:{$port})...");

    try {
        Mail::raw(
            "Hello!\n\nThis is a live test email from iRepair Service Center confirming that your Gmail SMTP connection is operational and ready for online hosting.\n\nSent at: ".now()->toDayDateTimeString(),
            function ($message) use ($email) {
                $message->to($email)->subject('iRepair System — Gmail SMTP Test Successful');
            }
        );

        $this->info("SUCCESS: Test email was accepted by {$host} and sent to {$email}!");
    } catch (Throwable $e) {
        $this->error('ERROR: Failed to send email: '.$e->getMessage());
    }
})->purpose('Send a live test email using current mail settings');

$backupTime = '02:00';
if (! app()->runningUnitTests()) {
    try {
        if (Schema::hasTable('shop_settings')) {
            $backupTime = (string) (ShopSetting::getValue('backup_auto_time', '02:00') ?: '02:00');
        }
    } catch (Throwable) {
        $backupTime = '02:00';
    }
}

Schedule::command('backup:offsite')
    ->dailyAt($backupTime)
    ->when(function (): bool {
        try {
            return (bool) ShopSetting::getValue('backup_auto_enabled', '1');
        } catch (Throwable) {
            return true;
        }
    });
