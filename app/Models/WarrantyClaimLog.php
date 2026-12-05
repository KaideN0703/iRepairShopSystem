<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'warranty_claim_id',
    'user_id',
    'actor_name',
    'previous_status',
    'new_status',
    'event_text',
])]
class WarrantyClaimLog extends Model
{
    /**
     * @return BelongsTo<WarrantyClaim, $this>
     */
    public function warrantyClaim(): BelongsTo
    {
        return $this->belongsTo(WarrantyClaim::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
