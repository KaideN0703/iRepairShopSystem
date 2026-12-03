<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['repair_order_id', 'released_by_user_id', 'recipient', 'notes'])]
class RepairOrderRelease extends Model
{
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
