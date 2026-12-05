<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'repair_ticket_id',
    'version',
    'created_by_user_id',
    'identified_problem',
    'recommended_repair',
    'parts_summary',
    'estimated_parts',
    'diagnosis_notes',
    'parts_cost',
    'labor_cost',
    'service_fee',
    'discount',
    'estimated_total',
    'revision_reason',
    'approval_status',
    'decided_at',
    'decision_method',
    'recorded_by_user_id',
    'decision_notes',
])]
class RepairQuotation extends Model
{
    public const STATUSES = ['Pending', 'Approved', 'Declined'];

    public const STAFF_APPROVAL_METHODS = ['In person', 'Phone', 'Message'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'estimated_parts' => 'array',
            'parts_cost' => 'decimal:2',
            'labor_cost' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'discount' => 'decimal:2',
            'estimated_total' => 'decimal:2',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RepairTicket, $this>
     */
    public function repairTicket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function isPending(): bool
    {
        return $this->approval_status === 'Pending';
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'Approved';
    }

    public function isDeclined(): bool
    {
        return $this->approval_status === 'Declined';
    }
}
