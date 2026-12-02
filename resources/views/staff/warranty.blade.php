@extends('layouts.staff')
@section('title', 'Warranty')
@section('crumb', 'Warranty')

@section('content')
@php
    $user = auth()->user();
    $canCreateClaim = $user->can('create', \App\Models\Warranty::class);
    $canResolveClaim = $user->isAdministrator();
@endphp
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          claimModal: false,
          wTab: 'records',
          selectedWarrantyId: {{ $allWarranties->first()?->id ?? 'null' }}
      }">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            @if(! $canCreateClaim)
                <div class="mb-1"><span class="chip dg">Read-only view</span></div>
            @endif
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Warranty</h1>
            <p class="hint mt-1 mb-0 text-sm">{{ $warrantyDays }}-day coverage after release</p>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('warranty.index') }}" method="GET" class="flex gap-2 flex-wrap">
                    <label for="warranty-search" class="visually-hidden">Search warranties</label>
                    <input id="warranty-search" class="input-box w-full sm:w-64" type="search" name="q" placeholder="Search ticket or customer" value="{{ $search }}">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '')
                        <a href="{{ route('warranty.index') }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            @if($canCreateClaim)
                <button type="button" class="btn btn-p" @click="claimModal = true">Add warranty claim</button>
            @endif
        </div>
    </header>

    <div role="tablist" aria-label="Warranty sections" class="flex flex-wrap gap-2 no-print">
        <button type="button"
                role="tab"
                id="warranty-tab-records"
                :aria-selected="(wTab === 'records').toString()"
                class="tab-pill"
                :class="wTab === 'records' ? 'active' : ''"
                @click="wTab = 'records'">
            Covered repairs ({{ $warranties->count() }})
        </button>
        <button type="button"
                role="tab"
                id="warranty-tab-claims"
                :aria-selected="(wTab === 'claims').toString()"
                class="tab-pill"
                :class="wTab === 'claims' ? 'active' : ''"
                @click="wTab = 'claims'">
            Warranty claims ({{ $claims->count() }})
        </button>
    </div>

    <section class="grid grid-cols-1 sm:grid-cols-3 gap-3" aria-label="Warranty summary">
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $coveredCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Covered repairs</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $expiringSoonCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Expiring within 30 days</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums text-[#8A5200]">{{ $openClaimsCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Open claims</span>
        </div>
    </section>

    <section class="panel" role="tabpanel" aria-labelledby="warranty-tab-records" x-show="wTab === 'records'">
        <div class="ph"><h2 id="warranty-records-heading" class="hd h2">Warranty records</h2></div>
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="warranty-records-heading">
            <table class="shop-table min-w-[820px]">
                <caption class="visually-hidden">Active and historical warranty records</caption>
                <thead>
                    <tr>
                        <th scope="col">Ticket</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Part covered</th>
                        <th scope="col">Expires</th>
                        <th scope="col">Days left</th>
                        <th scope="col">Status</th>
                        @if($canCreateClaim)
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($warranties as $wr)
                        <tr>
                            <td class="font-semibold">
                                @if($wr->repairTicket && $user->can('view', $wr->repairTicket))
                                    <a href="{{ route('repairs.show', $wr->repairTicket) }}" class="lk">{{ $wr->repairTicket->ticket_number }}</a>
                                @elseif($wr->repairTicket)
                                    {{ $wr->repairTicket->ticket_number }}
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $wr->customer?->name ?? '—' }}</td>
                            <td>{{ $wr->parts_covered }}</td>
                            <td class="whitespace-nowrap">{{ $wr->expires_at->format('M j, Y') }}</td>
                            <td>{{ max(0, $wr->daysRemaining()) }}</td>
                            <td><span class="{{ $wr->chipClass() }}">{{ $wr->statusLabel() }}</span></td>
                            @if($canCreateClaim)
                                <td>
                                    <button type="button" class="sb" @click="selectedWarrantyId = {{ $wr->id }}; claimModal = true">File claim</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canCreateClaim ? 7 : 6 }}" class="p-6 hint">No warranty records match.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel" role="tabpanel" aria-labelledby="warranty-tab-claims" x-show="wTab === 'claims'" x-cloak>
        <div class="ph"><h2 id="warranty-claims-heading" class="hd h2">Warranty claims</h2></div>
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="warranty-claims-heading">
            <table class="shop-table min-w-[820px]">
                <caption class="visually-hidden">Filed warranty claims</caption>
                <thead>
                    <tr>
                        <th scope="col">Claim</th>
                        <th scope="col">Ticket</th>
                        <th scope="col">Customer</th>
                        <th scope="col">Problem</th>
                        <th scope="col">Filed</th>
                        <th scope="col">Status</th>
                        @if($canResolveClaim)
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($claims as $cl)
                        <tr>
                            <td class="font-semibold">{{ $cl->claim_number }}</td>
                            <td>{{ $cl->repairTicket?->ticket_number ?? '—' }}</td>
                            <td>{{ $cl->customer?->name ?? '—' }}</td>
                            <td>{{ $cl->issue_description }}</td>
                            <td class="hint whitespace-nowrap">{{ $cl->created_at?->format('M j, Y') }}</td>
                            <td>
                                <span class="{{ $cl->status === 'Resolved' ? 'chip rd' : 'chip wp' }}">{{ $cl->status }}</span>
                            </td>
                            @if($canResolveClaim)
                                <td>
                                    <form action="{{ route('warranty.claims.toggle', $cl) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="sb">{{ $cl->status === 'Open' ? 'Mark resolved' : 'Reopen' }}</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canResolveClaim ? 7 : 6 }}" class="p-6 hint">No claims yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($canCreateClaim)
        {{-- FILE WARRANTY CLAIM MODAL --}}
        <dialog x-modal="claimModal"
                @close="claimModal = false"
                closedby="any"
                aria-labelledby="warranty-claim-title"
                class="shop-dialog border-t-4 border-t-[#F5A623]">
            <div class="p-6 flex flex-col gap-4">
                <h2 id="warranty-claim-title" class="hd text-[30px] leading-tight m-0">Warranty claim</h2>
                @if($allWarranties->isEmpty())
                    <p class="hint m-0">No released repairs with active warranties yet.</p>
                    <div class="flex justify-end">
                        <button type="button" class="btn btn-q" @click="claimModal = false">Close</button>
                    </div>
                @else
                    <form action="{{ route('warranty.claims.store') }}" method="POST" class="flex flex-col gap-3.5">
                        @csrf
                        <div class="fld">
                            <label for="w-warranty-id">Repair &amp; warranty record</label>
                            <select id="w-warranty-id" name="warranty_id" x-model="selectedWarrantyId" class="input-box" required>
                                <option value="">Select a covered repair ticket…</option>
                                @foreach($allWarranties as $aw)
                                    <option value="{{ $aw->id }}">
                                        {{ $aw->repairTicket?->ticket_number }} · {{ $aw->customer?->name }} ({{ $aw->repairTicket?->device?->brand }} {{ $aw->repairTicket?->device?->model }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="fld">
                            <label for="w-issue">What is wrong with the repair</label>
                            <textarea class="input-box" id="w-issue" name="issue_description" rows="3" required placeholder="Describe the recurring issue or part failure"></textarea>
                        </div>
                        <div class="flex gap-2.5 justify-end pt-2 no-print">
                            <button type="button" class="btn btn-q" @click="claimModal = false">Cancel</button>
                            <button type="submit" class="btn btn-p">File claim</button>
                        </div>
                    </form>
                @endif
            </div>
        </dialog>
    @endif
</main>
@endsection
