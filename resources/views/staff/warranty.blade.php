@extends('layouts.staff')
@section('title', 'Warranty Claims')
@section('crumb', 'Warranty Claims')

@section('content')
@php
    $user = auth()->user();
    $isCashier = $user->isCashier();
    $isManager = $user->isManager();
    $isTechnician = $user->isTechnician();
    $canRegisterClaim = $user->can('create', \App\Models\Warranty::class);
    $canReleaseClaim = $user->can('release', \App\Models\Warranty::class);
    $hasClaimModalErrors = $errors->hasAny(['warranty_id', 'issue_description', 'physical_condition', 'received_accessories']);

    $tabLabels = [
        'queue' => 'Warranty queue ('.$techQueueCount.')',
        'approvals' => 'Needs approval ('.$needsApprovalCount.')',
        'all' => 'All claims',
        'active' => 'Active',
        'ready' => 'Ready for pickup',
        'closed' => 'Closed',
        'records' => 'Covered devices',
    ];
@endphp

<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          claimModal: @js($hasClaimModalErrors),
          lookupRef: @js(old('lookup_ref', '')),
          lookupLoading: false,
          lookupError: '',
          lookupResult: null,
          selectedWarrantyId: @js(old('warranty_id') ? (string) old('warranty_id') : ''),
          submitting: false,
          async searchReference() {
              const q = (this.lookupRef || '').trim();
              this.lookupError = '';
              if (!q) {
                  this.lookupError = 'Enter an original repair reference number.';
                  return;
              }
              this.lookupLoading = true;
              try {
                  const res = await fetch(@js(route('warranty.lookup')) + '?q=' + encodeURIComponent(q), {
                      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                  });
                  const data = await res.json();
                  if (!res.ok || !data.found) {
                      this.lookupResult = null;
                      this.selectedWarrantyId = '';
                      this.lookupError = data.message || 'Repair record not found.';
                      return;
                  }
                  this.lookupResult = data;
                  const firstEligible = (data.devices || []).find((d) => d.is_released && d.warranty_id);
                  this.selectedWarrantyId = firstEligible ? String(firstEligible.warranty_id) : '';
              } catch {
                  this.lookupError = 'Unable to look up repair record. Try again.';
              } finally {
                  this.lookupLoading = false;
              }
          },
          get selectedDevice() {
              if (!this.lookupResult || !this.selectedWarrantyId) return null;
              return (this.lookupResult.devices || []).find((d) => String(d.warranty_id) === String(this.selectedWarrantyId)) || null;
          },
          resetModal() {
              this.lookupError = '';
              this.submitting = false;
          }
      }">

    {{-- HEADER --}}
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12] m-0">Warranty Claims</h1>
            <p class="hint mt-1 mb-0 text-sm">
                @if($isCashier)
                    Manage customer warranty requests and releases · {{ $warrantyDays }}-day coverage from device release.
                @elseif($isTechnician)
                    Inspect warranty claims, perform covered repairs, and complete quality checking.
                @elseif($isManager)
                    Review expired warranty exceptions, disputed claims, and monitor warranty repairs.
                @else
                    Manage warranty claims, exceptions, repairs, and counter releases ({{ $warrantyDays }}-day standard coverage).
                @endif
            </p>
        </div>

        @if($canRegisterClaim)
            <button type="button"
                    class="btn btn-p no-print shrink-0"
                    @click="resetModal(); claimModal = true">
                + New Claim
            </button>
        @endif
    </header>

    {{-- 3 COMPACT KPI CARDS --}}
    <section class="grid grid-cols-1 sm:grid-cols-3 gap-3" aria-label="Warranty claims overview">
        <div class="panel px-5 py-4">
            <span class="hint text-xs block">{{ $isManager ? 'Needs manager approval' : 'Pending inspection' }}</span>
            <span class="hd text-3xl leading-none block tabular-nums mt-1.5">{{ $isManager ? $needsApprovalCount : $pendingInspectionCount }}</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hint text-xs block">Ongoing repairs</span>
            <span class="hd text-3xl leading-none block tabular-nums mt-1.5">{{ $ongoingRepairsCount }}</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hint text-xs block">Ready for pickup</span>
            <span class="hd text-3xl leading-none block tabular-nums mt-1.5 text-[var(--status-success-fg)]">{{ $readyForPickupCount }}</span>
        </div>
    </section>

    {{-- SEARCH BAR --}}
    <search class="no-print">
        <form action="{{ route('warranty.index') }}" method="GET" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label for="warranty-search" class="visually-hidden">Search customer or reference number</label>
            <input id="warranty-search"
                   class="input-box flex-1 min-w-[220px]"
                   type="search"
                   name="q"
                   placeholder="Search customer, device, claim, or reference number…"
                   value="{{ $search }}">
            <button type="submit" class="btn btn-q">Search</button>
            @if($search !== '')
                <a href="{{ route('warranty.index', ['tab' => $tab]) }}" class="btn btn-q no-underline">Clear</a>
            @endif
        </form>
    </search>

    {{-- MINIMALIST TABS --}}
    <nav aria-label="Warranty claim filters" class="flex flex-wrap gap-2 no-print">
        @foreach($allowedTabs as $tKey)
            <a href="{{ route('warranty.index', array_filter(['tab' => $tKey, 'q' => $search !== '' ? $search : null])) }}"
               class="tab-pill no-underline {{ $tab === $tKey ? 'active' : '' }}"
               @if($tab === $tKey) aria-current="page" @endif>
                {{ $tabLabels[$tKey] ?? ucfirst($tKey) }}
            </a>
        @endforeach
    </nav>

    @if($tab === 'records' && ! $isCashier)
        {{-- COVERED DEVICES REFERENCE TAB (Non-Cashier Staff) --}}
        <section class="panel overflow-hidden">
            <div class="ph"><h2 id="warranty-records-heading" class="hd h2">Covered Devices</h2></div>
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="warranty-records-heading">
                <table class="shop-table min-w-[780px]">
                    <thead>
                        <tr>
                            <th scope="col">Reference / Device</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Released</th>
                            <th scope="col">Expires</th>
                            <th scope="col">Remaining</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($warranties as $wr)
                            <tr>
                                <td>
                                    <div class="font-semibold">{{ $wr->device?->brand_model ?? $wr->repairTicket?->deviceSummaryLabel() ?? 'Device' }}</div>
                                    <div class="hint text-xs">
                                        @if($wr->repairTicket && $user->can('view', $wr->repairTicket))
                                            <a href="{{ route('repairs.show', $wr->repairTicket) }}" class="lk">{{ $wr->repairTicket->trackingReference() }}</a>
                                        @else
                                            {{ $wr->repairTicket?->trackingReference() ?? '—' }}
                                        @endif
                                        · {{ $wr->parts_covered }}
                                    </div>
                                </td>
                                <td>{{ $wr->customer?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ $wr->starts_at?->format('M j, Y') ?? '—' }}</td>
                                <td class="whitespace-nowrap">{{ $wr->expires_at?->format('M j, Y') ?? '—' }}</td>
                                <td class="whitespace-nowrap tabular-nums">{{ $wr->remainingDaysLabel() }}</td>
                                <td><span class="{{ $wr->chipClass() }}">{{ $wr->statusLabel() }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-6 hint">No warranty records found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else
        {{-- PRIMARY WARRANTY CLAIMS TABLE --}}
        <section class="panel overflow-hidden">
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-label="Warranty claims list">
                <table class="shop-table min-w-[640px]">
                    <thead>
                        <tr>
                            <th scope="col">Claim / Device</th>
                            <th scope="col">Customer &amp; Original Repair</th>
                            <th scope="col">Warranty</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($claims as $cl)
                            @php
                                $isCashierReleaseAction = $canReleaseClaim && $cl->isReadyForRelease();
                                $isManagerReviewAction = $user->can('managerReview', \App\Models\Warranty::class) && $cl->status === \App\Models\WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL;
                                $isTechAction = $user->can('inspect', \App\Models\Warranty::class) && in_array($cl->status, [
                                    \App\Models\WarrantyClaim::STATUS_PENDING_INSPECTION,
                                    \App\Models\WarrantyClaim::STATUS_UNDER_INSPECTION,
                                    \App\Models\WarrantyClaim::STATUS_APPROVED,
                                    \App\Models\WarrantyClaim::STATUS_IN_PROGRESS,
                                ], true);
                            @endphp
                            <tr>
                                <td>
                                    <div class="font-semibold">{{ $cl->claim_number }}</div>
                                    <div class="hint text-xs">{{ $cl->deviceLabel() }}</div>
                                </td>
                                <td>
                                    <div class="font-medium">{{ $cl->customer?->name ?? '—' }}</div>
                                    <div class="hint text-xs">{{ $cl->repairTicket?->trackingReference() ?? '—' }} · Filed {{ ($cl->submitted_at ?? $cl->created_at)?->format('M j, Y') }}</div>
                                </td>
                                <td class="whitespace-nowrap">
                                    @if($cl->is_expired_exception)
                                        <span class="chip dc">Expired exception</span>
                                    @else
                                        <span class="chip rd">Active at claim</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="{{ $cl->chipClass() }}">{{ $cl->status }}</span>
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    @if($isCashierReleaseAction)
                                        <a href="{{ route('warranty.claims.show', $cl) }}" class="btn btn-p h-8 min-h-[32px] px-3 text-xs no-underline">Release</a>
                                    @elseif($isManagerReviewAction)
                                        <a href="{{ route('warranty.claims.show', $cl) }}" class="btn btn-p h-8 min-h-[32px] px-3 text-xs no-underline">Review</a>
                                    @elseif($isTechAction)
                                        <a href="{{ route('warranty.claims.show', $cl) }}" class="btn btn-p h-8 min-h-[32px] px-3 text-xs no-underline">{{ in_array($cl->status, [\App\Models\WarrantyClaim::STATUS_PENDING_INSPECTION, \App\Models\WarrantyClaim::STATUS_UNDER_INSPECTION], true) ? 'Inspect' : 'Repair' }}</a>
                                    @else
                                        <a href="{{ route('warranty.claims.show', $cl) }}" class="btn btn-q h-8 min-h-[32px] px-3 text-xs no-underline">View</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-6 hint">No warranty claims match this view.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    {{-- COMPACT NEW WARRANTY CLAIM MODAL (CASHIER & ADMIN ONLY) --}}
    @if($canRegisterClaim)
        <dialog x-modal="claimModal"
                @close="claimModal = false"
                closedby="any"
                aria-labelledby="new-warranty-claim-title"
                class="shop-dialog border-t-4 border-t-[#F5A623] max-w-[540px] w-full">
            <div class="p-6 flex flex-col gap-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="new-warranty-claim-title" class="hd text-2xl leading-tight m-0">New Warranty Claim</h2>
                        <p class="hint text-xs mt-1 mb-0">Look up the original repair order to verify 7-day coverage.</p>
                    </div>
                    <button type="button" class="btn btn-q h-8 min-h-[32px] px-2.5 text-xs" @click="claimModal = false" aria-label="Close modal">Close</button>
                </div>

                @if($errors->any())
                    <ul role="alert" class="m-0 py-2.5 px-4 rounded-lg bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs list-disc pl-6">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif

                <form action="{{ route('warranty.claims.store') }}"
                      method="POST"
                      class="flex flex-col gap-3.5"
                      @submit="submitting = true">
                    @csrf

                    {{-- ORIGINAL REPAIR REFERENCE SEARCH --}}
                    <div class="fld">
                        <label for="wc-lookup-ref">Original repair reference number</label>
                        <div class="flex gap-2">
                            <input id="wc-lookup-ref"
                                   name="lookup_ref"
                                   type="text"
                                   class="input-box flex-1"
                                   placeholder="e.g. REP-2026-... or RS-2043"
                                   x-model="lookupRef"
                                   @keydown.enter.prevent="searchReference()"
                                   autocomplete="off">
                            <button type="button"
                                    class="btn btn-q shrink-0"
                                    :disabled="lookupLoading"
                                    @click="searchReference()"
                                    x-text="lookupLoading ? 'Searching…' : 'Lookup'">Lookup</button>
                        </div>
                        <p x-show="lookupError" x-cloak role="alert" class="m-0 mt-1 text-xs font-semibold text-[var(--status-danger-fg)]" x-text="lookupError"></p>
                    </div>

                    {{-- AUTOMATICALLY RETRIEVED CUSTOMER & ORDER RECORD --}}
                    <template x-if="lookupResult">
                        <div class="flex flex-col gap-3.5">
                            <div class="p-3.5 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] text-sm flex flex-col gap-1.5">
                                <span class="hint text-xs">Original repair record found</span>
                                <div class="font-semibold text-[15px]" x-text="lookupResult.customer.name"></div>
                                <div class="flex items-center justify-between text-xs">
                                    <span class="hint">Reference number</span>
                                    <span class="font-semibold tabular-nums" x-text="lookupResult.reference_number"></span>
                                </div>
                                <div class="flex items-center justify-between text-xs">
                                    <span class="hint">Registered devices</span>
                                    <span class="font-semibold tabular-nums" x-text="lookupResult.registered_devices"></span>
                                </div>
                            </div>

                            {{-- DEVICE SELECTION (MULTI-DEVICE SUPPORT) --}}
                            <div class="fld">
                                <label for="wc-warranty-id">Select device</label>
                                <select id="wc-warranty-id" name="warranty_id" x-model="selectedWarrantyId" class="input-box" required>
                                    <option value="">Choose a released device…</option>
                                    <template x-for="dev in lookupResult.devices" :key="dev.ticket_id">
                                        <option :value="dev.warranty_id || ''" :disabled="!dev.is_released || !dev.warranty_id"
                                                x-text="dev.device_label + ' — ' + dev.repair_summary + (dev.is_released ? '' : ' (Not yet released: ' + dev.status + ')')"></option>
                                    </template>
                                </select>
                            </div>

                            {{-- AUTOMATIC 7-DAY WARRANTY VALIDATION CARD --}}
                            <template x-if="selectedDevice">
                                <div class="p-3.5 rounded-lg border border-[var(--border-panel)] flex flex-col gap-2 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-semibold text-sm">Warranty information</span>
                                        <span class="chip" :class="selectedDevice.is_active ? 'rd' : 'dc'" x-text="selectedDevice.warranty_status"></span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="hint">Original repair</span>
                                        <span class="font-medium text-right" x-text="selectedDevice.repair_summary + ' (' + selectedDevice.original_cost_formatted + ')'"></span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="hint">Warranty duration</span>
                                        <span class="font-semibold tabular-nums" x-text="selectedDevice.duration_days + ' days'"></span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="hint">Released on</span>
                                        <span class="font-semibold tabular-nums" x-text="selectedDevice.released_on || '—'"></span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="hint">Expires on</span>
                                        <span class="font-semibold tabular-nums" x-text="selectedDevice.expires_on || '—'"></span>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="hint">Coverage status</span>
                                        <span class="font-semibold tabular-nums" :class="selectedDevice.is_active ? 'text-[var(--status-success-fg)]' : 'text-[var(--status-danger-fg)]'" x-text="selectedDevice.remaining_label"></span>
                                    </div>

                                    <template x-if="!selectedDevice.is_active && !selectedDevice.has_active_claim">
                                        <div role="status" class="mt-1 p-2.5 rounded-md bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)] font-medium">
                                            Warranty expired. Submitting will forward this exception claim to the Shop Manager for approval.
                                        </div>
                                    </template>

                                    <template x-if="selectedDevice.has_active_claim">
                                        <div role="alert" class="mt-1 p-2.5 rounded-md bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] font-semibold flex items-center justify-between gap-2">
                                            <span x-text="'Active claim ' + selectedDevice.active_claim_number + ' already exists for this device.'"></span>
                                            <a :href="selectedDevice.active_claim_url" class="underline shrink-0">View</a>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </template>

                    {{-- CUSTOMER COMPLAINT --}}
                    <div class="fld">
                        <label for="wc-issue">Customer complaint</label>
                        <textarea id="wc-issue"
                                  name="issue_description"
                                  rows="3"
                                  class="input-box"
                                  required
                                  placeholder="Describe the problem reported by the customer…">{{ old('issue_description') }}</textarea>
                    </div>

                    {{-- PHYSICAL CONDITION --}}
                    <div class="fld">
                        <label for="wc-condition">Physical condition upon return</label>
                        <input id="wc-condition"
                               name="physical_condition"
                               type="text"
                               class="input-box"
                               value="{{ old('physical_condition') }}"
                               placeholder="Visible scratches, dents, cracks…">
                    </div>

                    <div class="pt-1 flex justify-end gap-2">
                        <button type="button" class="btn btn-q" @click="claimModal = false">Cancel</button>
                        <button type="submit"
                                class="btn btn-p"
                                :disabled="submitting || !selectedDevice || selectedDevice.has_active_claim"
                                x-text="submitting ? 'Submitting…' : (selectedDevice && !selectedDevice.is_active ? 'Submit for Manager Review' : 'Submit for Inspection')">
                            Submit for Inspection
                        </button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif
</main>
@endsection
