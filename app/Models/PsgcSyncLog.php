<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'dataset_version',
    'source',
    'regions_count',
    'provinces_count',
    'cities_municipalities_count',
    'barangays_count',
    'imported_at',
    'notes',
])]
class PsgcSyncLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'imported_at' => 'datetime',
        ];
    }
}
