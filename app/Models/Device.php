<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['customer_id', 'type', 'brand_model', 'serial_imei', 'accessories'])]
class Device extends Model
{
    use HasFactory;

    public const TYPES = ['Phone', 'Tablet', 'Laptop', 'Other'];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<RepairTicket, $this>
     */
    public function repairTickets(): HasMany
    {
        return $this->hasMany(RepairTicket::class);
    }

    /**
     * @return HasMany<DeviceRepairHistory, $this>
     */
    public function repairHistories(): HasMany
    {
        return $this->hasMany(DeviceRepairHistory::class)->latest('id');
    }
}
