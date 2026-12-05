<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'repair_ticket_id',
    'device_id',
    'problem_description',
    'physical_condition',
    'status',
    'findings',
    'recommended_repair',
    'work_performed',
    'estimated_cost',
    'completed_at',
])]
class RepairTicketDevice extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estimated_cost' => 'decimal:2',
            'completed_at' => 'datetime',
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
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function chipClass(): string
    {
        return RepairTicket::CHIP_CLASSES[RepairTicket::canonicalStatus($this->status)] ?? 'chip rc';
    }

    public function staffStatusLabel(): string
    {
        return RepairTicket::workflowStepLabel($this->status);
    }

    public function statusGroup(): string
    {
        return RepairTicket::groupForStatus($this->status);
    }
}
