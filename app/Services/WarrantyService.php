<?php

namespace App\Services;

use App\Models\DeviceRepairHistory;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\RepairTicketDevice;
use App\Models\ShopSetting;
use App\Models\StockMovement;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Models\WarrantyClaimLog;
use App\Models\WarrantyClaimPart;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarrantyService
{
    public function __construct(
        public AuditService $auditService,
        public InventoryService $inventoryService,
    ) {}

    public function createForReleasedTicket(RepairTicket $ticket): Warranty
    {
        $ticket->loadMissing(['partsUsed', 'device', 'approvedQuotation']);
        $days = max(1, (int) ShopSetting::getValue('warranty_days', Warranty::DEFAULT_DURATION_DAYS));

        $partsCovered = $ticket->partsUsed->pluck('part_name')->filter()->implode(', ');
        if ($partsCovered === '' && ! empty($ticket->approvedQuotation?->parts_summary)) {
            $partsCovered = (string) $ticket->approvedQuotation->parts_summary;
        }
        if ($partsCovered === '') {
            $partsCovered = 'Repair labor and service';
        }
        $partsCovered = mb_substr($partsCovered, 0, 255);

        $releaseDate = ($ticket->released_at ?? now())->copy()->startOfDay();

        return Warranty::query()->firstOrCreate(
            ['repair_ticket_id' => $ticket->id],
            [
                'device_id' => $ticket->device_id,
                'customer_id' => $ticket->customer_id,
                'parts_covered' => $partsCovered,
                'duration_days' => $days,
                'starts_at' => $releaseDate->toDateString(),
                'expires_at' => $releaseDate->copy()->addDays($days)->toDateString(),
            ]
        );
    }

    /**
     * Register a warranty claim from the Cashier counter.
     * Validates coverage strictly against the submission date (now), prevents duplicate active claims,
     * and routes expired warranty claims to Manager exception approval.
     *
     * @param  array{
     *     issue_description: string,
     *     physical_condition?: ?string,
     *     received_accessories?: ?string
     * }  $data
     */
    public function registerClaim(Warranty $warranty, array $data, User $actor): WarrantyClaim
    {
        $issue = trim((string) ($data['issue_description'] ?? ''));
        if ($issue === '') {
            throw ValidationException::withMessages([
                'issue_description' => 'Describe the customer complaint before submitting.',
            ]);
        }

        return DB::transaction(function () use ($warranty, $data, $issue, $actor): WarrantyClaim {
            $lockedWarranty = Warranty::query()
                ->with(['repairTicket.device', 'repairTicket.repairOrder', 'customer'])
                ->whereKey($warranty->id)
                ->lockForUpdate()
                ->firstOrFail();

            $ticket = $lockedWarranty->repairTicket;
            if ($ticket === null || $ticket->status !== RepairTicket::STATUS_RELEASED || $ticket->released_at === null) {
                throw ValidationException::withMessages([
                    'warranty_id' => 'Only released repaired devices are eligible for warranty claims.',
                ]);
            }

            $existingActive = WarrantyClaim::query()
                ->where('warranty_id', $lockedWarranty->id)
                ->whereNotIn('status', WarrantyClaim::CLOSED_STATUSES)
                ->lockForUpdate()
                ->first();

            if ($existingActive !== null) {
                throw ValidationException::withMessages([
                    'warranty_id' => "An active warranty claim ({$existingActive->claim_number}) already exists for this device.",
                ]);
            }

            $submittedAt = now();
            $remainingDays = $lockedWarranty->daysRemaining($submittedAt);
            $isWithinWarranty = $remainingDays >= 0;
            $initialStatus = $isWithinWarranty
                ? WarrantyClaim::STATUS_PENDING_INSPECTION
                : WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL;

            $claimNumber = $this->generateNextClaimNumber();

            $claim = WarrantyClaim::query()->create([
                'claim_number' => $claimNumber,
                'warranty_id' => $lockedWarranty->id,
                'repair_ticket_id' => $ticket->id,
                'device_id' => $lockedWarranty->device_id ?? $ticket->device_id,
                'customer_id' => $lockedWarranty->customer_id,
                'submitted_at' => $submittedAt,
                'submitted_by_user_id' => $actor->id,
                'is_within_warranty' => $isWithinWarranty,
                'remaining_days_at_submission' => $remainingDays,
                'is_expired_exception' => ! $isWithinWarranty,
                'issue_description' => $issue,
                'physical_condition' => trim((string) ($data['physical_condition'] ?? '')) ?: null,
                'received_accessories' => trim((string) ($data['received_accessories'] ?? '')) ?: null,
                'status' => $initialStatus,
                'amount_due' => 0.00,
            ]);

            $eventText = $isWithinWarranty
                ? "Warranty claim {$claimNumber} registered by {$actor->name} (Active warranty, {$remainingDays}d left at submission). Forwarded to Technician warranty queue."
                : "Expired warranty exception claim {$claimNumber} registered by {$actor->name} (expired {$lockedWarranty->expires_at->format('M j, Y')}). Forwarded to Shop Manager for exception approval.";

            $this->recordLog($claim, $actor, null, $initialStatus, $eventText);

            $this->auditService->logTicketEvent(
                ticket: $ticket,
                eventText: $eventText,
                user: $actor,
            );

            $this->auditService->log(
                category: 'user',
                actionText: "Warranty claim {$claimNumber} registered for {$ticket->trackingReference()} ({$claim->deviceLabel()}) by {$actor->name}.",
                ticketNumber: $ticket->ticket_number,
                user: $actor,
            );

            SystemNotification::query()->create([
                'type' => $isWithinWarranty ? 'Warranty Claim' : 'Warranty Exception',
                'channel' => 'System',
                'message' => $isWithinWarranty
                    ? "New warranty claim {$claimNumber} ({$claim->deviceLabel()}) is pending technician inspection."
                    : "Expired warranty claim {$claimNumber} ({$claim->deviceLabel()}) requires Manager exception approval.",
                'repair_ticket_id' => $ticket->id,
                'is_read' => false,
            ]);

            return $claim->fresh(['warranty', 'repairTicket.device', 'repairTicket.repairOrder', 'customer', 'device']) ?? $claim;
        }, attempts: 3);
    }

    /**
     * Backward-compatible alias for registerClaim().
     */
    public function fileClaim(Warranty $warranty, string $issueDescription, User $actor): WarrantyClaim
    {
        return $this->registerClaim($warranty, ['issue_description' => $issueDescription], $actor);
    }

    /**
     * Technician starts technical inspection: Pending Inspection -> Under Inspection.
     */
    public function startInspection(WarrantyClaim $claim, User $actor): WarrantyClaim
    {
        return DB::transaction(function () use ($claim, $actor): WarrantyClaim {
            $locked = WarrantyClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canTransitionTo(WarrantyClaim::STATUS_UNDER_INSPECTION)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot start inspection while claim is in {$locked->status} status.",
                ]);
            }

            $previousStatus = $locked->status;
            $locked->update([
                'status' => WarrantyClaim::STATUS_UNDER_INSPECTION,
                'assigned_technician_id' => $actor->id,
                'inspected_by_user_id' => $actor->id,
            ]);

            $this->recordLog($locked, $actor, $previousStatus, WarrantyClaim::STATUS_UNDER_INSPECTION, "{$actor->name} started technical inspection.");
            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} started technical inspection on warranty claim {$locked->claim_number}.",
                ticketNumber: $locked->repairTicket?->ticket_number,
                user: $actor,
            );

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Technician records inspection findings and eligibility decision.
     * Eligibility respects submission-date validity (is_within_warranty or approved expired exception).
     *
     * @param  array{
     *     inspection_findings: string,
     *     begin_repair?: bool|string,
     *     eligibility_decision: string,
     *     rejection_reason?: ?string
     * }  $data
     */
    public function submitInspection(WarrantyClaim $claim, array $data, User $actor): WarrantyClaim
    {
        $beginRepair = (bool) ($data['begin_repair'] ?? false);
        $findings = trim((string) ($data['inspection_findings'] ?? ''));
        $decision = trim((string) ($data['eligibility_decision'] ?? ''));
        $rejectionReason = trim((string) ($data['rejection_reason'] ?? ''));

        if ($findings === '') {
            throw ValidationException::withMessages([
                'inspection_findings' => 'Record technical inspection findings before deciding eligibility.',
            ]);
        }

        if (! in_array($decision, WarrantyClaim::ELIGIBILITY_OPTIONS, true)) {
            throw ValidationException::withMessages([
                'eligibility_decision' => 'Select a valid warranty eligibility decision.',
            ]);
        }

        if ($decision === WarrantyClaim::ELIGIBILITY_NOT_COVERED && $rejectionReason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Provide a valid reason when rejecting a warranty claim.',
            ]);
        }

        return DB::transaction(function () use ($claim, $findings, $decision, $rejectionReason, $actor, $beginRepair): WarrantyClaim {
            $locked = WarrantyClaim::query()->with(['repairTicket', 'device'])->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === WarrantyClaim::STATUS_PENDING_INSPECTION) {
                $locked = $this->startInspection($locked, $actor);
            }

            if ($locked->status !== WarrantyClaim::STATUS_UNDER_INSPECTION) {
                throw ValidationException::withMessages([
                    'status' => "Inspection decision cannot be recorded while claim is {$locked->status}.",
                ]);
            }

            if ($beginRepair && $decision === WarrantyClaim::ELIGIBILITY_COVERED && ! $locked->canStartRepairFromInspection($actor)) {
                throw ValidationException::withMessages([
                    'begin_repair' => 'Only the assigned technician or an administrator can start repair from this inspection.',
                ]);
            }

            if ($decision === WarrantyClaim::ELIGIBILITY_COVERED
                && ! $locked->is_within_warranty
                && $locked->manager_decision !== 'approved') {
                throw ValidationException::withMessages([
                    'eligibility_decision' => 'Expired warranty claims require Manager exception approval before coverage can be approved.',
                ]);
            }

            $nextStatus = match ($decision) {
                WarrantyClaim::ELIGIBILITY_COVERED => WarrantyClaim::STATUS_APPROVED,
                WarrantyClaim::ELIGIBILITY_NOT_COVERED => WarrantyClaim::STATUS_REJECTED,
                default => WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL,
            };

            $previousStatus = $locked->status;
            $locked->update([
                'assigned_technician_id' => $locked->assigned_technician_id ?? $actor->id,
                'inspected_by_user_id' => $actor->id,
                'inspected_at' => now(),
                'inspection_findings' => $findings,
                'eligibility_decision' => $decision,
                'rejection_reason' => $decision === WarrantyClaim::ELIGIBILITY_NOT_COVERED ? $rejectionReason : null,
                'amount_due' => 0.00,
                'status' => $nextStatus,
            ]);

            $summary = match ($decision) {
                WarrantyClaim::ELIGIBILITY_COVERED => "{$actor->name} confirmed claim is covered by warranty. Approved for ₱0.00 warranty repair.",
                WarrantyClaim::ELIGIBILITY_NOT_COVERED => "{$actor->name} determined issue is not covered by warranty. Reason: {$rejectionReason}",
                default => "{$actor->name} escalated claim {$locked->claim_number} to Shop Manager for review.",
            };

            $this->recordLog($locked, $actor, $previousStatus, $nextStatus, $summary);
            $this->auditService->log(
                category: 'user',
                actionText: "Warranty claim {$locked->claim_number}: {$summary}",
                ticketNumber: $locked->repairTicket?->ticket_number,
                user: $actor,
            );

            if ($nextStatus === WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL) {
                SystemNotification::query()->create([
                    'type' => 'Warranty Dispute',
                    'channel' => 'System',
                    'message' => "Warranty claim {$locked->claim_number} ({$locked->deviceLabel()}) was escalated by {$actor->name} for Manager review.",
                    'repair_ticket_id' => $locked->repair_ticket_id,
                    'is_read' => false,
                ]);
            } elseif ($nextStatus === WarrantyClaim::STATUS_REJECTED) {
                SystemNotification::query()->create([
                    'type' => 'Warranty Rejected',
                    'channel' => 'System',
                    'message' => "Warranty claim {$locked->claim_number} ({$locked->deviceLabel()}) was rejected and is ready at Counter for return or paid quotation.",
                    'repair_ticket_id' => $locked->repair_ticket_id,
                    'is_read' => false,
                ]);
            }

            if ($beginRepair && $nextStatus === WarrantyClaim::STATUS_APPROVED) {
                return $this->startRepair($locked, $actor);
            }

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Shop Manager approves or rejects expired warranty exceptions and escalated disputes.
     *
     * @param  array{
     *     decision: string,
     *     manager_notes?: ?string,
     *     rejection_reason?: ?string
     * }  $data
     */
    public function recordManagerDecision(WarrantyClaim $claim, array $data, User $actor): WarrantyClaim
    {
        $decision = trim((string) ($data['decision'] ?? ''));
        $notes = trim((string) ($data['manager_notes'] ?? ''));
        $rejectionReason = trim((string) ($data['rejection_reason'] ?? '')) ?: $notes;

        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Select either Approve or Reject.',
            ]);
        }

        if ($decision === 'rejected' && $rejectionReason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Provide a valid reason when rejecting a warranty claim.',
            ]);
        }

        return DB::transaction(function () use ($claim, $decision, $notes, $rejectionReason, $actor): WarrantyClaim {
            $locked = WarrantyClaim::query()->with(['repairTicket', 'device'])->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL) {
                throw ValidationException::withMessages([
                    'status' => 'Only claims awaiting manager approval can receive a manager decision.',
                ]);
            }

            $previousStatus = $locked->status;
            if ($decision === 'approved') {
                // If not yet inspected (expired warranty exception at registration), send to Technician inspection.
                // If already inspected (escalated dispute), approve directly for warranty repair.
                $nextStatus = $locked->inspected_at === null
                    ? WarrantyClaim::STATUS_PENDING_INSPECTION
                    : WarrantyClaim::STATUS_APPROVED;

                $locked->update([
                    'manager_decision' => 'approved',
                    'manager_notes' => $notes ?: 'Exception approved by manager.',
                    'manager_decided_by_user_id' => $actor->id,
                    'manager_decided_at' => now(),
                    'eligibility_decision' => $locked->inspected_at !== null
                        ? WarrantyClaim::ELIGIBILITY_COVERED
                        : $locked->eligibility_decision,
                    'rejection_reason' => null,
                    'amount_due' => 0.00,
                    'status' => $nextStatus,
                ]);

                $eventText = $nextStatus === WarrantyClaim::STATUS_PENDING_INSPECTION
                    ? "{$actor->name} approved expired warranty exception. Forwarded to Technician for inspection."
                    : "{$actor->name} approved warranty coverage after review. Ready for covered repair.";
            } else {
                $nextStatus = WarrantyClaim::STATUS_REJECTED;
                $locked->update([
                    'manager_decision' => 'rejected',
                    'manager_notes' => $notes ?: $rejectionReason,
                    'manager_decided_by_user_id' => $actor->id,
                    'manager_decided_at' => now(),
                    'eligibility_decision' => WarrantyClaim::ELIGIBILITY_NOT_COVERED,
                    'rejection_reason' => $rejectionReason,
                    'status' => $nextStatus,
                ]);

                $eventText = "{$actor->name} rejected warranty claim. Reason: {$rejectionReason}";
            }

            $this->recordLog($locked, $actor, $previousStatus, $nextStatus, $eventText);
            $this->auditService->log(
                category: 'user',
                actionText: "Warranty claim {$locked->claim_number}: {$eventText}",
                ticketNumber: $locked->repairTicket?->ticket_number,
                user: $actor,
            );

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Technician starts approved warranty repair: Approved -> In Progress.
     */
    public function startRepair(WarrantyClaim $claim, User $actor): WarrantyClaim
    {
        return DB::transaction(function () use ($claim, $actor): WarrantyClaim {
            $locked = WarrantyClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canTransitionTo(WarrantyClaim::STATUS_IN_PROGRESS) || $locked->status !== WarrantyClaim::STATUS_APPROVED) {
                throw ValidationException::withMessages([
                    'status' => 'Only Approved warranty claims can be started for repair.',
                ]);
            }

            $previousStatus = $locked->status;
            $locked->update([
                'status' => WarrantyClaim::STATUS_IN_PROGRESS,
                'assigned_technician_id' => $locked->assigned_technician_id ?? $actor->id,
            ]);

            $this->recordLog($locked, $actor, $previousStatus, WarrantyClaim::STATUS_IN_PROGRESS, "{$actor->name} started warranty repair.");
            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} started warranty repair on {$locked->claim_number}.",
                ticketNumber: $locked->repairTicket?->ticket_number,
                user: $actor,
            );

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Deduct replacement part from inventory ONLY when actually consumed during In Progress warranty repair.
     * Covered warranty parts carry ₱0.00 customer charge.
     */
    public function attachPart(WarrantyClaim $claim, Part $part, int $quantity, User $actor, ?string $operationKey = null): WarrantyClaimPart
    {
        $qty = max(1, $quantity);

        return DB::transaction(function () use ($claim, $part, $qty, $actor, $operationKey): WarrantyClaimPart {
            $locked = WarrantyClaim::query()->with('repairTicket')->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WarrantyClaim::STATUS_IN_PROGRESS) {
                throw ValidationException::withMessages([
                    'part_id' => 'Replacement parts can only be consumed while the warranty repair is In Progress.',
                ]);
            }

            if ($operationKey !== null && StockMovement::query()->where('warranty_claim_id', $locked->id)->where('repair_operation_key', $operationKey)->exists()) {
                return $locked->partsUsed()->where('part_id', $part->id)->firstOrFail();
            }

            $updatedPart = $this->inventoryService->adjustStock(
                part: $part,
                type: StockMovement::TYPE_USED,
                quantity: $qty,
                actor: $actor,
                ticket: $locked->repairTicket,
                reason: "Warranty repair replacement ({$locked->claim_number})",
                repairOperationKey: $operationKey,
                warrantyClaim: $locked,
            );

            $existing = WarrantyClaimPart::query()
                ->where('warranty_claim_id', $locked->id)
                ->where('part_id', $part->id)
                ->first();

            if ($existing !== null) {
                $existing->increment('quantity', $qty);
                $claimPart = $existing->fresh() ?? $existing;
            } else {
                $claimPart = WarrantyClaimPart::query()->create([
                    'warranty_claim_id' => $locked->id,
                    'part_id' => $part->id,
                    'part_name' => $part->name,
                    'part_code' => $part->code,
                    'quantity' => $qty,
                    'unit_cost' => $updatedPart->cost_price,
                    'unit_price' => 0.00,
                    'used_by_user_id' => $actor->id,
                ]);
            }

            $this->recordLog(
                $locked,
                $actor,
                $locked->status,
                $locked->status,
                "Consumed {$part->name} (x{$qty}) for covered warranty repair (₱0.00 customer charge). Stock now {$updatedPart->stock_quantity}."
            );

            return $claimPart;
        }, attempts: 3);
    }

    /**
     * Return an unused replacement part back to inventory during an In Progress warranty repair.
     */
    public function removePart(WarrantyClaim $claim, WarrantyClaimPart $claimPart, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($claim, $claimPart, $actor, $reason): void {
            $locked = WarrantyClaim::query()->with('repairTicket')->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WarrantyClaim::STATUS_IN_PROGRESS) {
                throw ValidationException::withMessages([
                    'part_id' => 'Parts can only be returned while the warranty repair is In Progress.',
                ]);
            }

            $lockedPartRow = $locked->partsUsed()->with('part')->whereKey($claimPart->id)->first();
            if ($lockedPartRow === null) {
                return;
            }

            if ($lockedPartRow->part !== null) {
                $this->inventoryService->adjustStock(
                    part: $lockedPartRow->part,
                    type: StockMovement::TYPE_RETURNED,
                    quantity: $lockedPartRow->quantity,
                    actor: $actor,
                    ticket: $locked->repairTicket,
                    reason: $reason ?: "Unused warranty part returned ({$locked->claim_number})",
                    warrantyClaim: $locked,
                );
            }

            $partName = $lockedPartRow->part_name;
            $qty = $lockedPartRow->quantity;
            $lockedPartRow->delete();

            $this->recordLog($locked, $actor, $locked->status, $locked->status, "Returned unused {$partName} (x{$qty}) to inventory.");
        });
    }

    /**
     * Technician records work performed and quality checking results.
     * Passed -> Ready for Pickup (appears automatically in Cashier's queue).
     * Failed -> stays In Progress for rework.
     *
     * @param  array{
     *     work_performed: string,
     *     qc_passed: bool,
     *     qc_notes?: ?string
     * }  $data
     */
    public function submitQualityCheck(WarrantyClaim $claim, array $data, User $actor): WarrantyClaim
    {
        $workPerformed = trim((string) ($data['work_performed'] ?? ''));
        $qcPassed = (bool) ($data['qc_passed'] ?? false);
        $qcNotes = trim((string) ($data['qc_notes'] ?? ''));

        if ($workPerformed === '') {
            throw ValidationException::withMessages([
                'work_performed' => 'Record the warranty work performed before completing quality checking.',
            ]);
        }

        if (! $qcPassed && $qcNotes === '') {
            throw ValidationException::withMessages([
                'qc_notes' => 'Describe what failed during quality checking.',
            ]);
        }

        return DB::transaction(function () use ($claim, $workPerformed, $qcPassed, $qcNotes, $actor): WarrantyClaim {
            $locked = WarrantyClaim::query()->with(['repairTicket', 'device', 'customer'])->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== WarrantyClaim::STATUS_IN_PROGRESS) {
                throw ValidationException::withMessages([
                    'status' => 'Quality checking can only be recorded while the warranty repair is In Progress.',
                ]);
            }

            $previousStatus = $locked->status;
            $nextStatus = $qcPassed
                ? WarrantyClaim::STATUS_READY_FOR_PICKUP
                : WarrantyClaim::STATUS_IN_PROGRESS;

            $locked->update([
                'assigned_technician_id' => $locked->assigned_technician_id ?? $actor->id,
                'work_performed' => $workPerformed,
                'qc_passed' => $qcPassed,
                'qc_notes' => $qcNotes ?: ($qcPassed ? 'All covered functions verified and passed.' : null),
                'qc_checked_by_user_id' => $actor->id,
                'qc_checked_at' => now(),
                'amount_due' => 0.00,
                'status' => $nextStatus,
            ]);

            $eventText = $qcPassed
                ? "{$actor->name} completed warranty repair and Quality Checking passed. Ready for counter release (₱0.00)."
                : "{$actor->name} recorded failed Quality Checking: {$qcNotes}. Returned to In Progress.";

            $this->recordLog($locked, $actor, $previousStatus, $nextStatus, $eventText);
            $this->auditService->log(
                category: 'user',
                actionText: "Warranty claim {$locked->claim_number}: {$eventText}",
                ticketNumber: $locked->repairTicket?->ticket_number,
                user: $actor,
            );

            if ($qcPassed) {
                SystemNotification::query()->create([
                    'type' => 'Warranty Ready',
                    'channel' => 'System',
                    'message' => "Warranty claim {$locked->claim_number} ({$locked->deviceLabel()}) passed quality checking and is Ready for Pickup at Counter.",
                    'repair_ticket_id' => $locked->repair_ticket_id,
                    'is_read' => false,
                ]);
            }

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Cashier releases the warranty device (completed covered repair OR rejected return) and closes the claim.
     * NEVER renews or extends the original Warranty expiration date.
     *
     * @param  array{
     *     released_to_name?: ?string,
     *     identity_verified: bool,
     *     accessories_returned: bool,
     *     customer_acknowledged: bool,
     *     release_notes?: ?string
     * }  $data
     */
    public function releaseAndClose(WarrantyClaim $claim, array $data, User $actor): WarrantyClaim
    {
        if (empty($data['identity_verified']) || empty($data['accessories_returned']) || empty($data['customer_acknowledged'])) {
            throw ValidationException::withMessages([
                'release_confirmation' => 'Confirm customer identity, returned device/accessories, and customer receipt acknowledgment before releasing.',
            ]);
        }

        return DB::transaction(function () use ($claim, $data, $actor): WarrantyClaim {
            $locked = WarrantyClaim::query()
                ->with(['warranty', 'repairTicket', 'customer', 'device'])
                ->whereKey($claim->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isReadyForRelease()) {
                throw ValidationException::withMessages([
                    'status' => 'Only Ready for Pickup or Rejected warranty claims can be released and closed.',
                ]);
            }

            if ($locked->status === WarrantyClaim::STATUS_READY_FOR_PICKUP && ! $locked->qc_passed) {
                throw ValidationException::withMessages([
                    'status' => 'Warranty device must pass quality checking before release.',
                ]);
            }

            $recipient = trim((string) ($data['released_to_name'] ?? '')) ?: ($locked->customer?->name ?? 'Customer');
            $previousStatus = $locked->status;
            $now = now();

            $locked->update([
                'status' => WarrantyClaim::STATUS_CLOSED,
                'released_to_name' => $recipient,
                'identity_verified' => true,
                'accessories_returned' => true,
                'customer_acknowledged' => true,
                'release_notes' => trim((string) ($data['release_notes'] ?? '')) ?: null,
                'released_by_user_id' => $actor->id,
                'released_at' => $now,
                'closed_at' => $now,
            ]);

            $outcome = $previousStatus === WarrantyClaim::STATUS_REJECTED
                ? "Rejected warranty device returned unrepaired to {$recipient} and claim closed."
                : "Covered warranty device released to {$recipient} (₱".number_format((float) $locked->amount_due, 2).') and claim closed. Original warranty expiration preserved.';

            $this->recordLog($locked, $actor, $previousStatus, WarrantyClaim::STATUS_CLOSED, $outcome);

            if ($locked->repairTicket !== null) {
                $this->auditService->logTicketEvent(
                    ticket: $locked->repairTicket,
                    eventText: "Warranty claim {$locked->claim_number}: {$outcome}",
                    user: $actor,
                );
            }

            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} closed warranty claim {$locked->claim_number}: {$outcome}",
                ticketNumber: $locked->repairTicket?->ticket_number,
                user: $actor,
            );

            return $locked->fresh() ?? $locked;
        }, attempts: 3);
    }

    /**
     * For a Rejected warranty claim, create a brand-new paid RepairOrder + RepairTicket with customer approval
     * while preserving the original repair history and closing the rejected claim.
     */
    public function convertRejectedToPaidOrder(WarrantyClaim $claim, User $actor, ?string $notes = null): RepairOrder
    {
        return DB::transaction(function () use ($claim, $actor, $notes): RepairOrder {
            $locked = WarrantyClaim::query()
                ->with(['customer', 'device', 'repairTicket.device'])
                ->whereKey($claim->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== WarrantyClaim::STATUS_REJECTED) {
                throw ValidationException::withMessages([
                    'status' => 'Only rejected warranty claims can be converted into a new paid repair order.',
                ]);
            }

            if ($locked->converted_repair_order_id !== null) {
                throw ValidationException::withMessages([
                    'status' => 'A paid repair order has already been created from this rejected claim.',
                ]);
            }

            $customer = $locked->customer;
            $device = $locked->device ?? $locked->repairTicket?->device;
            if ($customer === null || $device === null) {
                throw ValidationException::withMessages([
                    'status' => 'Original customer or device record is missing.',
                ]);
            }

            $order = RepairOrder::begin($customer, $actor);
            $problem = trim($locked->issue_description.($notes ? ' | Customer note: '.trim($notes) : ''));

            $newTicket = $order->jobs()->create([
                'ticket_number' => "JOB-{$order->id}-1",
                'customer_id' => $customer->id,
                'device_id' => $device->id,
                'received_by_user_id' => $actor->id,
                'problem_description' => $problem,
                'physical_condition' => $locked->physical_condition,
                'intake_accessories' => $locked->received_accessories,
                'intake_notes' => "Created from rejected warranty claim {$locked->claim_number} (original repair {$locked->repairTicket?->trackingReference()}).",
                'quotation_status' => 'Pending',
                'status' => RepairTicket::STATUS_RECEIVED,
                'due_date' => now()->addDays(2)->toDateString(),
                'powers_on' => true,
                'accessories_received' => ! empty($locked->received_accessories),
                'sim_sd_removed' => false,
                'backup_offered' => true,
                'labor_cost' => 0.00,
            ]);

            RepairTicketDevice::query()->create([
                'repair_ticket_id' => $newTicket->id,
                'device_id' => $device->id,
                'problem_description' => $problem,
                'physical_condition' => $locked->physical_condition,
                'status' => RepairTicket::STATUS_RECEIVED,
            ]);

            DeviceRepairHistory::query()->create([
                'device_id' => $device->id,
                'repair_ticket_id' => $newTicket->id,
                'reported_by_user_id' => $actor->id,
                'has_previous_repair' => 'yes',
                'previous_problem' => $locked->repairTicket?->problem_description,
                'previous_repair_performed' => $locked->repairTicket?->work_performed ?? $locked->repairTicket?->completion_summary,
                'previous_repair_date' => $locked->repairTicket?->released_at?->format('Y-m-d'),
                'previous_repair_provider' => 'iRepair ('.$locked->repairTicket?->trackingReference().')',
                'is_same_problem' => 'yes',
                'additional_info' => "Converted from rejected warranty claim {$locked->claim_number}. Rejection reason: {$locked->rejection_reason}",
            ]);

            $order->update([
                'intake_receipt' => [
                    'customer' => $customer->name,
                    'devices' => [[
                        'job' => $newTicket->ticket_number,
                        'device' => $device->brand_model,
                        'issue' => $problem,
                        'accessories' => $locked->received_accessories ?? '',
                    ]],
                ],
            ]);

            $previousStatus = $locked->status;
            $locked->update([
                'status' => WarrantyClaim::STATUS_CLOSED,
                'converted_repair_order_id' => $order->id,
                'converted_repair_ticket_id' => $newTicket->id,
                'closed_at' => now(),
                'release_notes' => "Converted to new paid repair order {$order->reference_number} with customer consent.",
            ]);

            $this->recordLog(
                $locked,
                $actor,
                $previousStatus,
                WarrantyClaim::STATUS_CLOSED,
                "Customer opted for paid repair. Created new repair order {$order->reference_number} ({$newTicket->ticket_number}) and closed rejected claim."
            );

            $this->auditService->logTicketEvent(
                ticket: $newTicket,
                eventText: "Paid repair order {$order->reference_number} created from rejected warranty claim {$locked->claim_number}.",
                user: $actor,
                previousStatus: RepairTicket::STATUS_RECEIVED,
            );

            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} converted rejected warranty claim {$locked->claim_number} into paid repair order {$order->reference_number}.",
                ticketNumber: $newTicket->ticket_number,
                user: $actor,
            );

            return $order->fresh(['jobs.device', 'customer']) ?? $order;
        }, attempts: 3);
    }

    /**
     * Legacy Admin toggle preserved for backward compatibility.
     */
    public function toggleClaimStatus(WarrantyClaim $claim, User $actor): WarrantyClaim
    {
        $claim->loadMissing('repairTicket');
        $previous = $claim->status;
        $newStatus = $claim->isClosed() ? WarrantyClaim::STATUS_PENDING_INSPECTION : WarrantyClaim::STATUS_CLOSED;
        $claim->update([
            'status' => $newStatus,
            'closed_at' => $newStatus === WarrantyClaim::STATUS_CLOSED ? now() : null,
        ]);

        $verb = $newStatus === WarrantyClaim::STATUS_CLOSED ? 'was closed' : 'was reopened';
        $this->recordLog($claim, $actor, $previous, $newStatus, "Claim {$claim->claim_number} {$verb} by {$actor->name}.");
        $this->auditService->log(
            category: 'user',
            actionText: "Warranty claim {$claim->claim_number} on {$claim->repairTicket?->ticket_number} {$verb}.",
            ticketNumber: $claim->repairTicket?->ticket_number,
            user: $actor,
        );

        return $claim;
    }

    private function generateNextClaimNumber(): string
    {
        $maxSeq = WarrantyClaim::query()
            ->pluck('claim_number')
            ->map(static function (string $num): int {
                if (preg_match('/(\d+)$/', $num, $matches) === 1) {
                    return (int) $matches[1];
                }

                return 0;
            })
            ->max() ?? 0;

        $next = $maxSeq + 1;

        return 'WC-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function recordLog(
        WarrantyClaim $claim,
        User $actor,
        ?string $previousStatus,
        ?string $newStatus,
        string $eventText,
    ): void {
        WarrantyClaimLog::query()->create([
            'warranty_claim_id' => $claim->id,
            'user_id' => $actor->id,
            'actor_name' => $actor->name,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
            'event_text' => $eventText,
        ]);
    }
}
