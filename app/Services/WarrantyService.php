<?php

namespace App\Services;

use App\Models\RepairTicket;
use App\Models\ShopSetting;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use Illuminate\Validation\ValidationException;

class WarrantyService
{
    public function __construct(
        public AuditService $auditService,
    ) {}

    public function createForReleasedTicket(RepairTicket $ticket): Warranty
    {
        $ticket->loadMissing(['partsUsed']);
        $days = max(1, (int) ShopSetting::getValue('warranty_days', 90));

        $partsCovered = $ticket->partsUsed->pluck('part_name')->implode(', ');
        if ($partsCovered === '') {
            $partsCovered = 'Repair labor and service';
        }

        return Warranty::query()->updateOrCreate(
            ['repair_ticket_id' => $ticket->id],
            [
                'customer_id' => $ticket->customer_id,
                'parts_covered' => $partsCovered,
                'starts_at' => now()->toDateString(),
                'expires_at' => now()->addDays($days)->toDateString(),
            ]
        );
    }

    public function fileClaim(Warranty $warranty, string $issueDescription, User $actor): WarrantyClaim
    {
        $warranty->loadMissing(['repairTicket', 'customer']);

        if ($warranty->statusLabel() === 'Expired') {
            throw ValidationException::withMessages([
                'issue_description' => 'This warranty has expired, so a claim cannot be filed.',
            ]);
        }

        $nextNum = WarrantyClaim::query()->count() + 1;
        $claimNumber = 'WC-'.str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);

        $claim = WarrantyClaim::query()->create([
            'claim_number' => $claimNumber,
            'warranty_id' => $warranty->id,
            'repair_ticket_id' => $warranty->repair_ticket_id,
            'customer_id' => $warranty->customer_id,
            'issue_description' => trim($issueDescription),
            'status' => 'Open',
        ]);

        if ($warranty->repairTicket) {
            $this->auditService->logTicketEvent(
                ticket: $warranty->repairTicket,
                eventText: "Warranty claim {$claimNumber} filed: ".trim($issueDescription),
                user: $actor,
            );
        }

        $this->auditService->log(
            category: 'user',
            actionText: "Warranty claim {$claimNumber} filed for {$warranty->repairTicket?->ticket_number} by {$warranty->customer?->name}.",
            ticketNumber: $warranty->repairTicket?->ticket_number,
            user: $actor,
        );

        return $claim;
    }

    public function toggleClaimStatus(WarrantyClaim $claim, User $actor): WarrantyClaim
    {
        $claim->loadMissing('repairTicket');
        $newStatus = $claim->status === 'Open' ? 'Resolved' : 'Open';
        $claim->update(['status' => $newStatus]);

        $verb = $newStatus === 'Resolved' ? 'was resolved' : 'was reopened';
        $this->auditService->log(
            category: 'user',
            actionText: "Warranty claim {$claim->claim_number} on {$claim->repairTicket?->ticket_number} {$verb}.",
            ticketNumber: $claim->repairTicket?->ticket_number,
            user: $actor,
        );

        return $claim;
    }
}
