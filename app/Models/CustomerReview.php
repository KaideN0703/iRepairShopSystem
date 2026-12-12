<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'customer_id',
    'repair_ticket_id',
    'rating',
    'feedback',
    'publication_consent',
    'status',
    'moderation_reason',
    'moderated_by',
    'moderated_at',
])]
class CustomerReview extends Model
{
    public const STATUS_PENDING = 'Pending';

    public const STATUS_PUBLISHED = 'Published';

    public const STATUS_HIDDEN = 'Hidden';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PUBLISHED,
        self::STATUS_HIDDEN,
    ];

    public const RATING_LABELS = [
        1 => 'Very Dissatisfied',
        2 => 'Dissatisfied',
        3 => 'Neutral',
        4 => 'Satisfied',
        5 => 'Very Satisfied',
    ];

    public const HIDE_REASONS = [
        'Spam',
        'Offensive or inappropriate content',
        'Exposure of sensitive customer information',
        'Unrelated photographs',
        'Fraudulent submission',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'publication_consent' => 'boolean',
            'moderated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<RepairTicket, $this>
     */
    public function repairTicket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    /**
     * @return HasMany<ReviewImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ReviewImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @param  Builder<CustomerReview>  $query
     * @return Builder<CustomerReview>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_PUBLISHED)
            ->where('publication_consent', true);
    }

    /**
     * Restrict to reviews that have non-empty, non-whitespace written feedback.
     *
     * @param  Builder<CustomerReview>  $query
     * @return Builder<CustomerReview>
     */
    public function scopeWithFeedback(Builder $query): Builder
    {
        return $query
            ->whereNotNull('feedback')
            ->whereRaw("TRIM(REPLACE(REPLACE(REPLACE(feedback, ?, ''), ?, ''), ?, '')) != ''", ["\t", "\n", "\r"]);
    }

    public function isPubliclyVisible(): bool
    {
        return $this->status === self::STATUS_PUBLISHED && $this->publication_consent;
    }

    public function ratingLabel(): string
    {
        return self::RATING_LABELS[$this->rating] ?? 'Rated';
    }

    public function publicDisplayName(): string
    {
        $rawName = trim((string) ($this->customer?->name ?? 'Customer'));
        if ($rawName === '') {
            return 'Customer';
        }

        $parts = preg_split('/\s+/', $rawName) ?: [];
        if (count($parts) === 1) {
            return $parts[0];
        }

        $first = $parts[0];
        $lastInitial = mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1));

        return $lastInitial !== '' ? "{$first} {$lastInitial}." : $first;
    }

    public function publicInitials(): string
    {
        $rawName = trim((string) ($this->customer?->name ?? 'Customer'));
        if ($rawName === '') {
            return 'CU';
        }

        $parts = preg_split('/\s+/', $rawName) ?: [];
        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2));
        }

        $first = mb_substr($parts[0], 0, 1);
        $last = mb_substr($parts[count($parts) - 1], 0, 1);

        return mb_strtoupper($first.$last) ?: 'CU';
    }

    public function repairServiceLabel(): string
    {
        $ticket = $this->repairTicket;
        if ($ticket === null) {
            return 'Device Repair';
        }

        $recommended = trim((string) ($ticket->recommended_repair ?? ''));
        if ($recommended !== '' && mb_strlen($recommended) <= 64) {
            return $recommended;
        }

        $quotationRecommended = trim((string) ($ticket->latestQuotation?->recommended_repair ?? ''));
        if ($quotationRecommended !== '' && mb_strlen($quotationRecommended) <= 64) {
            return $quotationRecommended;
        }

        $inquiryCategory = trim((string) ($ticket->inquiry?->requested_service ?: $ticket->inquiry?->issue_category ?? ''));
        if ($inquiryCategory !== '') {
            return $inquiryCategory;
        }

        $problem = trim((string) ($ticket->problem_description ?? ''));
        if ($problem !== '') {
            return Str::limit($problem, 56);
        }

        $deviceType = trim((string) ($ticket->device?->type ?? 'Device'));

        return "{$deviceType} Repair";
    }

    public function statusChipClass(): string
    {
        return match ($this->status) {
            self::STATUS_PUBLISHED => 'chip cp',
            self::STATUS_HIDDEN => 'chip dc',
            default => 'chip wp',
        };
    }
}
