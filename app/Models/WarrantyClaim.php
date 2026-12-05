<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'claim_number',
    'warranty_id',
    'repair_ticket_id',
    'device_id',
    'customer_id',
    'submitted_at',
    'submitted_by_user_id',
    'is_within_warranty',
    'remaining_days_at_submission',
    'is_expired_exception',
    'issue_description',
    'physical_condition',
    'received_accessories',
    'status',
    'assigned_technician_id',
    'inspected_by_user_id',
    'inspected_at',
    'inspection_findings',
    'eligibility_decision',
    'rejection_reason',
    'manager_decision',
    'manager_notes',
    'manager_decided_by_user_id',
    'manager_decided_at',
    'work_performed',
    'qc_passed',
    'qc_notes',
    'qc_checked_by_user_id',
    'qc_checked_at',
    'amount_due',
    'released_to_name',
    'identity_verified',
    'accessories_returned',
    'customer_acknowledged',
    'release_notes',
    'released_by_user_id',
    'released_at',
    'closed_at',
    'converted_repair_order_id',
    'converted_repair_ticket_id',
])]
class WarrantyClaim extends Model
{
    public const STATUS_PENDING_MANAGER_APPROVAL = 'Pending Manager Approval';

    public const STATUS_PENDING_INSPECTION = 'Pending Inspection';

    public const STATUS_UNDER_INSPECTION = 'Under Inspection';

    public const STATUS_APPROVED = 'Approved';

    public const STATUS_IN_PROGRESS = 'In Progress';

    public const STATUS_READY_FOR_PICKUP = 'Ready for Pickup';

    public const STATUS_REJECTED = 'Rejected';

    public const STATUS_CLOSED = 'Closed';

    public const ELIGIBILITY_COVERED = 'covered';

    public const ELIGIBILITY_NOT_COVERED = 'not_covered';

    public const ELIGIBILITY_MANAGER_REVIEW = 'manager_review';

    /** @var list<string> */
    public const ELIGIBILITY_OPTIONS = [
        self::ELIGIBILITY_COVERED,
        self::ELIGIBILITY_NOT_COVERED,
        self::ELIGIBILITY_MANAGER_REVIEW,
    ];

    /** @var list<string> */
    public const CLOSED_STATUSES = [
        self::STATUS_CLOSED,
        'Resolved',
    ];

    /** @var list<string> */
    public const RELEASE_QUEUE_STATUSES = [
        self::STATUS_READY_FOR_PICKUP,
        self::STATUS_REJECTED,
    ];

    /** @var array<string, list<string>> */
    public const ALLOWED_TRANSITIONS = [
        self::STATUS_PENDING_MANAGER_APPROVAL => [
            self::STATUS_PENDING_INSPECTION,
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
        ],
        self::STATUS_PENDING_INSPECTION => [
            self::STATUS_UNDER_INSPECTION,
        ],
        self::STATUS_UNDER_INSPECTION => [
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
            self::STATUS_PENDING_MANAGER_APPROVAL,
        ],
        self::STATUS_APPROVED => [
            self::STATUS_IN_PROGRESS,
        ],
        self::STATUS_IN_PROGRESS => [
            self::STATUS_IN_PROGRESS,
            self::STATUS_READY_FOR_PICKUP,
        ],
        self::STATUS_READY_FOR_PICKUP => [
            self::STATUS_CLOSED,
        ],
        self::STATUS_REJECTED => [
            self::STATUS_CLOSED,
        ],
        self::STATUS_CLOSED => [],
        // Legacy compatibility
        'Open' => [self::STATUS_UNDER_INSPECTION, self::STATUS_CLOSED],
        'Resolved' => [],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'is_within_warranty' => 'boolean',
            'remaining_days_at_submission' => 'integer',
            'is_expired_exception' => 'boolean',
            'inspected_at' => 'datetime',
            'manager_decided_at' => 'datetime',
            'qc_passed' => 'boolean',
            'qc_checked_at' => 'datetime',
            'amount_due' => 'decimal:2',
            'identity_verified' => 'boolean',
            'accessories_returned' => 'boolean',
            'customer_acknowledged' => 'boolean',
            'released_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'claim_number';
    }

    /**
     * @return BelongsTo<Warranty, $this>
     */
    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class);
    }

    /**
     * @return BelongsTo<RepairTicket, $this>
     */
    public function repairTicket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function canStartRepairFromInspection(User $user): bool
    {
        return $user->isAdministrator()
            || $this->assigned_technician_id === null
            || $this->assigned_technician_id === $user->id;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_technician_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inspectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function managerDecidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_decided_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function qcCheckedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qc_checked_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_user_id');
    }

    /**
     * @return BelongsTo<RepairOrder, $this>
     */
    public function convertedRepairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class, 'converted_repair_order_id');
    }

    /**
     * @return BelongsTo<RepairTicket, $this>
     */
    public function convertedRepairTicket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class, 'converted_repair_ticket_id');
    }

    /**
     * @return HasMany<WarrantyClaimPart, $this>
     */
    public function partsUsed(): HasMany
    {
        return $this->hasMany(WarrantyClaimPart::class)->orderBy('id');
    }

    /**
     * @return HasMany<WarrantyClaimLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(WarrantyClaimLog::class)->latest('id');
    }

    public function canTransitionTo(string $newStatus): bool
    {
        $allowed = self::ALLOWED_TRANSITIONS[$this->status] ?? [];

        return in_array($newStatus, $allowed, true);
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function isReadyForRelease(): bool
    {
        return in_array($this->status, self::RELEASE_QUEUE_STATUSES, true) && $this->released_at === null;
    }

    public function isCoveredDecision(): bool
    {
        return $this->eligibility_decision === self::ELIGIBILITY_COVERED
            || ($this->manager_decision === 'approved' && $this->eligibility_decision === self::ELIGIBILITY_MANAGER_REVIEW);
    }

    public function decisionLabel(): string
    {
        if ($this->status === self::STATUS_REJECTED || $this->eligibility_decision === self::ELIGIBILITY_NOT_COVERED || $this->manager_decision === 'rejected') {
            return 'Not Covered (Rejected)';
        }

        if ($this->manager_decision === 'approved' && $this->is_expired_exception) {
            return 'Covered (Manager Exception)';
        }

        if ($this->manager_decision === 'approved' && $this->eligibility_decision === self::ELIGIBILITY_MANAGER_REVIEW) {
            return 'Covered (Manager Approved)';
        }

        if ($this->eligibility_decision === self::ELIGIBILITY_COVERED) {
            return 'Covered';
        }

        if ($this->status === self::STATUS_PENDING_MANAGER_APPROVAL) {
            return 'Pending Manager Review';
        }

        return 'Pending Inspection';
    }

    public function chipClass(): string
    {
        return match ($this->status) {
            self::STATUS_READY_FOR_PICKUP => 'chip rd',
            self::STATUS_CLOSED, 'Resolved' => 'chip cp',
            self::STATUS_REJECTED => 'chip dc',
            self::STATUS_IN_PROGRESS, self::STATUS_APPROVED => 'chip ur',
            self::STATUS_UNDER_INSPECTION => 'chip dg',
            default => 'chip wp',
        };
    }

    public function deviceLabel(): string
    {
        return $this->device?->brand_model
            ?? $this->repairTicket?->deviceSummaryLabel()
            ?? 'Device';
    }
}
