@extends('layouts.staff')
@section('title', 'Dashboard')
@section('crumb', 'Dashboard')

@section('content')
@php
    $peso = static fn (float $amount): string => '₱'.number_format($amount, 2);
    $today = now()->format('l, M j, Y');

    $statCards = [];
    if ($isTechnician && $canRepairs) {
        $statCards[] = [
            'label' => 'Intake & diagnosis',
            'value' => number_format($intakeDiagnosisTickets->count()),
            'href' => route('repairs.index', ['scope' => 'diagnoses']),
            'description' => 'Devices waiting for diagnosis',
        ];
        $statCards[] = [
            'label' => 'Assigned to me',
            'value' => number_format($assignedRepairTickets->count()),
            'href' => route('repairs.index', ['scope' => 'assigned']),
            'description' => 'Open repairs on your bench',
        ];
        $statCards[] = [
            'label' => 'Due today or overdue',
            'value' => number_format($benchDueCount),
            'href' => route('repairs.index', ['scope' => 'assigned']),
            'description' => $benchDueCount > 0 ? 'Finish these first' : 'Nothing due on your bench',
            'tone' => $benchDueCount > 0 ? 'danger' : null,
        ];
    } elseif ($canRepairs) {
        $statCards[] = [
            'label' => 'Active repairs',
            'value' => number_format($activeRepairCount),
            'href' => route('repairs.index', ['status' => 'active']),
            'description' => $overdueRepairCount > 0 ? number_format($overdueRepairCount).' past their due date' : 'Nothing past due',
            'tone' => $overdueRepairCount > 0 ? 'danger' : null,
        ];
        $statCards[] = [
            'label' => 'Ready for pickup',
            'value' => number_format($readyForPickupCount),
            'href' => route('repairs.index', ['status' => \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP]),
            'description' => $canInvoices ? $peso($outstandingPaymentsTotal).' still to collect' : 'Waiting for the customer',
        ];
        if ($canInvoices) {
            $statCards[] = [
                'label' => 'Collected today',
                'value' => $peso($paymentsTodayTotal),
                'href' => route('invoices.index', ['tab' => 'history', 'when' => 'today']),
                'description' => $paymentTransactionsToday === 1 ? '1 payment received' : number_format($paymentTransactionsToday).' payments received',
            ];
        }
    }

    if ($canParts && $canRepairs) {
        $statCards[] = [
            'label' => 'Parts to reorder',
            'value' => number_format($lowStockAlertCount),
            'href' => route('parts.index', ['status' => 'reorder']),
            'description' => $outOfStockCount > 0 ? number_format($outOfStockCount).' out of stock' : 'No parts out of stock',
            'tone' => $outOfStockCount > 0 ? 'warn' : null,
        ];
    } elseif ($canParts) {
        $statCards = [
            [
                'label' => 'Catalog parts',
                'value' => number_format($totalPartsCount),
                'href' => route('parts.index'),
                'description' => 'Tracked in inventory',
            ],
            [
                'label' => 'Low or out of stock',
                'value' => number_format($lowStockAlertCount),
                'href' => route('parts.index', ['status' => 'reorder']),
                'description' => $outOfStockCount > 0 ? number_format($outOfStockCount).' out of stock' : 'No parts out of stock',
                'tone' => $outOfStockCount > 0 ? 'warn' : null,
            ],
            [
                'label' => 'Batteries on hand',
                'value' => number_format($batteryUnits),
                'href' => route('parts.index', ['category' => \App\Models\Part::CATEGORY_BATTERY]),
                'description' => 'Units in stock',
            ],
            [
                'label' => 'LCDs on hand',
                'value' => number_format($lcdUnits),
                'href' => route('parts.index', ['category' => \App\Models\Part::CATEGORY_LCD]),
                'description' => 'Units in stock',
            ],
        ];
    }

    $groupHasTab = collect($groupTiles)->contains('active', true);
    $showAssignmentQueue = $isManager && $canRepairs && $awaitingAssignmentTickets->isNotEmpty();
    $showStockAlertsBesideQueue = $canParts && $canRepairs && ! $isTechnician;
@endphp

