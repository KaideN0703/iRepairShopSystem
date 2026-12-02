<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['psgc_code', 'name', 'region_id'])]
class PsgcProvince extends Model
{
    /**
     * @return BelongsTo<PsgcRegion, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(PsgcRegion::class, 'region_id');
    }

    /**
     * @return HasMany<PsgcCityMunicipality, $this>
     */
    public function citiesMunicipalities(): HasMany
    {
        return $this->hasMany(PsgcCityMunicipality::class, 'province_id');
    }
}
