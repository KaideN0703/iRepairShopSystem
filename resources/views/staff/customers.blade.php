@extends('layouts.staff')
@section('title', 'Customers')
@section('crumb', 'Customers')

@section('content')
@php
    $user = auth()->user();
    $canEditSelected = $selectedCustomer && $user->can('update', $selectedCustomer);
    $canCreateRepair = $user->can('create', \App\Models\RepairTicket::class);
@endphp
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          profileModal: @js((bool) $selectedCustomer),
          editingProfile: false
      }">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            @if($user->isManager())
                <div class="mb-1"><span class="chip dg">Read-only monitoring</span></div>
            @endif
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Customers</h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('customers.index') }}" method="GET" class="flex gap-2 flex-wrap">
                    <label for="customers-search" class="visually-hidden">Search customers</label>
                    <input id="customers-search" class="input-box w-full sm:w-64" type="search" name="q" placeholder="Search name, mobile, email" value="{{ $search }}">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '')
                        <a href="{{ route('customers.index') }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            @if($canCreateRepair)
                <a href="{{ route('repairs.create') }}" class="btn btn-p">Register repair</a>
            @endif
        </div>
    </header>

    <section class="panel">
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="customers-table-caption">
            <table class="shop-table min-w-[780px]">
                <caption id="customers-table-caption" class="visually-hidden">Customer directory</caption>
                <thead>
                    <tr>
                        <th scope="col">Customer</th>
                        <th scope="col">Mobile</th>
                        <th scope="col">Email</th>
                        <th scope="col">Devices</th>
                        <th scope="col">Repairs</th>
                        <th scope="col" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($customers as $cu)
                        <tr>
                            <td class="font-semibold">{{ $cu->name }}</td>
                            <td class="whitespace-nowrap">{{ $cu->mobile }}</td>
                            <td>{{ $cu->email ?: '—' }}</td>
                            <td class="tabular-nums">{{ $cu->devices_count }}</td>
                            <td class="tabular-nums">{{ $cu->repair_tickets_count }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-1.5 whitespace-nowrap">
                                    <a href="{{ route('customers.index', array_filter(['view_customer' => $cu->id, 'q' => $search])) }}" class="sb">View</a>
                                    @if($canCreateRepair)
                                        <a href="{{ route('repairs.create', ['customer_id' => $cu->id]) }}" class="sb">New repair</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-0"><x-empty-state icon="users" title="No customers match" /></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
            <div class="px-4 py-2 border-t border-[var(--border-panel)]">{{ $customers->links() }}</div>
        @endif
    </section>

    {{-- CUSTOMER PROFILE & EDIT MODAL --}}
    @if($selectedCustomer)
        @php
            $displayAddress = $selectedCustomer->address
                ?: ($selectedCustomer->addresses->firstWhere('is_primary', true)?->address ?? $selectedCustomer->addresses->first()?->address ?? '');
        @endphp
        <dialog x-modal="profileModal"
                @close="profileModal = false; window.location = @js(route('customers.index', array_filter(['q' => $search])))"
                closedby="any"
                aria-labelledby="customer-profile-title"
                class="shop-dialog shop-dialog--wide border-t-4 border-t-[#F5A623]">
            <div class="p-6 flex flex-col gap-3.5">
                <div x-show="!editingProfile" class="flex flex-col gap-3">
                    <div>
                        <h2 id="customer-profile-title" class="hd text-[30px] leading-tight m-0">{{ $selectedCustomer->name }}</h2>
                        <div class="hint mt-1">
                            Mobile {{ $selectedCustomer->mobile }}
                            · Email {{ $selectedCustomer->email ?: 'Not recorded' }}
                        </div>
                        <div class="hint mt-1 text-xs flex flex-wrap items-center gap-2">
                            <span><strong class="text-[var(--ink-primary)]">Address:</strong> {{ $displayAddress ?: 'No address recorded' }}</span>
                            @if($selectedCustomer->address_needs_review)
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-[var(--status-warn-bg)] text-[#7A5200] border border-[#E5C88B]">
                                    Needs address verification
                                </span>
                            @endif
                        </div>
                    </div>

                    <div>
                        <h3 class="font-bold text-xs text-[var(--ink-muted)] mb-1.5">Devices owned &amp; previous repair history</h3>
                        @forelse($selectedCustomer->devices as $dv)
                            <div class="py-2 border-t border-[var(--border-panel)] flex flex-col gap-1">
                                <div class="flex justify-between gap-2">
                                    <span class="font-semibold">{{ $dv->brand_model }}</span>
                                    <span class="hint text-xs">{{ $dv->type }}</span>
                                </div>
                                @foreach($dv->repairHistories as $hist)
                                    <div class="text-xs px-2.5 py-1.5 rounded bg-[var(--surface-subtle)] border border-[var(--border-panel)]">
                                        <span class="font-semibold">Previous repair ({{ $hist->answerLabel() }})</span>
                                        @if($hist->has_previous_repair === 'yes')
                                            — {{ $hist->previous_problem ?: 'No problem specified' }}
                                            @if($hist->previous_repair_provider) · at {{ $hist->previous_repair_provider }} @endif
                                            @if($hist->previous_repair_date) ({{ $hist->previous_repair_date }}) @endif
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @empty
                            <div class="py-1.5 border-t border-[var(--border-panel)] hint">No devices recorded yet.</div>
                        @endforelse
                    </div>

                    <div>
                        <h3 class="font-bold text-xs text-[var(--ink-muted)] mb-1.5">Shop repair tickets</h3>
                        @forelse($selectedCustomer->repairTickets as $rt)
                            <div class="py-1.5 border-t border-[var(--border-panel)] flex justify-between items-center gap-2">
                                <span>
                                    @if($user->can('view', $rt))
                                        <a href="{{ route('repairs.show', $rt) }}" class="lk">{{ $rt->ticket_number }}</a>
                                    @else
                                        <span class="font-semibold">{{ $rt->ticket_number }}</span>
                                    @endif
                                    <span class="ml-1">{{ $rt->deviceSummaryLabel() }}</span>
                                </span>
                                <span class="{{ $rt->chipClass() }}">{{ $rt->staffStatusLabel() }}</span>
                            </div>
                        @empty
                            <div class="py-1.5 border-t border-[var(--border-panel)] hint">No repair tickets on record.</div>
                        @endforelse
                    </div>

                    <div>
                        <h3 class="font-bold text-xs text-[var(--ink-muted)] mb-1.5">Warranty records</h3>
                        @forelse($selectedCustomer->warranties as $wr)
                            <div class="py-1.5 border-t border-[var(--border-panel)] flex justify-between items-center gap-2">
                                <span>{{ $wr->repairTicket?->ticket_number }} · {{ $wr->parts_covered }}</span>
                                <span class="hint">Expires {{ $wr->expires_at->format('M j, Y') }}</span>
                            </div>
                        @empty
                            <div class="py-1.5 border-t border-[var(--border-panel)] hint">No warranties yet.</div>
                        @endforelse
                    </div>

                    <div class="flex justify-end gap-2.5 pt-2 flex-wrap no-print">
                        @if($canCreateRepair)
                            <a href="{{ route('repairs.create', ['customer_id' => $selectedCustomer->id]) }}" class="btn btn-p">New repair for customer</a>
                        @endif
                        @if($canEditSelected)
                            <button type="button" class="btn btn-q" @click="editingProfile = true">Edit customer</button>
                        @endif
                        <a href="{{ route('customers.index', array_filter(['q' => $search])) }}" class="btn btn-q">Close</a>
                    </div>
                </div>

                @if($canEditSelected)
                    <form x-show="editingProfile" x-cloak action="{{ route('customers.update', $selectedCustomer) }}" method="POST" class="flex flex-col gap-3.5">
                        @csrf
                        @method('PATCH')
                        <h2 class="hd text-[28px] leading-tight m-0">Edit customer</h2>
                        <div class="fld">
                            <label for="ec-n">Full name</label>
                            <input class="input-box" id="ec-n" name="name" type="text" autocomplete="name" value="{{ $selectedCustomer->name }}" required>
                        </div>
                        <div class="flex gap-3 flex-wrap">
                            <div class="fld flex-[1_1_180px]">
                                <label for="ec-m">Mobile number</label>
                                <input class="input-box" id="ec-m" name="mobile" type="tel" autocomplete="tel" value="{{ $selectedCustomer->mobile }}" required>
                            </div>
                            <div class="fld flex-[1_1_180px]">
                                <label for="ec-e">Email</label>
                                <input class="input-box" id="ec-e" name="email" type="email" autocomplete="email" spellcheck="false" value="{{ $selectedCustomer->email }}">
                            </div>
                        </div>

                        <x-philippine-address-picker
                            id-prefix="cust-edit-addr"
                            :initial="$selectedCustomer->structuredAddressPayload()"
                            :required="false"
                            heading="Customer Address" />

                        <div class="fld">
                            <label for="ec-d">Add another device (optional)</label>
                            <input class="input-box" id="ec-d" name="device_owned" type="text" placeholder="For example: iPad Air 5">
                        </div>
                        <div class="flex justify-end gap-2.5 pt-2 no-print">
                            <button type="button" class="btn btn-q" @click="editingProfile = false">Cancel</button>
                            <button type="submit" class="btn btn-p">Save changes</button>
                        </div>
                    </form>
                @endif
            </div>
        </dialog>
    @endif
</main>
@endsection
