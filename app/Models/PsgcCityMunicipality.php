<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'psgc_code',
    'name',
    'official_name',
    'classification',
    'is_independent',
    'zip_code',
    'region_id',
    'province_id',
])]
class PsgcCityMunicipality extends Model
{
    protected $table = 'psgc_cities_municipalities';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_independent' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PsgcRegion, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(PsgcRegion::class, 'region_id');
    }

    /**
     * @return BelongsTo<PsgcProvince, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(PsgcProvince::class, 'province_id');
    }

    /**
     * @return HasMany<PsgcBarangay, $this>
     */
    public function barangays(): HasMany
    {
        return $this->hasMany(PsgcBarangay::class, 'city_municipality_id');
    }
}
