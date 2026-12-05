<?php

namespace App\Listeners;

use App\Events\RepairStatusUpdated;
use App\Mail\RepairStatusUpdatedMail;
use App\Models\ShopSetting;
use App\Models\SystemNotification;
use App\Services\WarrantyService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class HandleRepairStatusUpdated
{
    public function __construct(
        public WarrantyService $warrantyService,
    ) {}

    public function handle(RepairStatusUpdated $event): void
    {
        $ticket = $event->ticket->loadMissing(['customer', 'device', 'partsUsed']);
        $channel = (string) ShopSetting::getValue('notification_channel', 'Email');

        $type = $ticket->isReadyForPickup()
            ? 'Ready-for-pickup alert'
            : 'Repair status update';

        $actor = $event->actorName ?: 'Staff';
        $message = $ticket->isReadyForPickup()
            ? "{$ticket->customer?->name} has a device ready for pickup ({$ticket->ticket_number})."
            : match ($ticket->status) {
                'Released' => "{$ticket->ticket_number} was released to {$ticket->customer?->name}.",
                'On Hold', 'Waiting for parts' => "{$ticket->ticket_number} is on hold.",
                default => "{$actor} moved {$ticket->ticket_number} to {$ticket->staffStatusLabel()}.",
            };

        if ((string) ShopSetting::getValue('notify_in_system', '1') === '1') {
            SystemNotification::query()->create([
                'type' => $type,
                'channel' => $channel,
                'message' => $message,
                'repair_ticket_id' => $ticket->id,
                'is_read' => false,
            ]);
        }

        if ($ticket->status === 'Released') {
            $this->warrantyService->createForReleasedTicket($ticket);
        }

        $canEmail = $channel === 'Email';

        if ($event->notifyCustomer && $canEmail && $ticket->customer?->email && filter_var($ticket->customer->email, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($ticket->customer->email)->send(new RepairStatusUpdatedMail($ticket));
            } catch (\Throwable $e) {
                Log::error("Failed to deliver repair status email for ticket {$ticket->ticket_number} to {$ticket->customer->email}: {$e->getMessage()}");

                SystemNotification::query()->create([
                    'type' => 'Email delivery failed',
                    'channel' => 'System',
                    'message' => "Could not deliver {$ticket->staffStatusLabel()} email to {$ticket->customer->email}: {$e->getMessage()}",
                    'repair_ticket_id' => $ticket->id,
                    'is_read' => false,
                ]);
            }
        }
    }
}
