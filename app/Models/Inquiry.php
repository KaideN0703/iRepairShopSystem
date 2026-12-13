<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'reference_number',
    'customer_id',
    'customer_name',
    'customer_email',
    'customer_phone',
    'customer_address',
    'device_type',
    'device_brand',
    'device_model',
    'issue_category',
    'requested_service',
    'problem_description',
    'attachment_path',
    'status',
    'converted_repair_id',
    'access_token_hash',
    'access_token_encrypted',
    'access_token_expires_at',
    'otp_code_hash',
    'otp_expires_at',
    'otp_attempts',
    'last_activity_at',
])]
#[Hidden(['access_token_hash', 'access_token_encrypted', 'otp_code_hash'])]
class Inquiry extends Model
{
    public const MAX_OTP_ATTEMPTS = 5;

    public const ACCESS_TOKEN_TTL_DAYS = 30;

    public const STATUS_NEW = 'NEW';

    public const STATUS_WAITING_FOR_CUSTOMER = 'WAITING FOR CUSTOMER';

    public const STATUS_WAITING_FOR_STAFF = 'WAITING FOR STAFF';

    public const STATUS_CONVERTED_TO_REPAIR = 'CONVERTED TO REPAIR';

    public const STATUS_CLOSED = 'CLOSED';

    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_WAITING_FOR_CUSTOMER,
        self::STATUS_WAITING_FOR_STAFF,
        self::STATUS_CONVERTED_TO_REPAIR,
        self::STATUS_CLOSED,
    ];

    /**
     * Plain-language status shown to the customer in their inquiry conversation.
     *
     * @var array<string, string>
     */
    public const CUSTOMER_STATUS_LABELS = [
        self::STATUS_NEW => 'Sent to the shop',
        self::STATUS_WAITING_FOR_CUSTOMER => 'Waiting for your reply',
        self::STATUS_WAITING_FOR_STAFF => 'Waiting for the shop',
        self::STATUS_CONVERTED_TO_REPAIR => 'Repair created',
        self::STATUS_CLOSED => 'Closed',
    ];

    /**
     * Matches the public repair catalog groups (Service::CATEGORY_REMOVE is shown as "Unlock").
     * Older inquiries keep the category text they were saved with.
     *
     * @var array<string, string>
     */
    public const ISSUE_CATEGORIES = [
        'Unlock' => 'Unlock: passcodes, pattern locks, and account locks',
        'Replace' => 'Replace: screens, batteries, charging ports, and antennas',
        'Repair' => 'Repair: software, openline, board-level, and water damage',
        'Other Concern' => 'Other concern',
    ];

    /**
     * The repair the customer picked from the catalog, with its category, for staff and email screens.
     */
    public function issueSummary(): string
    {
        return $this->requested_service ? "{$this->requested_service} ({$this->issue_category})" : (string) $this->issue_category;
    }

    /**
     * Allowed status transitions (CONVERTED TO REPAIR is terminal).
     *
     * @var array<string, list<string>>
     */
    public const ALLOWED_TRANSITIONS = [
        self::STATUS_NEW => [
            self::STATUS_WAITING_FOR_CUSTOMER,
            self::STATUS_WAITING_FOR_STAFF,
            self::STATUS_CONVERTED_TO_REPAIR,
            self::STATUS_CLOSED,
        ],
        self::STATUS_WAITING_FOR_CUSTOMER => [
            self::STATUS_WAITING_FOR_STAFF,
            self::STATUS_CONVERTED_TO_REPAIR,
            self::STATUS_CLOSED,
        ],
        self::STATUS_WAITING_FOR_STAFF => [
            self::STATUS_WAITING_FOR_CUSTOMER,
            self::STATUS_CONVERTED_TO_REPAIR,
            self::STATUS_CLOSED,
        ],
        self::STATUS_CLOSED => [
            self::STATUS_WAITING_FOR_STAFF,
            self::STATUS_CONVERTED_TO_REPAIR,
        ],
        self::STATUS_CONVERTED_TO_REPAIR => [],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token_expires_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'otp_attempts' => 'integer',
            'last_activity_at' => 'datetime',
        ];
    }

    public function isAccessTokenExpired(): bool
    {
        return $this->access_token_expires_at !== null && $this->access_token_expires_at->isPast();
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
    public function convertedRepair(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class, 'converted_repair_id');
    }

    /**
     * Customer-visible conversation messages only (never internal notes).
     *
     * @return HasMany<InquiryMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(InquiryMessage::class)
            ->where('is_internal_note', false)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * @return HasMany<InquiryMessage, $this>
     */
    public function allMessages(): HasMany
    {
        return $this->hasMany(InquiryMessage::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * @return HasMany<InquiryReadState, $this>
     */
    public function readStates(): HasMany
    {
        return $this->hasMany(InquiryReadState::class);
    }

    /**
     * @return HasMany<InquiryStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(InquiryStatusHistory::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function isConverted(): bool
    {
        return $this->status === self::STATUS_CONVERTED_TO_REPAIR || $this->converted_repair_id !== null;
    }

    public function canShareRepairTrackingWithInquiryContact(Customer $customer): bool
    {
        $email = mb_strtolower(trim((string) $this->customer_email));
        $mobile = Customer::normalizeMobile((string) $this->customer_phone);

        return $this->customer_id === $customer->id
            && $email !== ''
            && $email === mb_strtolower(trim((string) $customer->email))
            && strlen($mobile) >= 7
            && $mobile === Customer::normalizeMobile((string) $customer->mobile);
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function canTransitionTo(string $targetStatus): bool
    {
        if ($targetStatus === $this->status) {
            return true;
        }

        if ($this->isConverted()) {
            return false;
        }

        return in_array($targetStatus, self::ALLOWED_TRANSITIONS[$this->status] ?? [], true);
    }

    /**
     * Converted inquiries stay because the repair ticket points back to them.
     */
    public function canBeDeletedBy(User $user): bool
    {
        return ! $this->isConverted()
            && ($user->isAdministrator() || $user->isManager())
            && $user->hasModuleAccess('Inquiries');
    }

    public function canConvertToRepair(): bool
    {
        return ! $this->isConverted() && $this->status !== self::STATUS_CLOSED;
    }

    public function isUnreadForUser(User $user): bool
    {
        $latestCustomerMessage = $this->relationLoaded('messages')
            ? $this->messages->where('sender_type', 'customer')->sortByDesc('id')->first()
            : $this->messages()->where('sender_type', 'customer')->latest('id')->first();

        if (! $latestCustomerMessage) {
            return $this->status === self::STATUS_NEW && ! $this->readStateForUser($user);
        }

        $readState = $this->readStateForUser($user);
        if (! $readState || ! $readState->last_read_at) {
            return true;
        }

        return $latestCustomerMessage->created_at->greaterThan($readState->last_read_at);
    }

    public function readStateForUser(User $user): ?InquiryReadState
    {
        if ($this->relationLoaded('readStates')) {
            return $this->readStates
                ->where('participant_type', 'staff')
                ->firstWhere('user_id', $user->id);
        }

        return $this->readStates()
            ->where('participant_type', 'staff')
            ->where('user_id', $user->id)
            ->first();
    }

    public function isUnreadForCustomer(): bool
    {
        $latestStaffMessage = $this->relationLoaded('messages')
            ? $this->messages->where('sender_type', 'staff')->sortByDesc('id')->first()
            : $this->messages()->where('sender_type', 'staff')->latest('id')->first();

        if (! $latestStaffMessage) {
            return false;
        }

        $readState = $this->relationLoaded('readStates')
            ? $this->readStates->firstWhere('participant_type', 'customer')
            : $this->readStates()->where('participant_type', 'customer')->first();

        if (! $readState || ! $readState->last_read_at) {
            return true;
        }

        return $latestStaffMessage->created_at->greaterThan($readState->last_read_at);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->customer_name)) ?: [];
        $letters = array_map(
            static fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)),
            array_slice($parts, 0, 2)
        );

        return implode('', $letters) ?: 'CU';
    }

    public function deviceFullName(): string
    {
        return trim($this->device_brand.' '.$this->device_model);
    }

    public function chipClass(): string
    {
        return match ($this->status) {
            self::STATUS_NEW => 'chip wp',
            self::STATUS_WAITING_FOR_CUSTOMER => 'chip wp',
            self::STATUS_WAITING_FOR_STAFF => 'chip ur',
            self::STATUS_CONVERTED_TO_REPAIR => 'chip rd',
            self::STATUS_CLOSED => 'chip',
            default => 'chip',
        };
    }
}
