<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['repair_ticket_id', 'device_id', 'customer_id', 'parts_covered', 'duration_days', 'starts_at', 'expires_at'])]
class Warranty extends Model
{
    public const DEFAULT_DURATION_DAYS = 7;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_days' => 'integer',
            'starts_at' => 'date',
            'expires_at' => 'date',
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

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<WarrantyClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(WarrantyClaim::class)->latest('id');
    }

    public function durationDays(): int
    {
        if ($this->duration_days !== null && $this->duration_days > 0) {
            return (int) $this->duration_days;
        }

        if ($this->starts_at !== null && $this->expires_at !== null) {
            $diff = (int) $this->starts_at->startOfDay()->diffInDays($this->expires_at->startOfDay(), false);

            return max(1, $diff);
        }

        return self::DEFAULT_DURATION_DAYS;
    }

    /**
     * Calendar days remaining as of the given date (inclusive of the expiration date).
     * Returns >= 0 while Active, and < 0 once Expired.
     */
    public function daysRemaining(?Carbon $asOf = null): int
    {
        $reference = ($asOf ?? now())->copy()->startOfDay();

        return (int) $reference->diffInDays($this->expires_at->copy()->startOfDay(), false);
    }

    public function isActive(?Carbon $asOf = null): bool
    {
        return $this->daysRemaining($asOf) >= 0;
    }

    public function statusLabel(?Carbon $asOf = null): string
    {
        return $this->isActive($asOf) ? 'Active' : 'Expired';
    }

    public function remainingDaysLabel(?Carbon $asOf = null): string
    {
        $days = $this->daysRemaining($asOf);
        if ($days < 0) {
            return 'Expired';
        }

        if ($days === 0) {
            return 'Expires today';
        }

        return $days.' '.($days === 1 ? 'day' : 'days');
    }

    public function coverageProgressPercent(?Carbon $asOf = null): int
    {
        $days = $this->daysRemaining($asOf);
        if ($days < 0) {
            return 0;
        }

        $total = max(1, $this->durationDays());

        return (int) min(100, max(0, round(($days / $total) * 100)));
    }

    public function chipClass(?Carbon $asOf = null): string
    {
        return $this->isActive($asOf) ? 'chip rd' : 'chip dc';
    }
}
