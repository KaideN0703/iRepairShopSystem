<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Device;
use App\Services\AuditService;
use App\Services\PhilippineAddressService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    public function __construct(
        public AuditService $auditService,
        public PhilippineAddressService $addressService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Customer::class);

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $customers = Customer::query()
            ->with([
                'region',
                'province',
                'cityMunicipality',
                'barangay',
                'devices.repairHistories',
                'addresses',
                'repairTickets.device',
                'repairTickets.ticketDevices.device',
                'warranties.repairTicket',
            ])
            ->orderBy('name')
            ->get();

        if ($searchLower !== '') {
            $customers = $customers->filter(
                static fn (Customer $c): bool => str_contains(
                    mb_strtolower(
                        $c->name.' '.$c->mobile.' '.($c->email ?? '').' '.($c->address ?? '').' '.$c->addresses->pluck('address')->implode(' ')
                    ),
                    $searchLower
                )
            )->values();
        }

        $viewId = $request->query('view_customer');
        $selectedCustomer = $viewId
            ? Customer::query()->with([
                'region',
                'province',
                'cityMunicipality',
                'barangay',
                'devices.repairHistories',
                'addresses',
                'repairTickets.device',
                'repairTickets.ticketDevices.device',
                'warranties.repairTicket',
            ])->find($viewId)
            : null;

        return view('staff.customers', [
            'customers' => $customers,
            'selectedCustomer' => $selectedCustomer,
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'region_id' => ['nullable', 'integer'],
            'province_id' => ['nullable', 'integer'],
            'city_municipality_id' => ['nullable', 'integer'],
            'barangay_id' => ['nullable', 'integer'],
            'street_address' => ['nullable', 'string', 'max:255'],
            'municipality_city' => ['nullable', 'string', 'max:180'],
            'barangay' => ['nullable', 'string', 'max:180'],
            'addresses' => ['nullable', 'array'],
            'addresses.*.label' => ['nullable', 'string', 'max:60'],
            'addresses.*.address' => ['nullable', 'string', 'max:500'],
            'primary_address_index' => ['nullable', 'integer', 'min:0'],
            'device_owned' => ['nullable', 'string', 'max:255'],
        ]);

        $resolvedPsgc = $this->addressService->validateAndResolve($validated);

        $mobile = trim($validated['mobile']);
        $email = trim((string) ($validated['email'] ?? '')) ?: null;

        return Customer::withContactWriteLock(function () use ($request, $validated, $resolvedPsgc, $mobile, $email): RedirectResponse {
            $existing = null;
            if ($email !== null) {
                $existing = Customer::query()->withContactEmail($email)->first();
            }

            if ($existing === null) {
                $existing = Customer::query()
                    ->withContactMobile($mobile)
                    ->first();
            }

            if ($existing !== null) {
                if (! $request->user()->can('viewAny', Customer::class)) {
                    return back()->withErrors(['mobile' => 'These contact details are already registered.'])->withInput();
                }

                return redirect()
                    ->route('repairs.create', ['customer_id' => $existing->id])
                    ->with('status_message', "Existing customer {$existing->name} found — reused to avoid duplicate records.");
            }

            $composed = implode(', ', array_filter([
                trim((string) ($validated['barangay'] ?? '')),
                trim((string) ($validated['municipality_city'] ?? '')),
            ], static fn (string $v): bool => $v !== ''));

            $addressesPayload = $this->extractAddressesPayload($validated);
            $primaryAddress = $resolvedPsgc['has_structured']
                ? $resolvedPsgc['formatted_address']
                : ($composed !== ''
                    ? $composed
                    : ($addressesPayload !== [] ? $addressesPayload[0]['address'] : (trim((string) ($validated['address'] ?? '')) ?: null)));

            $customer = Customer::query()->create([
                'name' => trim($validated['name']),
                'mobile' => $mobile,
                'email' => $email,
                'address' => $primaryAddress,
                'region_id' => $resolvedPsgc['region_id'],
                'province_id' => $resolvedPsgc['province_id'],
                'city_municipality_id' => $resolvedPsgc['city_municipality_id'],
                'barangay_id' => $resolvedPsgc['barangay_id'],
                'street_address' => $resolvedPsgc['street_address'],
                'address_needs_review' => $resolvedPsgc['address_needs_review'],
            ]);

            if ($addressesPayload !== [] && ! $resolvedPsgc['has_structured'] && $composed === '') {
                $customer->syncAddresses($addressesPayload);
            } elseif ($primaryAddress !== null) {
                $customer->syncAddresses([['label' => 'Primary', 'address' => $primaryAddress, 'is_primary' => true]]);
            }

            if (! empty($validated['device_owned'])) {
                Device::query()->create([
                    'customer_id' => $customer->id,
                    'type' => 'Phone',
                    'brand_model' => trim($validated['device_owned']),
                ]);
            }

            $this->auditService->log('user', "{$request->user()->name} registered customer {$customer->name}.", user: $request->user());

            return redirect()
                ->route('repairs.create', ['customer_id' => $customer->id])
                ->with('status_message', "Customer {$customer->name} registered. Proceed with new repair intake.");
        });
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'region_id' => ['nullable', 'integer'],
            'province_id' => ['nullable', 'integer'],
            'city_municipality_id' => ['nullable', 'integer'],
            'barangay_id' => ['nullable', 'integer'],
            'street_address' => ['nullable', 'string', 'max:255'],
            'municipality_city' => ['nullable', 'string', 'max:180'],
            'barangay' => ['nullable', 'string', 'max:180'],
            'addresses' => ['nullable', 'array'],
            'addresses.*.label' => ['nullable', 'string', 'max:60'],
            'addresses.*.address' => ['nullable', 'string', 'max:500'],
            'primary_address_index' => ['nullable', 'integer', 'min:0'],
            'device_owned' => ['nullable', 'string', 'max:255'],
        ]);

        $resolvedPsgc = $this->addressService->validateAndResolve($validated);

        $mobile = trim($validated['mobile']);
        $email = trim((string) ($validated['email'] ?? '')) ?: null;

        return Customer::withContactWriteLock(function () use ($request, $customer, $validated, $resolvedPsgc, $mobile, $email): RedirectResponse {
            if ($email !== null) {
                $duplicateEmail = Customer::query()
                    ->where('id', '!=', $customer->id)
                    ->withContactEmail($email)
                    ->exists();
                if ($duplicateEmail) {
                    return back()->withErrors(['email' => 'Another customer already uses this email address.'])->withInput();
                }
            }

            $duplicateMobile = Customer::query()
                ->where('id', '!=', $customer->id)
                ->withContactMobile($mobile)
                ->exists();
            if ($duplicateMobile) {
                return back()->withErrors(['mobile' => 'Another customer already uses this mobile number.'])->withInput();
            }

            $composed = implode(', ', array_filter([
                trim((string) ($validated['barangay'] ?? '')),
                trim((string) ($validated['municipality_city'] ?? '')),
            ], static fn (string $v): bool => $v !== ''));

            $addressesPayload = $this->extractAddressesPayload($validated);
            $fallbackAddress = $resolvedPsgc['has_structured']
                ? $resolvedPsgc['formatted_address']
                : ($composed !== ''
                    ? $composed
                    : (trim((string) ($validated['address'] ?? '')) ?: null));

            $updatePayload = [
                'name' => trim($validated['name']),
                'mobile' => $mobile,
                'email' => $email,
                'address' => ($addressesPayload !== [] && ! $resolvedPsgc['has_structured'] && $composed === '')
                    ? $addressesPayload[0]['address']
                    : ($fallbackAddress ?? $customer->address),
            ];

            if ($resolvedPsgc['has_structured']) {
                $updatePayload['region_id'] = $resolvedPsgc['region_id'];
                $updatePayload['province_id'] = $resolvedPsgc['province_id'];
                $updatePayload['city_municipality_id'] = $resolvedPsgc['city_municipality_id'];
                $updatePayload['barangay_id'] = $resolvedPsgc['barangay_id'];
                $updatePayload['street_address'] = $resolvedPsgc['street_address'];
                $updatePayload['address_needs_review'] = false;
            }

            $customer->update($updatePayload);

            if ($addressesPayload !== [] && ! $resolvedPsgc['has_structured'] && $composed === '') {
                $customer->syncAddresses($addressesPayload);
            } elseif ($fallbackAddress !== null) {
                $primaryRecord = $customer->addresses()->where('is_primary', true)->first();
                if ($primaryRecord !== null) {
                    $primaryRecord->update(['address' => $fallbackAddress]);
                } else {
                    $customer->addresses()->create([
                        'label' => 'Primary',
                        'address' => $fallbackAddress,
                        'is_primary' => true,
                    ]);
                }
            }

            if (! empty($validated['device_owned'])) {
                Device::query()->create([
                    'customer_id' => $customer->id,
                    'type' => 'Phone',
                    'brand_model' => trim($validated['device_owned']),
                ]);
            }

            $this->auditService->log('user', "Customer {$customer->name} was updated.", user: $request->user());

            return redirect()
                ->route('customers.index', ['view_customer' => $customer->id])
                ->with('status_message', "Customer {$customer->name} updated.");
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<array{label: string, address: string, is_primary: bool}>
     */
    private function extractAddressesPayload(array $validated): array
    {
        $raw = $validated['addresses'] ?? null;
        if (! is_array($raw) || $raw === []) {
            return [];
        }

        $primaryIdx = isset($validated['primary_address_index']) ? (int) $validated['primary_address_index'] : 0;
        $entries = [];
        foreach (array_values($raw) as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $addr = trim((string) ($row['address'] ?? ''));
            if ($addr === '') {
                continue;
            }
            $entries[] = [
                'label' => trim((string) ($row['label'] ?? 'Home')) ?: 'Home',
                'address' => $addr,
                'is_primary' => $idx === $primaryIdx,
            ];
        }

        if ($entries !== [] && ! collect($entries)->contains('is_primary', true)) {
            $entries[0]['is_primary'] = true;
        }

        return $entries;
    }
}
