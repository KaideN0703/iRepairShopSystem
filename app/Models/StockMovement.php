<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'part_id',
    'part_name',
    'repair_ticket_id',
    'warranty_claim_id',
    'repair_operation_key',
    'supplier_purchase_id',
    'stock_count_id',
    'ticket_number',
    'type',
    'quantity',
    'balance_before',
    'balance_after',
    'unit_cost',
    'unit_price',
    'supplier_name',
    'reason',
    'notes',
    'user_id',
])]
class StockMovement extends Model
{
    public const TYPE_IN = 'in';

    public const TYPE_MANUAL_IN = 'manual_in';

    public const TYPE_OUT = 'out';

    public const TYPE_USED = 'used';

    public const REPAIR_PART_SCOPES = [
        'quoted' => 'Part specified in estimate',
        'substitute' => 'Substitute part',
        'additional' => 'Additional part',
    ];

    public const TYPE_RETURNED = 'returned';

    public const TYPE_DAMAGED = 'damaged';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_STOCK_COUNT = 'stock_count';

    /** @var array<int, string> */
    public const TYPES = [
        self::TYPE_IN,
        self::TYPE_MANUAL_IN,
        self::TYPE_OUT,
        self::TYPE_USED,
        self::TYPE_RETURNED,
        self::TYPE_DAMAGED,
        self::TYPE_ADJUSTMENT,
        self::TYPE_STOCK_COUNT,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'unit_cost' => 'decimal:2',
            'unit_price' => 'decimal:2',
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
     * @return BelongsTo<RepairTicket, $this>
     */
    public function repairTicket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class);
    }

    /**
     * @return BelongsTo<WarrantyClaim, $this>
     */
    public function warrantyClaim(): BelongsTo
    {
        return $this->belongsTo(WarrantyClaim::class);
    }

    /**
     * @return BelongsTo<SupplierPurchase, $this>
     */
    public function supplierPurchase(): BelongsTo
    {
        return $this->belongsTo(SupplierPurchase::class);
    }

    /**
     * @return BelongsTo<StockCount, $this>
     */
    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_IN => 'Received (Supplier)',
            self::TYPE_MANUAL_IN => 'Manual Stock In',
            self::TYPE_OUT => 'Stock Out',
            self::TYPE_USED => 'Used in Repair',
            self::TYPE_RETURNED => 'Returned to Stock',
            self::TYPE_DAMAGED => 'Damaged / DOA',
            self::TYPE_ADJUSTMENT => 'Stock Adjustment',
            self::TYPE_STOCK_COUNT => 'Physical Stock Count',
            default => ucfirst(str_replace('_', ' ', $this->type)),
        };
    }
}
