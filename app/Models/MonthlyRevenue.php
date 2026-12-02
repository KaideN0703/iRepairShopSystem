<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['year', 'month_number', 'month_short', 'amount'])]
class MonthlyRevenue extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month_number' => 'integer',
            'amount' => 'decimal:2',
        ];
    }
}
