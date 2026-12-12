<?php

namespace App\Listeners;

use App\Events\LowStockDetected;
use App\Mail\LowStockAlertMail;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class HandleLowStockDetected
{
    public function handle(LowStockDetected $event): void
    {
        $part = $event->part;
        $channel = (string) ShopSetting::getValue('notification_channel', 'Email');

        SystemNotification::query()->create([
            'type' => 'Low inventory alert',
            'channel' => $channel,
            'message' => "{$part->name} dropped to {$part->stock_quantity} in stock. Restock alert sent.",
            'is_read' => false,
        ]);

        $canEmail = $channel === 'Email';
        $alertEmail = (string) ShopSetting::getValue('mail_from_address', (string) config('mail.from.address', ''));

        if ($canEmail && $alertEmail !== '' && filter_var($alertEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($alertEmail)->send(new LowStockAlertMail(
                    part: $part,
                    shopName: (string) ShopSetting::getValue('shop_name', 'iRepair Gadget Service Center'),
                ));
            } catch (\Throwable $e) {
                Log::warning("Could not email low stock alert for {$part->name}: {$e->getMessage()}");
            }
        }
    }
}
