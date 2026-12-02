<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['repair_ticket_id', 'customer_id', 'parts_covered', 'starts_at', 'expires_at'])]
class Warranty extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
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
        return $this->hasMany(WarrantyClaim::class);
    }

    public function daysRemaining(): int
    {
        return (int) now()->startOfDay()->diffInDays($this->expires_at->startOfDay(), false);
    }

    public function isActive(): bool
    {
        return $this->daysRemaining() > 0;
    }

    public function statusLabel(): string
    {
        $days = $this->daysRemaining();
        if ($days <= 0) {
            return 'Expired';
        }

        if ($days <= 30) {
            return 'Expiring soon';
        }

        return 'Active';
    }

    public function chipClass(): string
    {
        $status = $this->statusLabel();
        if ($status === 'Expired') {
            return 'chip wp';
        }

        if ($status === 'Expiring soon') {
            return 'chip dg';
        }

        return 'chip rd';
    }
}
