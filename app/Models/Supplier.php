<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'contact_number', 'parts_supplied'])]
class Supplier extends Model
{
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
