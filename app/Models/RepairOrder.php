<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

#[Fillable(['customer_id', 'reference_number', 'intake_key', 'received_by_user_id', 'intake_receipt'])]
class RepairOrder extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $order): void {
            if ($order->isDirty(['reference_number', 'customer_id', 'intake_key'])
                || ($order->getOriginal('intake_receipt') !== null && $order->isDirty('intake_receipt'))) {
                throw new LogicException('Repair order identity cannot be changed.');
            }
        });
    }

    public static function begin(Customer $customer, ?User $actor = null, ?string $intakeKey = null): self
    {
        return self::query()->create([
            'customer_id' => $customer->id,
            'reference_number' => 'REP-'.now()->year.'-'.strtoupper(substr((string) Str::ulid(), -12)),
            'received_by_user_id' => $actor?->id,
            'intake_key' => $intakeKey,
        ]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['intake_receipt' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'reference_number';
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<RepairTicket, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(RepairTicket::class)->orderBy('id');
    }

    public function canViewIntakeReceipt(User $user): bool
    {
        return ! $user->isTechnician()
            || $this->received_by_user_id === $user->id
            || $this->jobs->contains(static fn (RepairTicket $job): bool => $job->technician_id === null);
    }

    /** @return HasMany<RepairOrderPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(RepairOrderPayment::class)->latest('id');
    }

    /** @return HasMany<RepairOrderRelease, $this> */
    public function releases(): HasMany
    {
        return $this->hasMany(RepairOrderRelease::class)->latest('id');
    }
}
