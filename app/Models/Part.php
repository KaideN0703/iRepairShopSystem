<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'barcode',
    'name',
    'category',
    'compatible_model',
    'bin_location',
    'supplier_id',
    'supplier_name',
    'cost_price',
    'markup_percent',
    'unit_price',
    'is_price_overridden',
    'price_override_reason',
    'stock_quantity',
    'reorder_level',
    'reorder_requested',
])]
class Part extends Model
{
    use HasFactory, SoftDeletes;

    public const CATEGORY_BATTERY = 'Battery';

    public const CATEGORY_LCD = 'LCD';

    public const CATEGORY_CHARGING_PORT = 'Charging Port';

    public const CATEGORY_BACK_GLASS = 'Back Glass / Housing';

    public const CATEGORY_CAMERA = 'Camera';

    public const CATEGORY_FLEX_CABLE = 'Flex Cable';

    public const CATEGORY_SPEAKER_MIC = 'Speaker / Mic';

    public const CATEGORY_BOARD_IC = 'Board / IC';

    public const CATEGORY_CONSUMABLE = 'Consumable';

    public const CATEGORY_OTHER = 'Other';

    public const DEFAULT_MARKUP_PERCENT = 10.0;

    /** @var array<int, string> */
    public const CATEGORIES = [
        self::CATEGORY_BATTERY,
        self::CATEGORY_LCD,
        self::CATEGORY_CHARGING_PORT,
        self::CATEGORY_BACK_GLASS,
        self::CATEGORY_CAMERA,
        self::CATEGORY_FLEX_CABLE,
        self::CATEGORY_SPEAKER_MIC,
        self::CATEGORY_BOARD_IC,
        self::CATEGORY_CONSUMABLE,
        self::CATEGORY_OTHER,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'markup_percent' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'is_price_overridden' => 'boolean',
            'stock_quantity' => 'integer',
            'reorder_level' => 'integer',
            'reorder_requested' => 'boolean',
        ];
    }

    public static function defaultMarkupPercent(): float
    {
        $configured = ShopSetting::getValue('default_part_markup_percent', self::DEFAULT_MARKUP_PERCENT);

        return max(0.0, (float) $configured);
    }

    public function matchesDeviceModel(?string $model): bool
    {
        $normalize = static fn (string $name): string => preg_replace('/[^\pL\pN]+/u', '', mb_strtolower($name)) ?? '';
        $device = $normalize((string) $model);
        $models = preg_split('/[,;|\r\n]+/u', (string) $this->compatible_model) ?: [];

        return $device !== '' && in_array($device, array_map($normalize, $models), true);
    }

    public static function calculateSellingPrice(float $costPrice, float $markupPercent): float
    {
        return round(max(0.0, $costPrice) * (1 + (max(0.0, $markupPercent) / 100)), 2);
    }

    public function effectiveMarkupPercent(): float
    {
        return $this->markup_percent !== null
            ? max(0.0, (float) $this->markup_percent)
            : self::defaultMarkupPercent();
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<PartPriceHistory, $this>
     */
    public function priceHistories(): HasMany
    {
        return $this->hasMany(PartPriceHistory::class)->latest('id');
    }

    public static function findByScanCode(string $rawCode): ?self
    {
        $normalized = trim($rawCode);
        if ($normalized === '') {
            return null;
        }

        if (str_starts_with(strtoupper($normalized), 'PART:')) {
            $normalized = trim(substr($normalized, 5));
        }

        $upper = mb_strtoupper($normalized);

        return self::query()
            ->whereRaw('UPPER(code) = ?', [$upper])
            ->orWhereRaw('UPPER(barcode) = ?', [$upper])
            ->first();
    }

    public function categoryChipClass(): string
    {
        return $this->category === self::CATEGORY_BATTERY
            ? 'chip dg'
            : 'chip ur';
    }

    public function primaryBarcodeValue(): string
    {
        return $this->barcode ?: $this->code;
    }

    public function isLowStock(): bool
    {
        return $this->stock_quantity <= $this->reorder_level;
    }

    /**
     * @param  Builder<Part>  $query
     * @return Builder<Part>
     */
    public function scopeAtReorderLevel(Builder $query): Builder
    {
        return $query->whereColumn('stock_quantity', '<=', 'reorder_level');
    }

    public function statusLabel(): string
    {
        if ($this->stock_quantity === 0) {
            return 'Out of stock';
        }

        if ($this->stock_quantity <= $this->reorder_level) {
            return 'Low';
        }

        return 'In stock';
    }

    public function chipClass(): string
    {
        if ($this->stock_quantity === 0) {
            return 'chip wp';
        }

        if ($this->stock_quantity <= $this->reorder_level) {
            return 'chip dg';
        }

        return 'chip rd';
    }

    public function inventoryValue(): float
    {
        return $this->retailInventoryValue();
    }

    public function retailInventoryValue(): float
    {
        return round((float) $this->unit_price * $this->stock_quantity, 2);
    }

    public function costInventoryValue(): float
    {
        return round((float) $this->cost_price * $this->stock_quantity, 2);
    }

    public function profitMarginPercent(): float
    {
        $sell = (float) $this->unit_price;
        if ($sell <= 0) {
            return 0.0;
        }

        return round((($sell - (float) $this->cost_price) / $sell) * 100, 2);
    }
}
