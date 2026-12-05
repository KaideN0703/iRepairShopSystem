<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['repair_order_id', 'released_by_user_id', 'recipient', 'notes', 'device_receipt'])]
class RepairOrderRelease extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['device_receipt' => 'array'];
    }

    /** @return BelongsTo<RepairOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class, 'repair_order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_user_id');
    }

    /** @return HasMany<RepairTicket, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(RepairTicket::class)->orderBy('id');
    }

    public function acknowledgmentNumber(): string
    {
        return 'REL-'.$this->id;
    }
}
