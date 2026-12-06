<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

#[Fillable([
    'ticket_number',
    'repair_order_id',
    'repair_order_release_id',
    'intake_accessories',
    'intake_color',
    'intake_notes',
    'customer_id',
    'device_id',
    'received_by_user_id',
    'diagnosed_by_user_id',
    'diagnosed_at',
    'technician_id',
    'problem_description',
    'physical_condition',
    'agreed_estimate',
    'estimate_agreed',
    'quotation_status',
    'approved_amount',
    'approved_quotation_version',
    'status',
    'due_date',
    'due_label',
    'powers_on',
    'accessories_received',
    'sim_sd_removed',
    'backup_offered',
    'inspection_results',
    'findings',
    'customer_explanation',
    'recommended_repair',
    'technician_remarks',
    'completion_summary',
    'work_performed',
    'completion_notes',
    'completed_at',
    'quality_checked_at',
    'completed_by_user_id',
    'labor_cost',
    'service_fee',
    'discount',
    'signature_name',
    'signature_svg_path',
    'released_at',
    'released_by_user_id',
    'cancelled_at',
    'cancelled_by_user_id',
    'cancellation_reason',
])]
class RepairTicket extends Model
{
    use HasFactory;

    public const LEGACY_INSPECTION_DEFAULTS = ['powers_on' => true, 'sim_sd_removed' => false, 'backup_offered' => true];

    public const INSPECTION_OPTIONS = ['yes' => 'Yes', 'no' => 'No', 'not_checked' => 'Not checked', 'not_applicable' => 'Not applicable'];

    public const DIAGNOSIS_FIELDS = [
        'findings', 'recommended_repair', 'customer_explanation', 'technician_remarks',
        'inspection_results', 'powers_on', 'sim_sd_removed', 'backup_offered',
    ];

    public const STATUS_RECEIVED = 'Received';

    public const STATUS_DIAGNOSING = 'Diagnosing';

    public const STATUS_AWAITING_CUSTOMER_APPROVAL = 'Awaiting Customer Approval';

    public const STATUS_ESTIMATE_DECLINED = 'Estimate Declined';

    public const STATUS_AWAITING_TECHNICIAN_ASSIGNMENT = 'Awaiting Technician Assignment';

    public const STATUS_ASSIGNED = 'Assigned';

    public const STATUS_IN_PROGRESS = 'In Progress';

    public const STATUS_ON_HOLD = 'On Hold';

    public const STATUS_AWAITING_PARTS = 'Waiting for parts';

    public const STATUS_QUALITY_CHECK = 'Testing';

    public const STATUS_UNREPAIRABLE = 'Unrepairable';

    public const STATUS_READY_FOR_PICKUP = 'Ready for Pickup';

    public const STATUS_RELEASED = 'Released';

    public const STATUS_CANCELLED = 'Cancelled';

    public const RETURN_STATUSES = [self::STATUS_CANCELLED, self::STATUS_ESTIMATE_DECLINED, self::STATUS_UNREPAIRABLE, 'Declined / Closed'];

    public const CONTROLLED_STATUSES = [
        self::STATUS_RECEIVED,
        self::STATUS_DIAGNOSING,
        self::STATUS_AWAITING_CUSTOMER_APPROVAL,
        self::STATUS_ESTIMATE_DECLINED,
        self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
        self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_ON_HOLD,
        self::STATUS_AWAITING_PARTS,
        self::STATUS_QUALITY_CHECK,
        self::STATUS_READY_FOR_PICKUP,
        self::STATUS_RELEASED,
        self::STATUS_CANCELLED,
        self::STATUS_UNREPAIRABLE,
    ];

    public const PORTAL_STEPS = [
        self::STATUS_RECEIVED,
        self::STATUS_DIAGNOSING,
        self::STATUS_AWAITING_CUSTOMER_APPROVAL,
        self::STATUS_ESTIMATE_DECLINED,
        self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
        self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_ON_HOLD,
        self::STATUS_AWAITING_PARTS,
        self::STATUS_QUALITY_CHECK,
        self::STATUS_READY_FOR_PICKUP,
        self::STATUS_RELEASED,
        self::STATUS_CANCELLED,
        'Pending Diagnosis',
        'Awaiting Approval',
        self::STATUS_UNREPAIRABLE,
        'Ready for pickup',
        'Under repair',
        'Completed',
        'Declined / Closed',
    ];

    public const TRACKING_PAYMENT_SETTLED = 'paid';

