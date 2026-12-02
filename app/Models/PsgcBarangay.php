<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['psgc_code', 'name', 'city_municipality_id'])]
class PsgcBarangay extends Model
{
    /**
     * @return BelongsTo<PsgcCityMunicipality, $this>
     */
    public function cityMunicipality(): BelongsTo
    {
        return $this->belongsTo(PsgcCityMunicipality::class, 'city_municipality_id');
    }
}
