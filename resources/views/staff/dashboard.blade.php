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

        <div class="workbench-grid">
            <div class="min-w-0 flex flex-col gap-5">
                {{-- READY FOR PICKUP PAYMENT QUEUE --}}
                <section class="panel" aria-labelledby="cashier-queue-heading">
                    <div class="ph">
                        <h2 id="cashier-queue-heading" class="hd h2">Ready for pickup — payment queue ({{ $paymentQueue->count() }})</h2>
                        <a class="lk text-sm" href="{{ route('invoices.index', ['tab' => 'collect']) }}">All payments to collect</a>
                    </div>

                    <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="cashier-queue-heading">
                        <table class="shop-table min-w-[660px]">
                            <caption class="visually-hidden">Approved repairs ready for pickup awaiting counter payment</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Reference</th>
                                    <th scope="col">Customer &amp; device</th>
                                    <th scope="col">Approved total</th>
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
                                            <a href="{{ $inv->counterActionUrl() }}" class="btn btn-p h-9 px-3.5 text-xs">Collect payment</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-5 py-6 hint">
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
                        <h2 id="cashier-release-heading" class="hd h2">Paid — awaiting device release ({{ $releaseQueue->count() }})</h2>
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
                                            <a href="{{ $relInv->counterActionUrl() }}" class="btn btn-q h-9 px-3.5 text-xs">Release device</a>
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
                            <p class="hint mt-1 mb-0">₱{{ number_format($paymentsTodayTotal, 2) }} collected across {{ $paymentTransactionsToday }} {{ Str::plural('transaction', $paymentTransactionsToday) }}</p>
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
                <p class="hint m-0">Outstanding balance in the payment queue: <strong class="tabular-nums">₱{{ number_format($outstandingPaymentsTotal, 2) }}</strong></p>
            </aside>
        </div>

    @else
        <header class="flex flex-wrap gap-4 items-start justify-between">
            <div>
                @if($isManager)
                    <div class="flex items-center gap-2.5 flex-wrap mb-1">
                        <span class="chip ur">Operations Manager</span>
                        <span class="hint text-xs">{{ now()->format('l, M j, Y') }}</span>
                    </div>
                    <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Shop operations &amp; assignments</h1>
                @elseif($isTechnician)
                    <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Technician workspace</h1>
                    <p class="hint mt-1 mb-0 text-sm">
                        {{ $intakeDiagnosisTickets->count() }} in your intake queue · {{ $assignedRepairTickets->count() }} assigned to you
                    </p>
                @elseif($canRepairs)
                    <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Workshop overview</h1>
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
                        <a href="{{ route('assignments.index') }}" class="btn btn-p">Assign technicians</a>
                    @elseif($canCreateRepairs)
                        <a href="{{ route('repairs.create') }}" class="btn btn-p">{{ $isTechnician ? 'Device intake' : 'New repair' }}</a>
                    @endif
                @elseif($canParts)
                    <a href="{{ route('parts.index') }}" class="btn btn-p">Open parts inventory</a>
                @endif
            </div>
        </header>

        @if($canRepairs)
            <nav aria-label="Repair queue filters" class="flex flex-wrap gap-2">
                @foreach($groupTiles as $tile)
                    <a href="{{ route('dashboard', array_filter(['group' => $tile['active'] ? null : $tile['label'], 'q' => $search ?: null])) }}"
                       class="tab-pill {{ $tile['active'] ? 'active' : '' }}"
                       @if($tile['active']) aria-current="page" @endif>
                        {{ $tile['label'] }} <span class="ml-1 tabular-nums">({{ $tile['count'] }})</span>
                    </a>
                @endforeach
            </nav>
        @endif

        {{-- MAIN WORKSPACE + ROLE ASIDE --}}
        @php
            $showSidebar = ($canParts && $canRepairs) || $canReports || ($canInvoices && ! $isTechnician);
            $showMain = $canRepairs || $canAudit || $canParts;
        @endphp
        <div class="{{ $showMain && $showSidebar ? 'workbench-grid' : 'flex flex-col gap-5' }}">
            @if($showMain)
                <div class="min-w-0 flex flex-col gap-5">
                    @if($canRepairs)
                        @if($isManager && $awaitingAssignmentTickets->isNotEmpty())
                            <section class="panel" aria-labelledby="manager-assign-queue-heading">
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
                                            <a href="{{ route('assignments.index', ['q' => $assignTk->ticket_number]) }}#assign-tech-{{ $assignTk->id }}" class="btn btn-q h-9 px-3 text-xs shrink-0">Assign</a>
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
                                        Showing: {{ $selectedGroup === 'Approval' ? 'Approvals and assignments' : ($selectedGroup ?: 'Active repairs') }}{{ $search ? " matching \"{$search}\"" : '' }}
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
                                            <th scope="col"><span class="visually-hidden">Quick preview</span></th>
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
                                                    <a href="{{ route('repairs.show', $tk) }}" class="lkb" aria-label="Open workbench for {{ $tk->ticket_number }}">{{ $tk->ticket_number }}</a>
                                                    <div class="sm:hidden text-xs mt-1">{{ $tk->device?->brand_model }}</div>
                                                    <div class="sm:hidden hint text-xs">{{ $nextStep['label'] }}</div>
                                                </td>
                                                <td>
                                                    <div class="font-semibold">{{ $tk->customer?->name }}</div>
                                                    <div class="hidden sm:block hint">{{ $tk->device?->brand_model }}</div>
                                                </td>
                                                <td>
                                                    <span class="{{ $tk->chipClass() }}">{{ $tk->staffStatusLabel() }}</span>
                                                    <div class="hidden sm:block hint text-xs mt-1">{{ $nextStep['label'] }}</div>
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
                                                    <a href="{{ request()->fullUrlWithQuery(['ticket' => $tk->ticket_number]) }}" class="sb" aria-label="Preview {{ $tk->ticket_number }}">Preview</a>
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

                    @if($canParts && ! $canRepairs)
                        @include('partials.dashboard-stock-alerts')
                    @endif

                    @if($recentStockMovements->isNotEmpty())
                        <section class="panel" aria-labelledby="stock-movements-heading">
                            <div class="ph">
                                <h2 id="stock-movements-heading" class="hd h2">Recent stock movements</h2>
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

            @if($showSidebar)
                <aside class="min-w-0 flex flex-col gap-5">
                    @if($canInvoices && ! $isTechnician)
                        {{-- FINANCIAL & PAYMENT MONITORING SUMMARY (MANAGER / ADMIN) --}}
                        <section class="panel p-5 flex flex-col gap-3" aria-labelledby="finance-summary-heading">
                            <div class="flex items-center justify-between gap-2">
                                <h2 id="finance-summary-heading" class="hd h2 m-0">Payment overview</h2>
                                <a class="lk text-sm" href="{{ route('invoices.index') }}">Transactions</a>
                            </div>
                            <dl class="m-0 divide-y divide-[var(--border-row)]">
                                <div class="py-2 flex gap-3 justify-between items-baseline">
                                    <dt class="hint text-sm">Payments received (total)</dt>
                                    <dd class="m-0 font-semibold tabular-nums">₱{{ number_format($paymentsReceivedTotal, 2) }}</dd>
                                </div>
                                <div class="py-2 flex gap-3 justify-between items-baseline">
                                    <dt class="hint text-sm">Collected today ({{ $todayTransactions->count() }})</dt>
                                    <dd class="m-0 font-semibold tabular-nums">₱{{ number_format($paymentsTodayTotal, 2) }}</dd>
                                </div>
                                <div class="py-2 flex gap-3 justify-between items-baseline">
                                    <dt class="hint text-sm">Ready for pickup — unpaid ({{ $paymentQueue->count() }})</dt>
                                    <dd class="m-0 font-semibold tabular-nums">₱{{ number_format($outstandingPaymentsTotal, 2) }}</dd>
                                </div>
                            </dl>
                        </section>
                    @endif

                    @if($canParts && $canRepairs)
                        @include('partials.dashboard-stock-alerts')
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
                            <div class="relative mx-5 mt-4 mb-1.5 h-[200px] border-b border-[var(--border-row)]" aria-hidden="true">
                                <div class="absolute inset-0 flex gap-2 items-end pb-px">
                                    @foreach($incomeSeries as $bar)
                                        @php
                                            $barHeight = max(14, (int) round(($bar['thousands'] / $maxIncome) * 165));
                                        @endphp
                                        <div class="flex-1 flex flex-col items-center justify-end gap-1 h-full">
                                            <span class="font-semibold text-xs">{{ round($bar['thousands']) }}</span>
                                            <div class="w-full rounded-t-[5px] {{ $bar['isLatest'] ? 'bg-[var(--accent-amber)]' : 'bg-[var(--ink-muted)]' }}" style="height: {{ $barHeight }}px;"></div>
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
