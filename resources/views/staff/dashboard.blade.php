@extends('layouts.staff')
@section('title', 'Dashboard')
@section('crumb', 'Dashboard')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5">
    {{-- ===================================================================== --}}
    {{-- CASHIER DASHBOARD — PAYMENT QUEUE & DEVICE RELEASE ONLY               --}}
    {{-- ===================================================================== --}}
    @if($ordersReceivedToday !== null)
        <p class="hint m-0">{{ $ordersReceivedToday }} repair orders received today · {{ $devicesReceivedToday }} devices received today</p>
    @endif

    @if($isCashier)
        <header class="flex flex-wrap gap-4 items-start justify-between">
            <div>
                <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Payment counter</h1>
                <p class="hint mt-1 mb-0 text-sm">
                    {{ $paymentQueue->count() }} ready for payment, {{ $releaseQueue->count() }} paid awaiting release · {{ now()->format('l M j') }}
                </p>
            </div>
            <div class="flex gap-2.5 flex-wrap items-center">
                <search>
                    <form action="{{ route('dashboard') }}" method="GET" class="flex gap-2 flex-wrap items-center">
                        <label for="cashier-queue-search" class="visually-hidden">Search payment queue</label>
                        <input id="cashier-queue-search" class="input-box w-full sm:w-[260px]" type="search" name="q" value="{{ $search }}" placeholder="Search ref #, invoice, customer, device">
                        <button type="submit" class="btn btn-q">Search</button>
                        @if($search !== '')
                            <a href="{{ route('dashboard') }}" class="sb">Clear</a>
                        @endif
                    </form>
                </search>
            </div>
        </header>

        <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3" aria-label="Cashier counter metrics">
            <div class="panel px-5 py-4">
                <span class="hd text-3xl leading-none block">{{ $paymentQueue->count() }}</span>
                <span class="font-semibold block mt-1 text-sm">Ready for pickup — unpaid</span>
                <span class="hint text-xs">Approved repairs awaiting payment</span>
            </div>
            <div class="panel px-5 py-4">
                <span class="hd text-3xl leading-none block text-[#17502F]">{{ $releaseQueue->count() }}</span>
                <span class="font-semibold block mt-1 text-sm">Paid — awaiting release</span>
                <span class="hint text-xs">Ready for customer handover</span>
            </div>
            <div class="panel px-5 py-4">
                <span class="hd text-3xl leading-none block tabular-nums">₱{{ number_format($paymentsTodayTotal, 2) }}</span>
                <span class="font-semibold block mt-1 text-sm">Payments received today</span>
                <span class="hint text-xs">{{ $paymentTransactionsToday }} {{ Str::plural('transaction', $paymentTransactionsToday) }}</span>
            </div>
            <div class="panel px-5 py-4">
                <span class="hd text-3xl leading-none block tabular-nums">₱{{ number_format($outstandingPaymentsTotal, 2) }}</span>
                <span class="font-semibold block mt-1 text-sm">Counter balance due</span>
                <span class="hint text-xs">Total approved unpaid queue</span>
            </div>
        </section>

        <div class="workbench-grid">
            <div class="min-w-0 flex flex-col gap-5">
                {{-- READY FOR PICKUP PAYMENT QUEUE --}}
                <section class="panel" aria-labelledby="cashier-queue-heading">
                    <div class="ph">
                        <h2 id="cashier-queue-heading" class="hd h2">Ready for pickup — payment queue</h2>
                        <a class="lk text-sm" href="{{ route('invoices.index', ['tab' => 'queue']) }}">Full queue</a>
                    </div>

                    <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="cashier-queue-heading">
                        <table class="shop-table min-w-[660px]">
                            <caption class="visually-hidden">Approved repairs ready for pickup awaiting counter payment</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Reference</th>
                                    <th scope="col">Customer &amp; device</th>
                                    <th scope="col">Approved total</th>
                                    <th scope="col">Counter status</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($paymentQueue as $inv)
                                    <tr>
                                        <td>
                                            <div class="font-semibold">{{ $inv->repairTicket?->ticket_number ?? $inv->invoice_number }}</div>
                                            <div class="hint text-xs">{{ $inv->invoice_number }}</div>
                                        </td>
                                        <td>
                                            <div class="font-semibold">{{ $inv->customer?->name ?? 'Customer' }}</div>
                                            <div class="hint">{{ $inv->repairTicket?->device?->brand_model ?? 'Device' }}</div>
                                        </td>
                                        <td>
                                            <div class="font-semibold tabular-nums">₱{{ number_format((float) $inv->total_due, 2) }}</div>
                                            @if($inv->repairTicket?->approved_quotation_version)
                                                <div class="hint text-xs">Approved v{{ $inv->repairTicket->approved_quotation_version }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="chip wp">Awaiting payment</span>
                                        </td>
                                        <td>
                                            <a href="{{ $inv->repairTicket?->repairOrder ? route('repair-orders.show', $inv->repairTicket->repairOrder) : route('invoices.show', $inv) }}" class="btn btn-p h-9 px-3.5 text-xs">Collect payment</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-5 py-6 hint">
                                            {{ $search ? 'No ready-for-pickup repairs match your search.' : 'No unpaid ready-for-pickup repairs waiting.' }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- PAID — AWAITING DEVICE RELEASE --}}
                <section class="panel" aria-labelledby="cashier-release-heading">
                    <div class="ph">
                        <h2 id="cashier-release-heading" class="hd h2">Paid — awaiting device release</h2>
                    </div>

                    <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="cashier-release-heading">
                        <table class="shop-table min-w-[640px]">
                            <caption class="visually-hidden">Paid repairs awaiting physical device release</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Reference</th>
                                    <th scope="col">Customer &amp; device</th>
                                    <th scope="col">Paid amount</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($releaseQueue as $relInv)
                                    <tr>
                                        <td>
                                            <div class="font-semibold">{{ $relInv->repairTicket?->ticket_number ?? $relInv->invoice_number }}</div>
                                            <div class="hint text-xs">{{ $relInv->invoice_number }}</div>
                                        </td>
                                        <td>
                                            <div class="font-semibold">{{ $relInv->customer?->name ?? 'Customer' }}</div>
                                            <div class="hint">{{ $relInv->repairTicket?->device?->brand_model ?? 'Device' }}</div>
                                        </td>
                                        <td>
                                            <div class="font-semibold tabular-nums">₱{{ number_format((float) $relInv->total_due, 2) }}</div>
                                            <div class="hint text-xs">{{ $relInv->payment_method ?: 'Cash' }}</div>
                                        </td>
                                        <td>
                                            <a href="{{ $relInv->repairTicket?->repairOrder ? route('repair-orders.show', $relInv->repairTicket->repairOrder) : route('invoices.show', $relInv) }}" class="btn btn-q h-9 px-3.5 text-xs">Release device</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-5 py-5 hint">No paid devices are waiting for handover.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <aside class="flex-[1_1_320px] min-w-0 flex flex-col gap-5">
                <section class="panel" aria-labelledby="today-tx-heading">
                    <div class="ph">
                        <div>
                            <h2 id="today-tx-heading" class="hd h2">Today's transactions</h2>
                            <div class="hint mt-0.5">{{ $todayTransactions->count() }} settled today</div>
                        </div>
                        <a class="lk text-sm" href="{{ route('invoices.index', ['tab' => 'history']) }}">History &amp; receipts</a>
                    </div>
                    @forelse($todayTransactions as $tx)
                        <div class="flex gap-3 items-center justify-between px-5 py-3 border-t border-[#E6EAE4]">
                            <div class="min-w-0">
                                <div class="font-semibold truncate">{{ $tx->invoice_number }} &middot; {{ $tx->customer?->name ?? 'Customer' }}</div>
                                <div class="hint truncate text-xs">
                                    {{ $tx->repairTicket?->ticket_number }} &middot; {{ $tx->payment_method ?: 'Cash' }} &middot; ₱{{ number_format((float) $tx->total_due, 2) }}
                                </div>
                            </div>
                            <a href="{{ route('invoices.show', $tx) }}" class="sb shrink-0">Receipt</a>
                        </div>
                    @empty
                        <div class="p-5 hint">No payments collected yet today.</div>
                    @endforelse
                </section>
            </aside>
        </div>

    {{-- ===================================================================== --}}
    {{-- MANAGER, TECHNICIAN, INVENTORY STAFF, ADMINISTRATOR DASHBOARDS        --}}
    {{-- ===================================================================== --}}
    @else
        <header class="flex flex-wrap gap-4 items-start justify-between">
            <div>
                @if($isManager)
                    <div class="flex items-center gap-2.5 flex-wrap mb-1">
                        <span class="chip ur">Operations Manager</span>
                        <span class="hint text-xs">{{ now()->format('l, M j, Y') }}</span>
                    </div>
                    <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Shop operations &amp; assignments</h1>
                    <p class="hint mt-1 mb-0 text-sm">
                        {{ $openCount }} active repairs &middot; {{ $awaitingAssignmentCount }} awaiting technician assignment &middot; {{ $pendingDiagCount }} in diagnosis &middot; {{ $inProgressCount }} in progress &middot; {{ $readyCount }} ready for pickup
                    </p>
                @elseif($isTechnician)
                    <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Technician workspace</h1>
                    <p class="hint mt-1 mb-0 text-sm">
                        {{ $intakeDiagnosisTickets->count() }} in intake &amp; diagnosis &middot; {{ $assignedRepairTickets->count() }} assigned repairs &middot; {{ $readyCount }} ready for pickup
                    </p>
                @elseif($canRepairs)
                    <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Workshop overview</h1>
                    <p class="hint mt-1 mb-0 text-sm">
                        {{ $openCount }} active repairs, {{ $readyCount }} ready for pickup &middot; {{ now()->format('l M j') }}
                    </p>
                @elseif($canParts)
                    <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Stock overview</h1>
                    <p class="hint mt-1 mb-0 text-sm">{{ $lowStockAlertCount }} low-stock items out of {{ $totalPartsCount }} catalog parts &middot; {{ now()->format('l M j') }}</p>
                @else
                    <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Workshop overview</h1>
                    <p class="hint mt-1 mb-0 text-sm">Signed in as {{ auth()->user()->name }} ({{ auth()->user()->role }}) &middot; {{ now()->format('l M j') }}</p>
                @endif
            </div>
            <div class="flex gap-2.5 flex-wrap items-center">
                @if($canRepairs)
                    <search>
                        <form action="{{ route('dashboard') }}" method="GET" class="flex gap-2 flex-wrap">
                            @if($selectedGroup)
                                <input type="hidden" name="group" value="{{ $selectedGroup }}">
                            @endif
                            <label for="dashboard-search" class="visually-hidden">Search tickets</label>
                            <input id="dashboard-search" class="input-box w-full sm:w-[250px]" type="search" name="q" value="{{ $search }}" placeholder="Search ticket, customer or device">
                            <button type="submit" class="btn btn-q">Search</button>
                            @if($search !== '')
                                <a href="{{ route('dashboard', array_filter(['group' => $selectedGroup ?: null])) }}" class="btn btn-q">Clear</a>
                            @endif
                        </form>
                    </search>
                    @if($isManager)
                        <a href="{{ route('assignments.index') }}" class="btn btn-p">Assign technicians @if($awaitingAssignmentCount > 0)({{ $awaitingAssignmentCount }})@endif</a>
                    @elseif($canCreateRepairs)
                        <a href="{{ route('repairs.create') }}" class="btn btn-p">{{ $isTechnician ? 'Device intake' : 'New repair' }}</a>
                    @endif
                @elseif($canParts)
                    <a href="{{ route('parts.index') }}" class="btn btn-p">Open parts inventory</a>
                @endif
            </div>
        </header>

        @if($canRepairs)
            {{-- STATUS GROUP TILES & SEGMENTED BAR --}}
            <section class="panel p-4 sm:p-5 flex flex-col gap-3.5" aria-label="Workshop status breakdown">
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
                    @foreach($groupTiles as $tile)
                        @php
                            $nextGroup = $tile['active'] ? null : $tile['label'];
                        @endphp
                        <a href="{{ route('dashboard', array_filter(['group' => $nextGroup, 'q' => $search ?: null])) }}"
                           @if($tile['active']) aria-current="page" @endif
                           class="p-3 rounded-md border no-underline transition {{ $tile['active'] ? 'bg-[#111] border-[#F5A623] text-white' : 'bg-[#FBFAF7] border-[#E3DFD5] text-[#15211D] hover:border-[#B7C0B9]' }}">
                            <span class="hd text-[32px] leading-none block">{{ $tile['count'] }}</span>
                            <span class="font-semibold flex items-center gap-1.5 mt-1.5 text-[13px]">
                                <i class="w-2.5 h-2.5 rounded-full inline-block shrink-0 border border-[#6B6B6B]" style="background: {{ $tile['color'] }}" aria-hidden="true"></i>
                                <span class="truncate">{{ $tile['label'] }}</span>
                            </span>
                            <span class="{{ $tile['active'] ? 'text-[#D9D4C7] text-xs' : 'hint text-xs' }} block mt-0.5 line-clamp-2">{{ $tile['desc'] }}</span>
                        </a>
                    @endforeach
                </div>

                <div class="flex h-2 rounded-full overflow-hidden gap-px bg-[#E3DFD5]" aria-hidden="true">
                    @foreach($groupTiles as $tile)
                        <i style="flex: {{ max($tile['count'], 0.05) }}; background: {{ $tile['color'] }};"></i>
                    @endforeach
                </div>
            </section>
        @elseif($canParts)
            {{-- INVENTORY SUMMARY TILES --}}
            <section class="grid grid-cols-2 lg:grid-cols-4 gap-3" aria-label="Inventory summary">
                <a href="{{ route('parts.index', ['low' => 1]) }}" class="panel px-5 py-4 block no-underline hover:border-[#F5A623] transition-colors">
                    <span class="hd text-3xl leading-none block text-[#9A2A14] tabular-nums">{{ $lowStockAlertCount }}</span>
                    <span class="font-semibold block mt-1 text-sm">Low &amp; out-of-stock alerts</span>
                    <span class="hint text-xs block mt-0.5">{{ $outOfStockCount }} out of stock</span>
                </a>
                <a href="{{ route('parts.index') }}" class="panel px-5 py-4 block no-underline hover:border-[#F5A623] transition-colors">
                    <span class="hd text-3xl leading-none block tabular-nums">{{ $totalPartsCount }}</span>
                    <span class="font-semibold block mt-1 text-sm">Catalog parts</span>
                </a>
                <a href="{{ route('parts.index', ['category' => \App\Models\Part::CATEGORY_BATTERY]) }}" class="panel px-5 py-4 border-l-4 border-l-[#F5A623] block no-underline hover:border-[#F5A623] transition-colors">
                    <span class="hd text-3xl leading-none block tabular-nums">{{ $batteryUnits }}</span>
                    <span class="font-semibold block mt-1 text-sm">Batteries on hand</span>
                </a>
                <a href="{{ route('parts.index', ['category' => \App\Models\Part::CATEGORY_LCD]) }}" class="panel px-5 py-4 border-l-4 border-l-[#111111] block no-underline hover:border-[#F5A623] transition-colors">
                    <span class="hd text-3xl leading-none block tabular-nums">{{ $lcdUnits }}</span>
                    <span class="font-semibold block mt-1 text-sm">LCDs on hand</span>
                </a>
            </section>
        @endif

        {{-- MAIN WORKSPACE + ROLE ASIDE --}}
        <div class="{{ (($canRepairs || $canAudit || $recentStockMovements->isNotEmpty()) && ($canParts || $canReports || ($canInvoices && ! $isTechnician))) ? 'workbench-grid' : 'flex flex-col gap-5' }}">
            @if($canRepairs || $canAudit || $recentStockMovements->isNotEmpty())
                <div class="min-w-0 flex flex-col gap-5">
                    @if($canRepairs)
                        @if($isManager && $awaitingAssignmentTickets->isNotEmpty())
                            <section class="panel border-l-4 border-l-[#7C3AED]" aria-labelledby="manager-assign-queue-heading">
                                <div class="ph">
                                    <h2 id="manager-assign-queue-heading" class="hd h2">Awaiting technician assignment ({{ $awaitingAssignmentTickets->count() }})</h2>
                                </div>
                                <div class="divide-y divide-[#ECE8DF]">
                                    @foreach($awaitingAssignmentTickets->take(5) as $assignTk)
                                        <div class="px-5 py-3 flex flex-wrap items-center justify-between gap-3">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-2 flex-wrap">
                                                    <a href="{{ route('repairs.show', $assignTk) }}" class="lkb">{{ $assignTk->ticket_number }}</a>
                                                    <span class="font-semibold text-sm">{{ $assignTk->device?->brand_model }}</span>
                                                    <span class="hint text-xs">· {{ $assignTk->customer?->name }}</span>
                                                </div>
                                                <div class="hint text-xs mt-0.5">
                                                    Diagnosed by {{ $assignTk->diagnosedBy?->name ?? $assignTk->receivedBy?->name ?? 'Staff' }}
                                                    @if($assignTk->approved_amount !== null)
                                                        · Approved ₱{{ number_format((float) $assignTk->approved_amount, 2) }}
                                                    @endif
                                                </div>
                                            </div>
                                            <a href="{{ route('assignments.index') }}" class="btn btn-q h-9 px-3 text-xs shrink-0">Assign</a>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        {{-- BENCH / MONITORING TABLE --}}
                        <section class="panel" aria-labelledby="bench-heading">
                            <div class="ph">
                                <h2 id="bench-heading" class="hd h2">
                                    @if($isTechnician)
                                        My active bench
                                    @elseif($isManager)
                                        Repair monitoring queue
                                    @else
                                        On the bench, by due date
                                    @endif
                                </h2>
                                <span class="hint">{{ $benchTickets->count() }} of {{ $totalInPool }} shown</span>
                            </div>

                            @if($selectedGroup !== '' || $search !== '')
                                <div class="px-5 py-2.5 flex gap-3 items-center flex-wrap border-b border-[#EEEBE3]">
                                    <span class="font-semibold text-sm">
                                        Showing: {{ $selectedGroup ?: 'Active repairs' }}{{ $search ? " matching \"{$search}\"" : '' }}
                                    </span>
                                    <a href="{{ route('dashboard') }}" class="sb">Clear filter</a>
                                </div>
                            @endif

                            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="bench-heading">
                                <table class="shop-table min-w-[740px]">
                                    <caption class="visually-hidden">Repair tickets ordered by due date</caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">Ticket</th>
                                            <th scope="col">Customer &amp; device</th>
                                            <th scope="col">Repair status &amp; next step</th>
                                            <th scope="col">Quotation</th>
                                            <th scope="col">Payment</th>
                                            @unless($isTechnician)
                                                <th scope="col">Technician</th>
                                            @endunless
                                            <th scope="col">Due</th>
                                            <th scope="col"><span class="visually-hidden">Open</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($benchTickets as $tk)
                                            @php
                                                $dueStr = $tk->formattedDue();
                                                $isSelected = isset($drawerTicket) && $drawerTicket?->id === $tk->id;
                                                $nextStep = $tk->nextStepInfo();
                                            @endphp
                                            <tr class="{{ $isSelected ? 'is-selected' : '' }}">
                                                <td>
                                                    <a href="{{ request()->fullUrlWithQuery(['ticket' => $tk->ticket_number]) }}" class="lkb">{{ $tk->ticket_number }}</a>
                                                </td>
                                                <td>
                                                    <div class="font-semibold">{{ $tk->customer?->name }}</div>
                                                    <div class="hint">{{ $tk->device?->brand_model }}</div>
                                                </td>
                                                <td>
                                                    <span class="{{ $tk->chipClass() }}">{{ $tk->status }}</span>
                                                    <div class="hint text-xs mt-1">{{ $nextStep['label'] }}</div>
                                                </td>
                                                <td>
                                                    <span class="{{ $tk->quotationChipClass() }}">{{ $tk->quotation_status }}</span>
                                                    @if($tk->approved_amount !== null)
                                                        <div class="hint text-xs tabular-nums mt-0.5">₱{{ number_format((float) $tk->approved_amount, 2) }}</div>
                                                    @elseif($tk->latestQuotation)
                                                        <div class="hint text-xs tabular-nums mt-0.5">v{{ $tk->latestQuotation->version }} · ₱{{ number_format((float) $tk->latestQuotation->estimated_total, 2) }}</div>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($tk->invoice?->isPaid())
                                                        <span class="chip rd">Paid</span>
                                                    @else
                                                        <span class="chip wp">Unpaid</span>
                                                    @endif
                                                </td>
                                                @unless($isTechnician)
                                                    <td>
                                                        <span class="flex items-center gap-2">
                                                            <span class="av" aria-hidden="true">{{ $tk->technician ? $tk->technician->initials() : '--' }}</span>
                                                            <span>{{ $tk->technician?->name ?? 'Unassigned' }}</span>
                                                        </span>
                                                    </td>
                                                @endunless
                                                <td>
                                                    @if($dueStr === 'Today')
                                                        <span class="inline-block px-2.5 py-0.5 rounded-xl bg-[#F7D9D3] text-[#6E1D12] font-bold text-xs">Today</span>
                                                    @else
                                                        {{ $dueStr }}
                                                    @endif
                                                </td>
                                                <td>
                                                    <a href="{{ route('repairs.show', $tk) }}" class="sb">{{ $isManager ? 'Inspect' : 'Workbench' }}</a>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="{{ $isTechnician ? 7 : 8 }}" class="px-4 py-6 hint">
                                                    {{ $isTechnician ? 'No repairs match. Register a new repair or clear filters.' : 'No repairs match. Clear the search or the filter.' }}
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    @endif

                    @if($recentStockMovements->isNotEmpty())
                        <section class="panel" aria-labelledby="stock-movements-heading">
                            <div class="ph">
                                <h2 id="stock-movements-heading" class="hd h2">Recent stock movements</h2>
                                <a class="lk text-sm" href="{{ route('parts.index') }}">Parts catalog</a>
                            </div>
                            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="stock-movements-heading">
                                <table class="shop-table min-w-[520px]">
                                    <thead>
                                        <tr>
                                            <th scope="col">When</th>
                                            <th scope="col">Part</th>
                                            <th scope="col">Type</th>
                                            <th scope="col">Qty</th>
                                            <th scope="col">Ticket</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($recentStockMovements as $mv)
                                            <tr>
                                                <td class="hint text-xs whitespace-nowrap">{{ $mv->created_at?->diffForHumans(short: true) ?? 'Recent' }}</td>
                                                <td class="font-semibold">{{ $mv->part_name }}</td>
                                                <td><span class="chip {{ $mv->type === 'in' || $mv->type === 'returned' ? 'rd' : 'wp' }}">{{ ucfirst($mv->type) }}</span></td>
                                                <td class="tabular-nums font-semibold">{{ $mv->quantity }}</td>
                                                <td class="hint text-xs">{{ $mv->ticket_number ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    @endif

                    @if($technicianWorkload->isNotEmpty())
                        {{-- TECHNICIAN WORKLOAD MONITORING (MANAGER / ADMIN) --}}
                        <section class="panel" aria-labelledby="workload-heading">
                            <div class="ph">
                                <h2 id="workload-heading" class="hd h2">Technician workload</h2>
                                <a class="lk" href="{{ route('technicians.index') }}">All technicians</a>
                            </div>
                            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="workload-heading">
                                <table class="shop-table min-w-[520px]">
                                    <caption class="visually-hidden">Active workload by technician</caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">Technician</th>
                                            <th scope="col">Specialty</th>
                                            <th scope="col">Active repairs</th>
                                            <th scope="col">Ready for pickup</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($technicianWorkload as $tw)
                                            <tr>
                                                <td>
                                                    <a href="{{ route('repairs.index', ['technician' => $tw['id']]) }}" class="flex items-center gap-2 font-semibold lk no-underline hover:underline">
                                                        <span class="av" aria-hidden="true">{{ $tw['initials'] }}</span>
                                                        <span>{{ $tw['name'] }}</span>
                                                    </a>
                                                </td>
                                                <td>{{ $tw['specialty'] }}</td>
                                                <td class="font-semibold tabular-nums">{{ $tw['active_count'] }}</td>
                                                <td class="tabular-nums">{{ $tw['ready_count'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    @endif

                    @if($canAudit)
                        {{-- RECENT ACTIVITY --}}
                        <section class="panel" aria-labelledby="activity-heading">
                            <div class="ph">
                                <h2 id="activity-heading" class="hd h2">Recent activity</h2>
                                <a class="lk text-sm" href="{{ route('audit.index') }}">Audit trail</a>
                            </div>
                            @forelse($recentActivity as $act)
                                <div class="arow">
                                    <span class="hint w-[130px] shrink-0 text-sm">{{ $act->created_at?->diffForHumans(short: true) ?? 'Today' }}</span>
                                    <span>{{ $act->action_text }}</span>
                                </div>
                            @empty
                                <div class="p-5 hint">No recent activity yet.</div>
                            @endforelse
                        </section>
                    @endif
                </div>
            @endif

            @if($canParts || $canReports || ($canInvoices && ! $isTechnician))
                <aside class="{{ ($canRepairs || $canAudit || $recentStockMovements->isNotEmpty()) ? 'flex-[1_1_320px]' : 'flex-1' }} min-w-0 flex flex-col gap-5">
                    @if($canInvoices && ! $isTechnician)
                        {{-- FINANCIAL & PAYMENT MONITORING SUMMARY (MANAGER / ADMIN) --}}
                        <section class="panel p-5 flex flex-col gap-3" aria-labelledby="finance-summary-heading">
                            <div class="flex items-center justify-between gap-2">
                                <h2 id="finance-summary-heading" class="hd h2 m-0">Payment overview</h2>
                                <a class="lk text-sm" href="{{ route('invoices.index') }}">Transactions</a>
                            </div>
                            <div class="grid grid-cols-1 gap-2.5">
                                <div class="p-3 rounded-md bg-[#FBFAF7] border border-[#E3DFD5] flex justify-between items-baseline">
                                    <span class="hint text-sm">Payments received (total)</span>
                                    <span class="font-bold tabular-nums text-[#17502F]">₱{{ number_format($paymentsReceivedTotal, 2) }}</span>
                                </div>
                                <div class="p-3 rounded-md bg-[#FBFAF7] border border-[#E3DFD5] flex justify-between items-baseline">
                                    <span class="hint text-sm">Collected today ({{ $todayTransactions->count() }})</span>
                                    <span class="font-bold tabular-nums">₱{{ number_format($paymentsTodayTotal, 2) }}</span>
                                </div>
                                <div class="p-3 rounded-md bg-[#FBFAF7] border border-[#E3DFD5] flex justify-between items-baseline">
                                    <span class="hint text-sm">Ready for pickup — unpaid ({{ $paymentQueue->count() }})</span>
                                    <span class="font-bold tabular-nums text-[#8A5200]">₱{{ number_format($outstandingPaymentsTotal, 2) }}</span>
                                </div>
                            </div>
                        </section>
                    @endif

                    @if($canParts)
                        {{-- LOW STOCK --}}
                        <section class="panel" aria-labelledby="lowstock-heading">
                            <div class="ph">
                                <h2 id="lowstock-heading" class="hd h2">{{ $isTechnician ? 'Low-stock parts watch' : 'Low stock alerts' }}</h2>
                                <a class="lk" href="{{ route('parts.index') }}">{{ $isTechnician ? 'Available parts' : 'Inventory' }}</a>
                            </div>
                            @forelse($lowStockParts as $part)
                                @php
                                    $pct = $part->reorder_level > 0
                                        ? max(6, min(100, (int) round(($part->stock_quantity / $part->reorder_level) * 100)))
                                        : 100;
                                    $barColor = $part->stock_quantity === 0
                                        ? '#9A2A14'
                                        : ($part->stock_quantity * 2 <= $part->reorder_level ? '#C2410C' : '#F5A623');
                                @endphp
                                <div class="flex gap-3.5 items-center px-5 py-3 border-t border-[#E6EAE4]">
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="{{ $part->categoryChipClass() }}">{{ $part->category }}</span>
                                            <span class="font-semibold">{{ $part->name }}</span>
                                        </div>
                                        <div class="flex items-center gap-2.5 mt-1.5">
                                            <span class="w-24 h-2 rounded bg-[#E3E0D8] inline-block overflow-hidden" aria-hidden="true">
                                                <i class="block h-full" style="width: {{ $pct }}%; background: {{ $barColor }};"></i>
                                            </span>
                                            <span class="hint">
                                                {{ $part->reorder_requested ? 'Reorder requested' : "{$part->stock_quantity} left, reorder at {$part->reorder_level}" }}
                                            </span>
                                        </div>
                                    </div>
                                    @if($canManageParts)
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <a href="{{ route('parts.index', ['q' => $part->code]) }}" class="sb">Adjust</a>
                                            <form action="{{ route('parts.reorder', $part) }}" method="POST" class="m-0">
                                                @csrf
                                                <button type="submit" class="btn btn-q min-h-[36px] h-9 px-3 text-xs {{ $part->reorder_requested ? 'bg-[#F1EFEA] text-[#4F5D56]' : '' }}" @disabled($part->reorder_requested)>
                                                    {{ $part->reorder_requested ? 'Requested' : 'Reorder' }}
                                                </button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="{{ $part->chipClass() }} shrink-0">{{ $part->statusLabel() }}</span>
                                    @endif
                                </div>
                            @empty
                                <div class="p-5 hint">No parts are currently low in stock.</div>
                            @endforelse
                        </section>
                    @endif

                    @if($canReports)
                        {{-- INCOME THIS YEAR --}}
                        <section class="panel pb-5" aria-labelledby="income-heading">
                            <div class="ph">
                                <div>
                                    <h2 id="income-heading" class="hd h2">Income this year</h2>
                                    <div class="hint mt-0.5">Year to date ₱{{ $ytdTotalThousands }}k</div>
                                </div>
                                <span class="hint">Thousand pesos</span>
                            </div>
                            <div class="relative mx-5 mt-4 mb-1.5 h-[200px] border-b border-[#D8DDD6]" aria-hidden="true">
                                <div class="absolute inset-0 flex gap-2 items-end pb-px">
                                    @foreach($incomeSeries as $bar)
                                        @php
                                            $barHeight = max(14, (int) round(($bar['thousands'] / $maxIncome) * 165));
                                            $barBg = $bar['isLatest']
                                                ? 'linear-gradient(#F5A623, #C77700)'
                                                : 'linear-gradient(#5A554C, #3B3731)';
                                        @endphp
                                        <div class="flex-1 flex flex-col items-center justify-end gap-1 h-full">
                                            <span class="font-semibold text-xs">{{ round($bar['thousands']) }}</span>
                                            <div class="w-full rounded-t-[5px]" style="height: {{ $barHeight }}px; background: {{ $barBg }};"></div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div class="flex gap-2 mx-5" aria-hidden="true">
                                @foreach($incomeSeries as $bar)
                                    <span class="hint flex-1 text-center">{{ $bar['month'] }}</span>
                                @endforeach
                            </div>
                            <table class="visually-hidden">
                                <caption>Monthly shop income in thousand pesos</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Month</th>
                                        <th scope="col">Income</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($incomeSeries as $bar)
                                        <tr>
                                            <th scope="row">{{ $bar['month'] }}</th>
                                            <td>₱{{ round($bar['thousands']) }}k</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </section>
                    @endif
                </aside>
            @endif
        </div>
    @endif
</main>
@endsection
