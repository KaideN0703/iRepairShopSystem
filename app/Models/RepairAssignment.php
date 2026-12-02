<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'repair_ticket_id',
    'previous_technician_id',
    'assigned_technician_id',
    'assigned_by_user_id',
    'reason',
    'status',
    'assigned_at',
    'ended_at',
])]
class RepairAssignment extends Model
{
    public const STATUS_ACTIVE = 'Active';

    public const STATUS_REASSIGNED = 'Reassigned';

    public const STATUS_COMPLETED = 'Completed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'ended_at' => 'datetime',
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
    public function previousTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_technician_id');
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
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}
