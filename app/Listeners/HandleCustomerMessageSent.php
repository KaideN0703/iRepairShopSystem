<?php

namespace App\Listeners;

use App\Events\CustomerMessageSent;
use App\Mail\CustomerReplyMail;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class HandleCustomerMessageSent
{
    public function handle(CustomerMessageSent $event): void
    {
        $ticket = $event->ticket->loadMissing(['customer', 'device']);
        $message = $event->message;
        $channel = (string) ShopSetting::getValue('notification_channel', 'Email');

        if ($message->sender_type === 'customer') {
            SystemNotification::query()->create([
                'type' => 'Customer message',
                'channel' => 'Portal',
                'message' => "New message from {$ticket->customer?->name} on {$ticket->ticket_number}: {$message->body}",
                'repair_ticket_id' => $ticket->id,
                'is_read' => false,
            ]);

            return;
        }

        SystemNotification::query()->create([
            'type' => 'Customer message',
            'channel' => $channel,
            'message' => "Reply sent to {$ticket->customer?->name} on {$ticket->ticket_number}.",
            'repair_ticket_id' => $ticket->id,
            'is_read' => true,
        ]);

        $canEmail = $channel === 'Email';

        if ($canEmail && $ticket->customer?->email && filter_var($ticket->customer->email, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($ticket->customer->email)->send(new CustomerReplyMail($ticket, $message));
            } catch (\Throwable $e) {
                Log::error("Failed to deliver reply email for ticket {$ticket->ticket_number} to {$ticket->customer->email}: {$e->getMessage()}");

                SystemNotification::query()->create([
                    'type' => 'Email delivery failed',
                    'channel' => 'System',
                    'message' => "Could not deliver reply email to {$ticket->customer->email}: {$e->getMessage()}",
                    'repair_ticket_id' => $ticket->id,
                    'is_read' => false,
                ]);
            }
        }
    }
}
