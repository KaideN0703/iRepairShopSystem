<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'part_id',
    'old_cost_price',
    'new_cost_price',
    'old_markup_percent',
    'new_markup_percent',
    'old_unit_price',
    'new_unit_price',
    'is_manual_override',
    'source',
    'reason',
    'changed_by',
])]
class PartPriceHistory extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_cost_price' => 'decimal:2',
            'new_cost_price' => 'decimal:2',
            'old_markup_percent' => 'decimal:2',
            'new_markup_percent' => 'decimal:2',
            'old_unit_price' => 'decimal:2',
            'new_unit_price' => 'decimal:2',
            'is_manual_override' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Part, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