<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div class="min-w-0">
            @if($isManager)
                <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Shop operations &amp; assignments</h1>
            @elseif($isTechnician)
                <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Technician workspace</h1>
            @elseif($canRepairs || ! $canParts)
                <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Workshop overview</h1>
            @else
                <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Stock overview</h1>
            @endif
            <p class="hint mt-1 mb-0 text-sm">
                @if($isManager)
                    Operations Manager &middot;
                @endif
                {{ $today }}
                @if($ordersReceivedToday !== null)
                    &middot; {{ $ordersReceivedToday }} {{ Str::plural('repair order', $ordersReceivedToday) }} and {{ $devicesReceivedToday }} {{ Str::plural('device', $devicesReceivedToday) }} received today
                @endif
            </p>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center">
            @if($canRepairs)
                @if($isManager)
                    <a href="{{ route('assignments.index') }}" class="btn btn-p">Assign technicians</a>
                @elseif($canCreateRepairs)
                    <a href="{{ route('repairs.create') }}" class="btn btn-p"><x-icon name="plus" />{{ $isTechnician ? 'Device intake' : 'New repair' }}</a>
                @endif
            @elseif($canParts)
                <a href="{{ route('parts.index') }}" class="btn btn-p">Open parts inventory</a>
            @endif
        </div>
    </header>

    @if($statCards !== [])
        <section class="stat-grid" aria-label="Summary">
            @foreach($statCards as $card)
                <x-stat-card :label="$card['label']" :value="$card['value']" :href="$card['href']"
                             :description="$card['description']" :tone="$card['tone'] ?? null" />
            @endforeach
        </section>
    @endif

    @if($showAssignmentQueue || $showStockAlertsBesideQueue)
        <div class="{{ $showAssignmentQueue && $showStockAlertsBesideQueue ? 'dash-split' : 'flex flex-col gap-5' }}">
            @if($showAssignmentQueue)
                <section class="panel" aria-labelledby="manager-assign-queue-heading">
                    <div class="ph">
                        <h2 id="manager-assign-queue-heading" class="hd h2">Awaiting technician assignment ({{ $awaitingAssignmentTickets->count() }})</h2>
                        @if($awaitingAssignmentTickets->count() > 5)
                            <a class="lk text-sm" href="{{ route('assignments.index') }}">View all</a>
                        @endif
                    </div>
                    <ul class="m-0 list-none p-0 divide-y divide-[var(--border-row)]" role="list">
                        @foreach($awaitingAssignmentTickets->take(5) as $assignTk)
                            <li class="px-5 py-3 flex flex-wrap items-center justify-between gap-3">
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
                                <a href="{{ route('assignments.index', ['q' => $assignTk->ticket_number]) }}#assign-tech-{{ $assignTk->id }}" class="sb shrink-0" aria-label="Assign a technician to {{ $assignTk->ticket_number }}">Assign</a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if($showStockAlertsBesideQueue)
                @include('partials.dashboard-stock-alerts')
            @endif
        </div>
    @endif

    @if($canRepairs)
        {{-- REPAIR QUEUE: toolbar, status tabs and table in one card --}}
        <section class="panel" aria-labelledby="bench-heading">
            <div class="table-card-toolbar">
                <div class="min-w-0">
                    <h2 id="bench-heading" class="hd h2 m-0">
                        @if($isTechnician)
                            My active bench
                        @elseif($isManager)
                            Repair monitoring queue
                        @else
                            On the bench, by due date
                        @endif
                    </h2>
                    <p class="hint m-0 mt-1">{{ $benchTickets->count() }} of {{ $totalInPool }} shown{{ $search !== '' ? ' · matching "'.$search.'"' : '' }}</p>
                </div>
                <search class="w-full sm:w-auto">
                    <form action="{{ route('dashboard') }}" method="GET" class="flex gap-2 flex-wrap">
                        @if($selectedGroup)
                            <input type="hidden" name="group" value="{{ $selectedGroup }}">
                        @endif
                        <label for="dashboard-search" class="visually-hidden">Search tickets</label>
                        <input id="dashboard-search" class="input-box min-w-0 flex-1 sm:w-[16rem] sm:flex-none" type="search" name="q" value="{{ $search }}" placeholder="Search ticket, customer or device">
                        <button type="submit" class="btn btn-q">Search</button>
                        @if($search !== '')
                            <a href="{{ route('dashboard', array_filter(['group' => $selectedGroup ?: null])) }}" class="btn btn-q">Clear</a>
                        @endif
                    </form>
                </search>
            </div>

            <nav aria-label="Repair queue filters" class="table-card-tabs">
                @foreach($groupTiles as $tile)
                    <a href="{{ route('dashboard', array_filter(['group' => $tile['active'] ? null : $tile['label'], 'q' => $search ?: null])) }}"
                       class="tab-pill {{ $tile['active'] ? 'active' : '' }}"
                       @if($tile['active']) aria-current="page" @endif>
                        {{ $tile['label'] }}<span class="tab-count">{{ $tile['count'] }}</span>
                    </a>
                @endforeach
            </nav>

            @if($selectedGroup !== '' && ! $groupHasTab)
                <div class="px-5 py-2.5 flex gap-3 items-center flex-wrap border-t border-[var(--border-row)]">
                    <span class="font-semibold text-sm">Showing: {{ $selectedGroup === 'Approval' ? 'Approvals and assignments' : $selectedGroup }}</span>
                    <a href="{{ route('dashboard', array_filter(['q' => $search ?: null])) }}" class="sb">Clear filter</a>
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
                                <td class="whitespace-nowrap">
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
                                        <span class="flex items-center gap-2 whitespace-nowrap">
                                            <span class="av" aria-hidden="true">{{ $tk->technician ? $tk->technician->initials() : '--' }}</span>
                                            <span>{{ $tk->technician?->name ?? 'Unassigned' }}</span>
                                        </span>
                                    </td>
                                @endunless
                                <td class="whitespace-nowrap">
                                    @if($dueStr === 'Today')
                                        <span class="chip dc">Today</span>
                                    @else
                                        <span @class(['font-semibold text-[var(--status-danger-fg)]' => $tk->isRepairOverdue()])>{{ $dueStr }}</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <a href="{{ request()->fullUrlWithQuery(['ticket' => $tk->ticket_number]) }}" class="sb" aria-label="Preview {{ $tk->ticket_number }}">Preview</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $isTechnician ? 7 : 8 }}" class="p-0">
                                    <x-empty-state icon="wrench" title="No repairs match"
                                                   :description="$isTechnician ? 'Register a new repair or clear the search and filter.' : 'Clear the search or choose another status.'" />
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
                <a class="lk text-sm" href="{{ route('parts.index') }}#parts-usage-heading">All movements</a>
            </div>
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="stock-movements-heading">
                <table class="shop-table min-w-[520px]">
                    <thead>
                        <tr>
                            <th scope="col">When</th>
                            <th scope="col">Part</th>
                            <th scope="col">Type</th>
                            <th scope="col" class="text-right">Qty</th>
                            <th scope="col">Ticket</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentStockMovements as $mv)
                            <tr>
                                <td class="hint text-xs whitespace-nowrap">{{ $mv->created_at?->diffForHumans(short: true) ?? 'Recent' }}</td>
                                <td class="font-semibold">{{ $mv->part_name }}</td>
                                <td><span class="chip {{ $mv->type === 'in' || $mv->type === 'returned' ? 'rd' : 'wp' }}">{{ ucfirst($mv->type) }}</span></td>
                                <td class="text-right tabular-nums font-semibold">{{ $mv->quantity }}</td>
                                <td class="hint text-xs">{{ $mv->ticket_number ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($canReports)
        <x-revenue-chart :daily="$dailyRevenue"
                         :monthly="array_map(static fn (array $month): array => ['label' => $month['month'], 'amount' => $month['amount']], $incomeSeries)"
                         :year="now()->year"
                         heading-id="income-heading" />
    @endif

    @if($technicianWorkload->isNotEmpty() || $canAudit)
        <div class="{{ $technicianWorkload->isNotEmpty() && $canAudit ? 'dash-split' : 'flex flex-col gap-5' }}">
            @if($technicianWorkload->isNotEmpty())
                <section class="panel" aria-labelledby="workload-heading">
                    <div class="ph">
                        <h2 id="workload-heading" class="hd h2">Technician workload</h2>
                        <a class="lk text-sm" href="{{ route('technicians.index') }}">All technicians</a>
                    </div>
                    <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="workload-heading">
                        <table class="shop-table">
                            <caption class="visually-hidden">Active workload by technician</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Technician</th>
                                    <th scope="col">Specialty</th>
                                    <th scope="col" class="text-right">Active</th>
                                    <th scope="col" class="text-right">Ready</th>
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
                                        <td class="text-right font-semibold tabular-nums">{{ $tw['active_count'] }}</td>
                                        <td class="text-right tabular-nums">{{ $tw['ready_count'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if($canAudit)
                <section class="panel" aria-labelledby="activity-heading">
                    <div class="ph">
                        <h2 id="activity-heading" class="hd h2">Recent activity</h2>
                        <a class="lk text-sm" href="{{ route('audit.index') }}">Audit trail</a>
                    </div>
                    @forelse($recentActivity as $act)
                        <div class="arow">
                            <span class="hint w-[4.5rem] shrink-0 text-sm">{{ $act->created_at?->diffForHumans(short: true) ?? 'Today' }}</span>
                            <span class="text-sm">{{ $act->action_text }}</span>
                        </div>
                    @empty
                        <div class="p-5 hint">No recent activity yet.</div>
                    @endforelse
                </section>
            @endif
        </div>
    @endif
</main>
@endsection
