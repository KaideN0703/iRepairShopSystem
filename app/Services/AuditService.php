<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\RepairTicket;
use App\Models\RepairTicketLog;
use App\Models\User;

class AuditService
{
    public function log(
        string $category,
        string $actionText,
        ?string $ticketNumber = null,
        ?string $actorName = null,
        ?User $user = null,
        ?string $ipAddress = null,
    ): AuditLog {
        $resolvedUser = $user ?? auth()->user();
        $resolvedActor = $actorName ?? $resolvedUser?->name ?? 'System';

        return AuditLog::query()->create([
            'category' => $category,
            'user_id' => $resolvedUser?->id,
            'actor_name' => $resolvedActor,
            'ticket_number' => $ticketNumber,
            'action_text' => $actionText,
            'ip_address' => $ipAddress ?? request()->ip(),
        ]);
    }

    public function logTicketEvent(RepairTicket $ticket, string $eventText, ?User $user = null, ?string $actorName = null, ?string $previousStatus = null): RepairTicketLog
    {
        $resolvedUser = $user ?? auth()->user();
        $resolvedActor = $actorName ?? $resolvedUser?->name ?? 'Front desk';

        $ticketLog = RepairTicketLog::query()->create([
            'repair_ticket_id' => $ticket->id,
            'user_id' => $resolvedUser?->id,
            'actor_name' => $resolvedActor,
            'event_text' => $eventText,
            'previous_status' => $previousStatus,
            'new_status' => $previousStatus === null ? null : $ticket->status,
        ]);

        $this->log(
            category: 'repair',
            actionText: "{$ticket->ticket_number}: {$eventText}",
            ticketNumber: $ticket->ticket_number,
            actorName: $resolvedActor,
            user: $resolvedUser,
        );

        return $ticketLog;
    }
}
