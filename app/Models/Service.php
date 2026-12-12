<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name',
    'category',
    'description',
    'estimated_price',
    'price_max',
    'turnaround_text',
    'is_popular',
    'is_active',
    'sort_order',
])]
class Service extends Model
{
    public const CATEGORY_REMOVE = 'Remove';

    public const CATEGORY_REPLACE = 'Replace';

    public const CATEGORY_REPAIR = 'Repair';

    public const CATEGORIES = [
        self::CATEGORY_REMOVE,
        self::CATEGORY_REPLACE,
        self::CATEGORY_REPAIR,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estimated_price' => 'decimal:2',
            'price_max' => 'decimal:2',
            'is_popular' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function priceLabel(): string
    {
        $min = $this->estimated_price !== null ? (float) $this->estimated_price : null;
        $max = $this->price_max !== null ? (float) $this->price_max : null;

        if ($min !== null && $max !== null && abs($max - $min) >= 0.005) {
            return '₱'.self::formatPeso($min).' – ₱'.self::formatPeso($max);
        }

        if ($min !== null) {
            return 'Starts at ₱'.self::formatPeso($min);
        }

        if ($max !== null) {
            return 'Up to ₱'.self::formatPeso($max);
        }

        return 'Price after diagnosis';
    }

    private static function formatPeso(float $amount): string
    {
        if (abs($amount - round($amount)) < 0.005) {
            return number_format($amount, 0);
        }

        return number_format($amount, 2);
    }

    /**
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public static function seedDefaults(): void
    {
        if (static::query()->exists()) {
            return;
        }

        $defaults = [
            // Remove (7)
            ['category' => self::CATEGORY_REMOVE, 'name' => 'Password / Passcode', 'description' => 'Forgotten screen PIN or device passcode recovery', 'is_popular' => true, 'sort_order' => 1],
            ['category' => self::CATEGORY_REMOVE, 'name' => 'Google Account (FRP)', 'description' => 'Android factory-reset verification removal', 'is_popular' => true, 'sort_order' => 2],
            ['category' => self::CATEGORY_REMOVE, 'name' => 'Privacy or Pattern Lock', 'description' => 'App lock, privacy vault, or pattern unlock', 'is_popular' => false, 'sort_order' => 3],
            ['category' => self::CATEGORY_REMOVE, 'name' => 'iPhone / iPad Disabled', 'description' => 'Security lockout and unavailable screen restore', 'is_popular' => false, 'sort_order' => 4],
            ['category' => self::CATEGORY_REMOVE, 'name' => 'Mi Account', 'description' => 'Xiaomi and Redmi device account removal', 'is_popular' => false, 'sort_order' => 5],
            ['category' => self::CATEGORY_REMOVE, 'name' => 'Huawei ID', 'description' => 'Huawei activation and account lock bypass', 'is_popular' => false, 'sort_order' => 6],
            ['category' => self::CATEGORY_REMOVE, 'name' => 'Samsung Phone Lock', 'description' => 'Galaxy lock screen and Samsung account reset', 'is_popular' => false, 'sort_order' => 7],

            // Replace (6)
            ['category' => self::CATEGORY_REPLACE, 'name' => 'Broken LCD', 'description' => 'Shattered glass, dead touch, lines, or blank display', 'is_popular' => true, 'sort_order' => 1],
            ['category' => self::CATEGORY_REPLACE, 'name' => 'Bloated Battery', 'description' => 'Safe removal and fresh battery replacement', 'is_popular' => true, 'sort_order' => 2],
            ['category' => self::CATEGORY_REPLACE, 'name' => 'Tablet / iPad Battery', 'description' => 'High-capacity cell swap for tablets and iPads', 'is_popular' => false, 'sort_order' => 3],
            ['category' => self::CATEGORY_REPLACE, 'name' => 'Charging Pin / Flex', 'description' => 'Loose port, bent pins, or sub-board flex swap', 'is_popular' => false, 'sort_order' => 4],
            ['category' => self::CATEGORY_REPLACE, 'name' => 'No Service', 'description' => 'Baseband, SIM reader, or RF antenna repair', 'is_popular' => false, 'sort_order' => 5],
            ['category' => self::CATEGORY_REPLACE, 'name' => 'No Signal', 'description' => 'Weak cellular reception and coaxial cable swap', 'is_popular' => false, 'sort_order' => 6],

            // Repair (11)
            ['category' => self::CATEGORY_REPAIR, 'name' => 'Charging Issue', 'description' => 'Charging IC, slow charge, or no-power fault', 'is_popular' => true, 'sort_order' => 1],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'Water Damage', 'description' => 'Corrosion cleanup and shorted power rail repair', 'is_popular' => true, 'sort_order' => 2],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'Reprogram / Reformat', 'description' => 'Clean firmware flash and OS restoration', 'is_popular' => false, 'sort_order' => 3],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'Openline', 'description' => 'Carrier network unlock for local and roaming SIMs', 'is_popular' => false, 'sort_order' => 4],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'iCloud Remove / Bypass', 'description' => 'Apple activation lock troubleshooting', 'is_popular' => false, 'sort_order' => 5],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'Pocket Wi-Fi Unlock', 'description' => 'Pocket Wi-Fi and router SIM unlock', 'is_popular' => false, 'sort_order' => 6],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'Speaker Problem', 'description' => 'Distorted audio, silent buzzer, or earpiece fix', 'is_popular' => false, 'sort_order' => 7],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'Wi-Fi / Bluetooth Problem', 'description' => 'Greyed-out toggle and wireless IC reballing', 'is_popular' => false, 'sort_order' => 8],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'Touch Problem', 'description' => 'Ghost touch, dead zones, or touch IC repair', 'is_popular' => false, 'sort_order' => 9],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'No Display / Blackscreen', 'description' => 'Backlight filter, green screen, and display connector', 'is_popular' => false, 'sort_order' => 10],
            ['category' => self::CATEGORY_REPAIR, 'name' => 'Stuck on Logo / Auto Restart', 'description' => 'Bootloop recovery and storage/power diagnostics', 'is_popular' => false, 'sort_order' => 11],
        ];

        foreach ($defaults as $row) {
            static::query()->create(array_merge($row, [
                'estimated_price' => null,
                'is_active' => true,
            ]));
        }
    }
}