    public const TRACKING_STAGES = [
        self::STATUS_RECEIVED => 'Received',
        self::STATUS_DIAGNOSING => 'Diagnosing',
        self::STATUS_AWAITING_PARTS => 'Waiting for Parts',
        self::STATUS_IN_PROGRESS => 'Under Repair',
        self::STATUS_QUALITY_CHECK => 'Testing',
        self::STATUS_READY_FOR_PICKUP => 'Ready for Pickup',
        self::TRACKING_PAYMENT_SETTLED => 'Completed',
        self::STATUS_RELEASED => 'Released',
    ];

    public const FLOW = [
        self::STATUS_RECEIVED,
        self::STATUS_DIAGNOSING,
        self::STATUS_AWAITING_CUSTOMER_APPROVAL,
        self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
        self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_QUALITY_CHECK,
        self::STATUS_READY_FOR_PICKUP,
        self::STATUS_RELEASED,
    ];

    public const STATUS_TRANSITIONS = [
        self::STATUS_RECEIVED => [self::STATUS_DIAGNOSING, self::STATUS_AWAITING_CUSTOMER_APPROVAL, self::STATUS_CANCELLED],
        self::STATUS_DIAGNOSING => [self::STATUS_AWAITING_CUSTOMER_APPROVAL, self::STATUS_UNREPAIRABLE, self::STATUS_CANCELLED],
        self::STATUS_AWAITING_CUSTOMER_APPROVAL => [self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT, self::STATUS_ESTIMATE_DECLINED, self::STATUS_CANCELLED],
        self::STATUS_ESTIMATE_DECLINED => [self::STATUS_AWAITING_CUSTOMER_APPROVAL, self::STATUS_CANCELLED],
        self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT => [self::STATUS_ASSIGNED, self::STATUS_CANCELLED],
        self::STATUS_ASSIGNED => [self::STATUS_IN_PROGRESS, self::STATUS_ON_HOLD, self::STATUS_AWAITING_CUSTOMER_APPROVAL, self::STATUS_CANCELLED],
        self::STATUS_IN_PROGRESS => [self::STATUS_ON_HOLD, self::STATUS_AWAITING_PARTS, self::STATUS_AWAITING_CUSTOMER_APPROVAL, self::STATUS_QUALITY_CHECK, self::STATUS_READY_FOR_PICKUP, self::STATUS_UNREPAIRABLE, self::STATUS_CANCELLED],
        self::STATUS_ON_HOLD => [self::STATUS_IN_PROGRESS, self::STATUS_AWAITING_PARTS, self::STATUS_AWAITING_CUSTOMER_APPROVAL, self::STATUS_QUALITY_CHECK, self::STATUS_UNREPAIRABLE, self::STATUS_CANCELLED],
        self::STATUS_READY_FOR_PICKUP => [self::STATUS_RELEASED, self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
        self::STATUS_RELEASED => [],
        self::STATUS_CANCELLED => [],
        self::STATUS_UNREPAIRABLE => [],
        self::STATUS_AWAITING_PARTS => [self::STATUS_IN_PROGRESS, self::STATUS_ON_HOLD, self::STATUS_AWAITING_CUSTOMER_APPROVAL, self::STATUS_QUALITY_CHECK, self::STATUS_UNREPAIRABLE, self::STATUS_CANCELLED],
        self::STATUS_QUALITY_CHECK => [self::STATUS_READY_FOR_PICKUP, self::STATUS_IN_PROGRESS, self::STATUS_UNREPAIRABLE, self::STATUS_CANCELLED],
        // A legacy Completed job has no reopen transition.
        'Completed' => [self::STATUS_RELEASED, self::STATUS_CANCELLED],
    ];

    public const TECHNICIAN_ALLOWED_STATUSES = [
        self::STATUS_DIAGNOSING,
        self::STATUS_AWAITING_CUSTOMER_APPROVAL,
        self::STATUS_IN_PROGRESS,
        self::STATUS_ON_HOLD,
        self::STATUS_AWAITING_PARTS,
        self::STATUS_QUALITY_CHECK,
        self::STATUS_READY_FOR_PICKUP,
        self::STATUS_UNREPAIRABLE,
    ];

    public const APPROVAL_REQUIRED_STATUSES = [
        self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
        self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_ON_HOLD,
        self::STATUS_AWAITING_PARTS,
        self::STATUS_QUALITY_CHECK,
        self::STATUS_READY_FOR_PICKUP,
        'Under repair',
        'Ready for pickup',
        'Completed',
    ];

    public const ASSIGNMENT_REQUIRED_STATUSES = [
        self::STATUS_IN_PROGRESS,
        self::STATUS_ON_HOLD,
        self::STATUS_AWAITING_PARTS,
        self::STATUS_QUALITY_CHECK,
        self::STATUS_READY_FOR_PICKUP,
        'Under repair',
        'Ready for pickup',
        'Completed',
    ];

    public const INTAKE_STATUSES = [self::STATUS_RECEIVED, self::STATUS_DIAGNOSING];

    public const WORKSHOP_STATUSES = [self::STATUS_ASSIGNED, self::STATUS_IN_PROGRESS, self::STATUS_QUALITY_CHECK, self::STATUS_ON_HOLD, self::STATUS_AWAITING_PARTS];

    public const GROUP_MAP = [
        self::STATUS_RECEIVED => self::STATUS_RECEIVED,
        'Pending Diagnosis' => self::STATUS_RECEIVED,
        self::STATUS_DIAGNOSING => self::STATUS_DIAGNOSING,
        self::STATUS_AWAITING_CUSTOMER_APPROVAL => self::STATUS_AWAITING_CUSTOMER_APPROVAL,
        'Awaiting Approval' => self::STATUS_AWAITING_CUSTOMER_APPROVAL,
        self::STATUS_ESTIMATE_DECLINED => self::STATUS_ESTIMATE_DECLINED,
        'Declined / Closed' => self::STATUS_ESTIMATE_DECLINED,
        self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT => self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
        self::STATUS_ASSIGNED => self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS => self::STATUS_IN_PROGRESS,
        'Under repair' => self::STATUS_IN_PROGRESS,
        self::STATUS_QUALITY_CHECK => self::STATUS_QUALITY_CHECK,
        self::STATUS_ON_HOLD => self::STATUS_ON_HOLD,
        self::STATUS_AWAITING_PARTS => self::STATUS_AWAITING_PARTS,
        self::STATUS_READY_FOR_PICKUP => self::STATUS_READY_FOR_PICKUP,
        'Ready for pickup' => self::STATUS_READY_FOR_PICKUP,
        'Completed' => self::STATUS_READY_FOR_PICKUP,
        self::STATUS_RELEASED => self::STATUS_RELEASED,
        self::STATUS_CANCELLED => self::STATUS_CANCELLED,
        self::STATUS_UNREPAIRABLE => self::STATUS_UNREPAIRABLE,
    ];

    public const NEXT_ACTION_LABELS = [
        self::STATUS_RECEIVED => 'Start diagnosing',
        self::STATUS_DIAGNOSING => 'Submit diagnosis & estimate',
        self::STATUS_AWAITING_CUSTOMER_APPROVAL => 'Awaiting customer decision',
        self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT => 'Assign repair technician',
        self::STATUS_ASSIGNED => 'Start repair',
        self::STATUS_IN_PROGRESS => 'Move to Quality Checking',
        self::STATUS_ON_HOLD => 'Resume repair',
        self::STATUS_AWAITING_PARTS => 'Resume repair',
        self::STATUS_QUALITY_CHECK => 'Mark Ready for Pickup',
    ];

    public const CHIP_CLASSES = [
        self::STATUS_RECEIVED => 'chip rc',
        self::STATUS_DIAGNOSING => 'chip dg',
        self::STATUS_AWAITING_CUSTOMER_APPROVAL => 'chip wp',
        self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT => 'chip wp',
        self::STATUS_ASSIGNED => 'chip ur',
        self::STATUS_IN_PROGRESS => 'chip ur',
        self::STATUS_ON_HOLD => 'chip wp',
        self::STATUS_AWAITING_PARTS => 'chip wp',
        self::STATUS_QUALITY_CHECK => 'chip ts',
        self::STATUS_READY_FOR_PICKUP => 'chip rd',
        self::STATUS_RELEASED => 'chip cp',
        self::STATUS_ESTIMATE_DECLINED => 'chip dc',
        self::STATUS_CANCELLED => 'chip dc',
        self::STATUS_UNREPAIRABLE => 'chip dc',
    ];

    public const PORTAL_LABELS = [
        self::STATUS_RECEIVED => 'Device Received',
        self::STATUS_DIAGNOSING => 'Under Diagnosis',
        self::STATUS_AWAITING_CUSTOMER_APPROVAL => 'Estimate Ready for Your Approval',
        self::STATUS_ESTIMATE_DECLINED => 'Estimate Declined',
        self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT => 'Approved — Assigning Repair Technician',
        self::STATUS_ASSIGNED => 'Technician Assigned',
        self::STATUS_IN_PROGRESS => 'Repair in Progress',
        self::STATUS_ON_HOLD => 'Repair on Hold',
        self::STATUS_AWAITING_PARTS => 'Repair on Hold (Waiting for Parts)',
        self::STATUS_QUALITY_CHECK => 'Quality Checking',
        self::STATUS_READY_FOR_PICKUP => 'Ready for Pickup',
        self::STATUS_RELEASED => 'Released to Customer',
        self::STATUS_CANCELLED => 'Repair Cancelled',
        self::STATUS_UNREPAIRABLE => 'Unrepairable',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'agreed_estimate' => 'decimal:2',
            'estimate_agreed' => 'boolean',
            'approved_amount' => 'decimal:2',
            'approved_quotation_version' => 'integer',
            'due_date' => 'date',
            'diagnosed_at' => 'datetime',
            'completed_at' => 'datetime',
            'quality_checked_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'powers_on' => 'boolean',
            'accessories_received' => 'boolean',
            'sim_sd_removed' => 'boolean',
            'backup_offered' => 'boolean',
            'inspection_results' => 'array',
            'labor_cost' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'discount' => 'decimal:2',
            'released_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'ticket_number';
    }

    /** @return array<string, string> */
    public function deviceInspectionResults(): array
    {
        $results = $this->inspection_results ?? [];

        foreach (self::LEGACY_INSPECTION_DEFAULTS as $field => $default) {
            $answer = $this->getAttribute($field);
            $results[$field] ??= $answer !== null && $answer !== $default
                ? ($answer ? 'yes' : 'no')
                : 'not_checked';
        }

        return $results;
    }

    protected static function booted(): void
    {
        static::updating(function (self $ticket): void {
            if ($ticket->isDirty(['ticket_number', 'repair_order_id']) || ($ticket->repair_order_id && $ticket->isDirty(['customer_id', 'device_id']))) {
                throw new \LogicException('Repair job identity cannot be changed.');
            }
        });
    }

    /** @return BelongsTo<RepairOrder, $this> */
    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    /** @return BelongsTo<RepairOrderRelease, $this> */
    public function orderRelease(): BelongsTo
    {
        return $this->belongsTo(RepairOrderRelease::class, 'repair_order_release_id');
    }

    public function trackingReference(): string
    {
        return $this->repairOrder?->reference_number ?? $this->ticket_number;
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function diagnosedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diagnosed_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_user_id');
    }

    /**
     * @return HasMany<RepairAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(RepairAssignment::class)->orderByDesc('assigned_at')->orderByDesc('id');
    }

    /**
     * @return HasOne<RepairAssignment, $this>
     */
    public function activeAssignment(): HasOne
    {
        return $this->hasOne(RepairAssignment::class)
            ->where('status', RepairAssignment::STATUS_ACTIVE)
            ->latestOfMany('id');
    }

    /**
     * @return HasOne<DeviceRepairHistory, $this>
     */
    public function previousRepairHistory(): HasOne
    {
        return $this->hasOne(DeviceRepairHistory::class);
    }

    /**
     * @return HasMany<RepairQuotation, $this>
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(RepairQuotation::class)->orderByDesc('version');
    }

    /**
     * @return HasOne<RepairQuotation, $this>
     */
    public function latestQuotation(): HasOne
    {
        return $this->hasOne(RepairQuotation::class)->latestOfMany('version');
    }

    /**
     * @return HasOne<RepairQuotation, $this>
     */
    public function approvedQuotation(): HasOne
    {
        return $this->hasOne(RepairQuotation::class)
            ->where('approval_status', 'Approved')
            ->latestOfMany('version');
    }

    /**
     * @return HasMany<RepairTicketPart, $this>
     */
    public function partsUsed(): HasMany
    {
        return $this->hasMany(RepairTicketPart::class);
    }

    /**
     * @return HasMany<RepairTicketPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(RepairTicketPhoto::class);
    }

    /**
     * @return HasMany<RepairTicketLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(RepairTicketLog::class)->latest();
    }

    /**
     * @return HasMany<CustomerMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(CustomerMessage::class)->oldest();
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * @return HasOne<Warranty, $this>
     */
    public function warranty(): HasOne
    {
        return $this->hasOne(Warranty::class);
    }

    /**
     * @return HasMany<RepairTicketDevice, $this>
     */
    public function ticketDevices(): HasMany
    {
        return $this->hasMany(RepairTicketDevice::class)->orderBy('id');
    }

    /**
     * @return HasOne<Inquiry, $this>
     */
    public function inquiry(): HasOne
    {
        return $this->hasOne(Inquiry::class, 'converted_repair_id');
    }

    /**
     * @return HasOne<CustomerReview, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(CustomerReview::class);
    }

    public function acceptsQuotedPart(Part $part): bool
    {
        if (blank($part->compatible_model)) {
            return true;
        }

        $this->loadMissing(['device', 'ticketDevices.device']);

        return $part->matchesDeviceModel($this->device?->brand_model)
            || $this->ticketDevices->contains(fn (RepairTicketDevice $device): bool => $part->matchesDeviceModel($device->device?->brand_model));
    }

    public function deviceSummaryLabel(): string
    {
        $items = $this->relationLoaded('ticketDevices')
            ? $this->ticketDevices
            : $this->ticketDevices()->with('device')->get();

        if ($items->count() > 1) {
            $first = $items->first()?->device?->brand_model ?? $this->device?->brand_model ?? 'Device';

            return $first.' (+'.($items->count() - 1).' more)';
        }

        return $this->device?->brand_model ?? ($items->first()?->device?->brand_model ?? 'Device');
    }

    public function syncOverallStatusFromDevices(): string
    {
        $devices = $this->ticketDevices()->get();
        if ($devices->isEmpty()) {
            return $this->status;
        }

        $statuses = $devices->map(static fn (RepairTicketDevice $device): string => self::canonicalStatus($device->status))->all();
        $active = array_values(array_filter($statuses, static fn (string $s): bool => $s !== self::STATUS_CANCELLED && $s !== self::STATUS_ESTIMATE_DECLINED));

        if ($active === []) {
            $next = in_array(self::STATUS_ESTIMATE_DECLINED, $statuses, true)
                ? self::STATUS_ESTIMATE_DECLINED
                : self::STATUS_CANCELLED;
        } elseif (collect($active)->every(static fn (string $s): bool => $s === self::STATUS_RELEASED)) {
            $next = self::STATUS_RELEASED;
        } elseif (collect($active)->every(static fn (string $s): bool => in_array($s, [self::STATUS_READY_FOR_PICKUP, self::STATUS_RELEASED], true))) {
            $next = self::STATUS_READY_FOR_PICKUP;
        } elseif (in_array(self::STATUS_IN_PROGRESS, $active, true)) {
            $next = self::STATUS_IN_PROGRESS;
        } elseif (in_array(self::STATUS_ON_HOLD, $active, true)) {
            $next = self::STATUS_ON_HOLD;
        } elseif (in_array(self::STATUS_AWAITING_PARTS, $active, true)) {
            $next = self::STATUS_AWAITING_PARTS;
        } elseif (in_array(self::STATUS_QUALITY_CHECK, $active, true)) {
            $next = self::STATUS_QUALITY_CHECK;
        } elseif (in_array(self::STATUS_ASSIGNED, $active, true)) {
            $next = self::STATUS_ASSIGNED;
        } elseif (in_array(self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT, $active, true)) {
            $next = self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT;
        } elseif (in_array(self::STATUS_AWAITING_CUSTOMER_APPROVAL, $active, true)) {
            $next = self::STATUS_AWAITING_CUSTOMER_APPROVAL;
        } elseif (in_array(self::STATUS_DIAGNOSING, $active, true)) {
            $next = self::STATUS_DIAGNOSING;
        } else {
            $next = self::STATUS_RECEIVED;
        }

        if ($next !== $this->status) {
            $updates = ['status' => $next];
            if ($next === self::STATUS_READY_FOR_PICKUP && $this->completed_at === null) {
                $updates['completed_at'] = now();
            }
            $this->update($updates);
        }

        return $next;
    }

    public function hasApprovedQuotation(): bool
    {
        return $this->quotation_status === 'Approved';
    }

    public function hasPendingRevision(): bool
    {
        if ($this->relationLoaded('latestQuotation')) {
            return $this->latestQuotation?->isPending() ?? false;
        }

        if ($this->relationLoaded('quotations')) {
            $latest = $this->quotations->sortByDesc('version')->first();

            return $latest !== null && $latest->isPending();
        }

        return $this->latestQuotation?->isPending() ?? false;
    }

    public function isReadyForPickup(): bool
    {
        return self::canonicalStatus($this->status) === self::STATUS_READY_FOR_PICKUP;
    }

    public function isFixed(): bool
    {
        return $this->isReadyForPickup() || $this->status === self::STATUS_RELEASED;
    }

    public function isEligibleForReview(): bool
    {
        return $this->status === self::STATUS_RELEASED && $this->hasResolvedCustody();
    }

    public function hasResolvedCustody(): bool
    {
        if (str_starts_with($this->ticket_number, 'JOB-')) {
            return $this->repair_order_release_id !== null && $this->released_at !== null;
        }

        return $this->released_at !== null || $this->status === self::STATUS_RELEASED;
    }

    public function isDeclined(): bool
    {
        return self::canonicalStatus($this->status) === self::STATUS_ESTIMATE_DECLINED
            || $this->quotation_status === 'Declined';
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isReturnOutcome(): bool
    {
        return in_array($this->status, self::RETURN_STATUSES, true);
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_RELEASED || $this->isReturnOutcome();
    }

    public function isRepairOverdue(): bool
    {
        return $this->due_date !== null && $this->due_date->lt(today())
            && ! in_array($this->status, self::statusesOutsideActiveRepairWork(), true);
    }

    /** @return list<string> */
    public static function statusesOutsideActiveRepairWork(): array
    {
        return [self::STATUS_RELEASED, ...self::RETURN_STATUSES, ...self::storedStatusesFor(self::STATUS_READY_FOR_PICKUP)];
    }

    /**
     * @param  Builder<RepairTicket>  $query
     * @return Builder<RepairTicket>
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('due_date', '<', today()->toDateString())
            ->whereNotIn('status', self::statusesOutsideActiveRepairWork());
    }

    /**
     * @param  Builder<RepairTicket>  $query
     * @return Builder<RepairTicket>
     */
    public function scopeIntakeQueueFor(Builder $query, User $user): Builder
    {
        return $query->where(static function (Builder $queue) use ($user): void {
            $queue->whereNull('technician_id')
                ->orWhere('received_by_user_id', $user->id)
                ->orWhere('diagnosed_by_user_id', $user->id);
        })->whereIn('status', self::storedStatusesFor(...self::INTAKE_STATUSES));
    }

    /**
     * @param  Builder<RepairTicket>  $query
     * @return Builder<RepairTicket>
     */
    public function scopeAwaitingTechnicianAssignment(Builder $query): Builder
    {
        return $query->where('quotation_status', 'Approved')
            ->whereNull('technician_id')
            ->whereDoesntHave('latestQuotation', static fn (Builder $quotation): Builder => $quotation->where('approval_status', 'Pending'))
            ->whereNotIn('status', [self::STATUS_RELEASED, ...self::RETURN_STATUSES]);
    }

    public function trackingStatus(): string
    {
        $status = self::canonicalStatus($this->status);

        return match (true) {
            $status === self::STATUS_RELEASED && $this->hasResolvedCustody() => self::STATUS_RELEASED,
            in_array($status, [self::STATUS_READY_FOR_PICKUP, self::STATUS_RELEASED], true) && $this->invoice?->isPaid() => self::TRACKING_PAYMENT_SETTLED,
            $status === self::STATUS_RELEASED => self::STATUS_READY_FOR_PICKUP,
            default => $status,
        };
    }

    /** @return array<string, ?Carbon> */
    public function trackingDates(): array
    {
        $current = $this->trackingStatus();
        $dates = [];
        foreach ($this->logs->sortBy('id') as $log) {
            if ($log->new_status === null || $log->created_at === null) {
                continue;
            }

            $status = self::canonicalStatus($log->new_status);
            if ($log->previous_status !== null && self::canonicalStatus($log->previous_status) === $status) {
                continue;
            }
            if ($status === $current || ! isset($dates[$status])) {
                $dates[$status] = $log->created_at;
            }
        }

        $dates[self::STATUS_RECEIVED] = $this->created_at;
        $dates[self::STATUS_DIAGNOSING] ??= $this->diagnosed_at;
        $dates[self::STATUS_READY_FOR_PICKUP] ??= $this->quality_checked_at ?? $this->completed_at;
        $dates[self::TRACKING_PAYMENT_SETTLED] = $this->invoice?->isPaid() ? $this->invoice->paid_at : null;
        $dates[self::STATUS_RELEASED] = $this->hasResolvedCustody() ? ($this->released_at ?? $dates[self::STATUS_RELEASED] ?? null) : null;

        return $dates;
    }

    /** @return list<array{label: string, state: string, date: ?Carbon}> */
    public function workspaceProgress(): array
    {
        $current = $this->trackingStatus();
        $dates = $this->trackingDates();
        $steps = [];
        foreach (self::TRACKING_STAGES as $status => $label) {
            $date = $dates[$status] ?? null;
            $state = match (true) {
                $status === $current => 'current',
                $date !== null, $status === self::TRACKING_PAYMENT_SETTLED && $this->invoice?->isPaid() => 'recorded',
                $status === self::STATUS_AWAITING_PARTS => 'optional',
                default => 'unrecorded',
            };
            $steps[] = ['label' => $label, 'state' => $state, 'date' => $date];
        }

        return $steps;
    }

    public function hasUninstalledQuotedParts(): bool
    {
        $installed = $this->partsUsed->keyBy('part_id');

        return collect($this->approvedQuotation?->estimated_parts)->contains(
            fn (array $part): bool => ($installed->get($part['part_id'])?->quantity ?? 0) < (int) $part['quantity'],
        );
    }

    public function canTransitionTo(string $newStatus): bool
    {
        $allowed = self::STATUS_TRANSITIONS[$this->status] ?? self::STATUS_TRANSITIONS[self::canonicalStatus($this->status)] ?? [];

        return in_array($newStatus, $allowed, true);
    }

    public function canReturnToCustomer(): bool
    {
        return $this->isReturnOutcome() && $this->released_at === null;
    }

    public function scopeAtPickupCounter(Builder $query): Builder
    {
        return $query->whereNull('released_at')
            ->whereIn('status', self::storedStatusesFor(self::STATUS_READY_FOR_PICKUP))
            ->where('quotation_status', 'Approved')
            ->where(fn (Builder $ready) => $ready->whereNotNull('quality_checked_at')->orWhere('ticket_number', 'not like', 'JOB-%'))
            ->whereDoesntHave('latestQuotation', fn (Builder $quote) => $quote->where('approval_status', 'Pending'))
            ->whereHas('invoice');
    }

    public function isEligibleForPayment(): bool
    {
        return $this->isReadyForPickup()
            && $this->released_at === null
            && ($this->quality_checked_at !== null || ! str_starts_with($this->ticket_number, 'JOB-'))
            && $this->hasApprovedQuotation()
            && ! $this->hasPendingRevision()
            && ! ($this->invoice?->isPaid() ?? false);
    }

    public function isEligibleForRelease(): bool
    {
        return $this->isReadyForPickup()
            && $this->released_at === null
            && ($this->quality_checked_at !== null || ! str_starts_with($this->ticket_number, 'JOB-'))
            && $this->hasApprovedQuotation()
            && ! $this->hasPendingRevision()
            && ($this->invoice?->isPaid() ?? false);
    }

    public function statusForDevice(RepairTicketDevice $device): string
    {
        return self::canonicalStatus($this->isClosed() ? $this->status : $device->status);
    }

    public function statusGroup(): string
    {
        return self::groupForStatus($this->status);
    }

    public static function canonicalStatus(string $status): string
    {
        return self::GROUP_MAP[$status] ?? $status;
    }

    public static function groupForStatus(string $status): string
    {
        $canonical = self::canonicalStatus($status);

        return $canonical === self::STATUS_AWAITING_PARTS ? self::STATUS_ON_HOLD : $canonical;
    }

    /** @return list<string> */
    public static function storedStatusesFor(string ...$statuses): array
    {
        return array_keys(array_intersect(self::GROUP_MAP, $statuses));
    }

    public function chipClass(): string
    {
        return self::CHIP_CLASSES[self::canonicalStatus($this->status)] ?? 'chip rc';
    }

    public function portalStatusLabel(): string
    {
        return self::customerLabelForStatus($this->status);
    }

    public static function customerLabelForStatus(string $status): string
    {
        return self::PORTAL_LABELS[self::canonicalStatus($status)] ?? $status;
    }

    public function customerStageLabel(): string
    {
        if ($this->isReturnOutcome()) {
            return $this->released_at ? 'Device Returned' : 'Available for Return';
        }

        return $this->portalStatusLabel();
    }

    public function customerStageHint(): string
    {
        if ($this->isReturnOutcome()) {
            return $this->released_at ? 'The shop has returned your device.' : 'Visit the counter to collect your device.';
        }

        return match (self::canonicalStatus($this->status)) {
            self::STATUS_RECEIVED => 'Your device is queued for inspection.',
            self::STATUS_DIAGNOSING => 'A technician is inspecting your device to prepare an estimate.',
            self::STATUS_AWAITING_CUSTOMER_APPROVAL => 'Review the itemized estimate and choose whether to approve it.',
            self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT => 'The shop is assigning a technician to your approved repair.',
            self::STATUS_ASSIGNED => 'Your technician will begin the repair.',
            self::STATUS_ON_HOLD => 'The shop will update you when work resumes.',
            self::STATUS_AWAITING_PARTS => 'Work will resume when the required parts arrive.',
            self::STATUS_IN_PROGRESS => 'Your technician is working on the repair.',
            self::STATUS_QUALITY_CHECK => 'Your technician is testing the repair before pickup.',
            self::STATUS_READY_FOR_PICKUP => 'Collect your device at the shop counter.',
            self::STATUS_RELEASED => 'The shop has handed over your device.',
            default => 'Check the repair timeline for the latest update.',
        };
    }

    public function staffStatusLabel(): string
    {
        return self::workflowStepLabel($this->status);
    }

    public static function workflowStepLabel(string $status): string
    {
        return $status === self::STATUS_QUALITY_CHECK ? self::PORTAL_LABELS[$status] : self::canonicalStatus($status);
    }

    public function quotationChipClass(): string
    {
        return match ($this->quotation_status) {
            'Approved' => 'chip rd',
            'Declined' => 'chip dc',
            default => 'chip wp',
        };
    }

    /**
     * Return a concise, role-agnostic description of what must happen next for this ticket.
     *
     * @return array{label: string, tone: string}
     */
    public function nextStepInfo(): array
    {
        if ($this->isCancelled()) {
            return ['label' => 'Repair cancelled', 'tone' => 'danger'];
        }

        if ($this->isDeclined()) {
            return ['label' => 'Return device (estimate declined)', 'tone' => 'danger'];
        }

        if ($this->status === self::STATUS_RELEASED) {
            return ['label' => 'Completed & released', 'tone' => 'muted'];
        }

        if ($this->isReadyForPickup()) {
            if ($this->invoice?->isPaid()) {
                return ['label' => 'Cashier: release device', 'tone' => 'success'];
            }

            return ['label' => 'Cashier: collect payment', 'tone' => 'success'];
        }

        if ($this->hasPendingRevision()) {
            return ['label' => 'Awaiting customer decision', 'tone' => 'warn'];
        }

        if (! $this->hasApprovedQuotation()) {
            if (self::canonicalStatus($this->status) === self::STATUS_AWAITING_CUSTOMER_APPROVAL) {
                return ['label' => 'Awaiting customer approval', 'tone' => 'warn'];
            }

            if (empty($this->findings) && empty($this->recommended_repair)) {
                return ['label' => 'Technician: diagnose device', 'tone' => 'warn'];
            }

            return ['label' => 'Technician: submit estimate', 'tone' => 'warn'];
        }

        if ($this->technician_id === null || $this->status === self::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT) {
            return ['label' => 'Manager: assign technician', 'tone' => 'warn'];
        }

        if ($this->status === self::STATUS_ASSIGNED) {
            return ['label' => 'Assigned tech: start repair', 'tone' => 'info'];
        }

        if ($this->statusGroup() === self::STATUS_ON_HOLD) {
            return ['label' => 'On hold — resume when ready', 'tone' => 'warn'];
        }

        return ['label' => 'Complete repair & record summary', 'tone' => 'info'];
    }

    public function nextStatus(): ?string
    {
        return match (self::canonicalStatus($this->status)) {
            self::STATUS_RECEIVED => self::STATUS_DIAGNOSING,
            self::STATUS_ASSIGNED, self::STATUS_ON_HOLD, self::STATUS_AWAITING_PARTS => self::STATUS_IN_PROGRESS,
            self::STATUS_IN_PROGRESS => self::STATUS_QUALITY_CHECK,
            self::STATUS_QUALITY_CHECK => self::STATUS_READY_FOR_PICKUP,
            default => null,
        };
    }

    public function nextActionLabel(): ?string
    {
        return self::NEXT_ACTION_LABELS[self::canonicalStatus($this->status)] ?? null;
    }

    public function partsCost(): float
    {
        return (float) $this->partsUsed->sum(fn (RepairTicketPart $part): float => $part->lineTotal());
    }

    public function subtotalCost(): float
    {
        return $this->partsCost() + (float) $this->labor_cost + (float) $this->service_fee;
    }

    public function totalCost(): float
    {
        return max(0.0, $this->subtotalCost() - (float) $this->discount);
    }

    public function formattedDue(): string
    {
        if ($this->due_label) {
            return $this->due_label;
        }

        if ($this->due_date) {
            if ($this->due_date->isToday()) {
                return 'Today';
            }

            return $this->due_date->format('M j');
        }

        return '-';
    }

    /**
     * @return list<string>
     */
    public function suggestedFaults(): array
    {
        $haystack = mb_strtolower($this->problem_description.' '.($this->findings ?? ''));
        $rules = [
            '/\b(crack|cracked|display|screen|lcd|touch|glass)\b/' => 'Display or digitizer damage',
            '/\b(battery|drain|swollen|power|boot)\b/' => 'Battery wear or failing power',
            '/\b(charge|charging|port|usb)\b/' => 'Charging port fault',
            '/\b(water|liquid|wet|spill)\b/' => 'Liquid damage, check for corrosion',
            '/\b(slow|storage|ssd|disk|freeze|freezing)\b/' => 'Storage or software slowdown',
        ];

        $suggestions = [];
        foreach ($rules as $pattern => $label) {
            if (preg_match($pattern, $haystack) === 1) {
                $suggestions[] = $label;
            }
        }

        return $suggestions;
    }
}
