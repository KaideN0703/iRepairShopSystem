<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'contact_number', 'parts_supplied'])]
class Supplier extends Model
{
    /**
     * Find a supplier by name, ignoring case and surrounding spaces, so "Metrotech parts ph"
     * and "MetroTech Parts PH" resolve to the same record. Compared in PHP because SQLite's
     * LOWER() only folds ASCII letters (names such as "PEÑA Parts" must still match).
     */
    public static function findByName(string $name): ?self
    {
        $normalizedName = self::normalizeName($name);
        if ($normalizedName === '') {
            return null;
        }

        return self::query()
            ->orderBy('id')
            ->get()
            ->first(static fn (self $candidate): bool => self::normalizeName($candidate->name) === $normalizedName);
    }

    private static function normalizeName(string $name): string
    {
        return mb_convert_case(trim($name), MB_CASE_FOLD);
    }

    /**
     * @return HasMany<Part, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(Part::class);
    }

    /**
     * @return HasMany<SupplierPurchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(SupplierPurchase::class);
    }
}
