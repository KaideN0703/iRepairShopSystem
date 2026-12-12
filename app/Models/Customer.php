<?php

namespace App\Models;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

#[Fillable([
    'name',
    'mobile',
    'mobile_normalized',
    'mobile_last4',
    'email',
    'address',
    'region_id',
    'province_id',
    'city_municipality_id',
    'barangay_id',
    'street_address',
    'address_needs_review',
])]
class Customer extends Model
{
    use HasFactory;

    public static function normalizeMobile(string $mobile): string
    {
        $digits = preg_replace('/\D+/', '', $mobile) ?? '';
        if (strlen($digits) === 11 && str_starts_with($digits, '09')) {
            $digits = '63'.substr($digits, 1);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            $digits = '63'.$digits;
        }

        return substr($digits, 0, 30);
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeWithContactEmail(Builder $query, string $email): Builder
    {
        $email = trim($email);

        return $email !== ''
            ? $query->whereRaw('LOWER(TRIM(email)) = LOWER(?)', [$email])
            : $query->whereRaw('1 = 0');
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeWithContactMobile(Builder $query, string $mobile): Builder
    {
        $normalized = self::normalizeMobile($mobile);
        if (strlen($normalized) < 7) {
            return $query->whereRaw('1 = 0');
        }

        $variants = [$normalized];
        if (preg_match('/^639\d{9}$/D', $normalized) === 1) {
            $national = substr($normalized, 2);
            $variants[] = '0'.$national;
            $variants[] = $national;
        }

        return $query->whereIn('mobile_normalized', $variants);
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public static function withContactWriteLock(Closure $callback): mixed
    {
        try {
            return Cache::lock('customers:contact-write', 120)->block(5, $callback);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['mobile' => 'Another customer registration is in progress. Please try again.']);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'address_needs_review' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            $normalized = self::normalizeMobile((string) $customer->mobile);
            $customer->mobile_normalized = $normalized !== '' ? $normalized : null;
            $digits = preg_replace('/\D+/', '', (string) $customer->mobile) ?? '';
            $customer->mobile_last4 = substr($digits, -4) ?: '0000';
        });
    }

    /**
     * @return BelongsTo<PsgcRegion, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(PsgcRegion::class, 'region_id');
    }

    /**
     * @return BelongsTo<PsgcProvince, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(PsgcProvince::class, 'province_id');
    }

    /**
     * @return BelongsTo<PsgcCityMunicipality, $this>
     */
    public function cityMunicipality(): BelongsTo
    {
        return $this->belongsTo(PsgcCityMunicipality::class, 'city_municipality_id');
    }

    /**
     * @return BelongsTo<PsgcBarangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(PsgcBarangay::class, 'barangay_id');
    }

    /**
     * @return array{
     *     region_id: ?int,
     *     region_name: string,
     *     region_short_name: string,
     *     province_id: ?int,
     *     province_name: string,
     *     province_applicable: bool,
     *     city_municipality_id: ?int,
     *     city_municipality_name: string,
     *     city_is_independent: bool,
     *     barangay_id: ?int,
     *     barangay_name: string,
     *     street_address: string,
     *     formatted_address: string,
     *     address_needs_review: bool
     * }
     */
    public function structuredAddressPayload(): array
    {
        $region = $this->relationLoaded('region') ? $this->region : $this->region()->first();
        $province = $this->relationLoaded('province') ? $this->province : $this->province()->first();
        $city = $this->relationLoaded('cityMunicipality') ? $this->cityMunicipality : $this->cityMunicipality()->first();
        $barangay = $this->relationLoaded('barangay') ? $this->barangay : $this->barangay()->first();

        $provinceApplicable = $city !== null
            ? (! $city->is_independent && $province !== null)
            : ($region === null || $region->short_name !== 'NCR');

        return [
            'region_id' => $this->region_id,
            'region_name' => $region?->name ?? '',
            'region_short_name' => $region?->displayLabel() ?? '',
            'province_id' => $this->province_id,
            'province_name' => $province?->name ?? '',
            'province_applicable' => $provinceApplicable,
            'city_municipality_id' => $this->city_municipality_id,
            'city_municipality_name' => $city?->name ?? '',
            'city_is_independent' => (bool) ($city?->is_independent ?? false),
            'barangay_id' => $this->barangay_id,
            'barangay_name' => $barangay?->name ?? '',
            'street_address' => (string) ($this->street_address ?? ''),
            'formatted_address' => (string) ($this->address ?? ''),
            'address_needs_review' => (bool) $this->address_needs_review,
        ];
    }

    /**
     * @return HasMany<Device, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /**
     * @return HasMany<RepairTicket, $this>
     */
    public function repairTickets(): HasMany
    {
        return $this->hasMany(RepairTicket::class);
    }

    public function latestRepairTicket(): HasOne
    {
        return $this->hasOne(RepairTicket::class)->latestOfMany();
    }

    /** @return HasMany<RepairOrder, $this> */
    public function repairOrders(): HasMany
    {
        return $this->hasMany(RepairOrder::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<Warranty, $this>
     */
    public function warranties(): HasMany
    {
        return $this->hasMany(Warranty::class);
    }

    /**
     * @return HasMany<CustomerAddress, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)->orderByDesc('is_primary')->orderBy('id');
    }

    /**
     * @return HasMany<CustomerReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(CustomerReview::class)->latest();
    }

    /**
     * @param  list<array{label?: ?string, address: string, is_primary?: bool}>  $entries
     */
    public function syncAddresses(array $entries): void
    {
        $cleaned = [];
        foreach ($entries as $entry) {
            $addr = trim((string) ($entry['address'] ?? ''));
            if ($addr === '') {
                continue;
            }
            $label = trim((string) ($entry['label'] ?? 'Home')) ?: 'Home';
            $cleaned[] = [
                'label' => mb_substr($label, 0, 60),
                'address' => $addr,
                'is_primary' => (bool) ($entry['is_primary'] ?? false),
            ];
        }

        if ($cleaned === []) {
            return;
        }

        $hasPrimary = collect($cleaned)->contains('is_primary', true);
        if (! $hasPrimary) {
            $cleaned[0]['is_primary'] = true;
        } else {
            $seenPrimary = false;
            foreach ($cleaned as &$item) {
                if ($item['is_primary']) {
                    if ($seenPrimary) {
                        $item['is_primary'] = false;
                    }
                    $seenPrimary = true;
                }
            }
            unset($item);
        }

        $this->addresses()->delete();
        $primaryAddress = $cleaned[0]['address'];

        foreach ($cleaned as $item) {
            $this->addresses()->create($item);
            if ($item['is_primary']) {
                $primaryAddress = $item['address'];
            }
        }

        if ($this->address !== $primaryAddress) {
            $this->update(['address' => $primaryAddress]);
        }
    }

    public function firstName(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return $parts[0] ?? $this->name;
    }
}
