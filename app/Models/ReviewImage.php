<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_review_id',
    'image_path',
    'sort_order',
])]
class ReviewImage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CustomerReview, $this>
     */
    public function review(): BelongsTo
    {
        return $this->belongsTo(CustomerReview::class, 'customer_review_id');
    }

    public function url(?string $portalRef = null): string
    {
        $params = ['reviewImage' => $this->id];
        if ($portalRef !== null && trim($portalRef) !== '') {
            $params['ref'] = trim($portalRef);
        }

        return route('reviews.images.view', $params, false);
    }
}
