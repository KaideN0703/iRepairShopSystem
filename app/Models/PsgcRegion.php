<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['psgc_code', 'name', 'short_name', 'region_code_label', 'search_keywords'])]
class PsgcRegion extends Model
{
    /**
     * @return HasMany<PsgcProvince, $this>
     */
    public function provinces(): HasMany
    {
        return $this->hasMany(PsgcProvince::class, 'region_id');
    }

    /**
     * @return HasMany<PsgcCityMunicipality, $this>
     */
    public function citiesMunicipalities(): HasMany
    {
        return $this->hasMany(PsgcCityMunicipality::class, 'region_id');
    }

    public function displayLabel(): string
    {
        return $this->short_name ?: $this->name;
    }
}
