<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'device_id',
    'repair_ticket_id',
    'reported_by_user_id',
    'has_previous_repair',
    'previous_problem',
    'previous_repair_performed',
    'previous_repair_date',
    'previous_repair_provider',
    'is_same_problem',
    'additional_info',
])]
class DeviceRepairHistory extends Model
{
    public const ANSWERS = ['yes', 'no', 'not_sure'];

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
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
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
    }

    public function answerLabel(): string
    {
        return match ($this->has_previous_repair) {
            'yes' => 'Yes',
            'not_sure' => 'Not Sure',
            default => 'No',
        };
    }

    public function sameProblemLabel(): string
    {
        return match ($this->is_same_problem) {
            'yes' => 'Yes — related to previous repair',
            'no' => 'No — different issue',
            'not_sure' => 'Not Sure',
            default => 'Not specified',
        };
    }
}
