@extends('layouts.staff')
@section('title', 'Dashboard')
@section('crumb', 'Dashboard')

@section('content')
@php
    $donutTokens = [
        'var(--chart-seg-1)',
        'var(--chart-seg-2)',
        'var(--chart-seg-3)',
        'var(--chart-seg-4)',
        'var(--chart-seg-5)',
        'var(--chart-seg-6)',
    ];
    $donutRadius = 60;
    $donutCircumference = 2 * M_PI * $donutRadius;
    $donutSegments = [];
    $runningOffset = 0.0;
    $segmentCount = count($repairStatusCounts);
    $gapLength = $segmentCount > 1 ? 3.5 : 0.0;

    if ($activeRepairCount > 0) {
        $idx = 0;
        foreach ($repairStatusCounts as $status => $count) {
            $fraction = $count / $activeRepairCount;
            $rawArc = $fraction * $donutCircumference;
            $visibleArc = max(2.0, $rawArc - $gapLength);
            $color = $donutTokens[$idx % count($donutTokens)];
            $donutSegments[] = [
                'idx' => $idx,
                'status' => $status,
                'label' => \App\Models\RepairTicket::workflowStepLabel($status),
                'count' => $count,
                'percent' => (int) round($fraction * 100),
                'href' => route('repairs.index', ['status' => $status]),
                'color' => $color,
                'dasharray' => sprintf('%.2f %.2f', $visibleArc, max(0.0, $donutCircumference - $visibleArc)),
                'dashoffset' => sprintf('%.2f', -$runningOffset),
            ];
            $runningOffset += $rawArc;
            $idx++;
        }
    }

    $revenueTodayFormatted = '₱'.number_format(
        $revenueToday,
        abs($revenueToday - round($revenueToday)) < 0.005 ? 0 : 2
    );

    $kpiCards = [
        [
            'label' => 'Active repairs',
            'value' => number_format($activeRepairCount),
            'href' => route('repairs.index', ['status' => 'active']),
            'icon' => 'wrench',
            'currency' => false,
        ],
        [
            'label' => 'Received today',
            'value' => number_format($devicesReceivedToday),
            'href' => route('repairs.index', ['status' => 'received_today']),
            'icon' => 'phone',
            'currency' => false,
        ],
        [
            'label' => 'Ready for pickup',
            'value' => number_format($readyForPickupCount),
            'href' => route('repairs.index', ['status' => \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP]),
            'icon' => 'box',
            'currency' => false,
        ],
        [
            'label' => 'Revenue today',
            'value' => $revenueTodayFormatted,
            'href' => route('reports.index', ['tab' => 'Income']),
            'icon' => 'wallet',
            'currency' => true,
        ],
    ];

    $attention = [
        [
            'label' => 'Overdue repairs',
            'count' => $overdueCount,
            'href' => route('repairs.index', ['status' => 'overdue']),
            'tone' => 'danger',
            'icon' => 'clock',
        ],
        [
            'label' => 'Awaiting technician assignment',
            'count' => $awaitingAssignmentCount,
            'href' => route('assignments.index'),
            'tone' => 'amber',
            'icon' => 'users',
        ],
        [
            'label' => 'Low or out-of-stock parts',
            'count' => $lowStockAlertCount,
            'href' => route('parts.index', ['status' => 'reorder']),
            'tone' => 'amber',
            'icon' => 'box',
        ],
    ];
@endphp

<main class="admin-business-dashboard flex w-full min-w-0 flex-1 flex-col gap-5 px-4 pb-10 pt-6 sm:px-8">
    {{-- HEADER --}}
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="hd m-0 text-[28px] leading-tight sm:text-[32px]">Dashboard</h1>
            <p class="hint m-0 mt-1 text-sm">Overview of your repair shop operations.</p>
        </div>
        @if($canCreateRepairs)
            <a class="btn btn-p shrink-0 gap-1.5" href="{{ route('repairs.create') }}">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                <span>New repair</span>
            </a>
        @endif
    </header>

    {{-- 4 INTERACTIVE KPI STAT CARDS --}}
    <section aria-label="Key performance indicators">
        <div class="admin-kpi-grid">
            @foreach($kpiCards as $kpi)
                <a href="{{ $kpi['href'] }}" class="panel admin-kpi-card">
                    <span class="admin-kpi-icon" aria-hidden="true">
                        @if($kpi['icon'] === 'wrench')
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                        @elseif($kpi['icon'] === 'phone')
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M12 18h.01"/></svg>
                        @elseif($kpi['icon'] === 'box')
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                        @else
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
                        @endif
                    </span>
                    <span class="hint text-xs font-medium sm:text-sm">{{ $kpi['label'] }}</span>
                    <span class="hd mt-1 leading-none tabular-nums {{ $kpi['currency'] ? 'text-[24px] wrap-anywhere sm:text-[30px]' : 'text-[28px] sm:text-[30px]' }}">{{ $kpi['value'] }}</span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- ANALYTICS ROW: REVENUE OVERVIEW + REPAIR BREAKDOWN DONUT --}}
    <div class="admin-business-analytics grid gap-4 sm:gap-5">
        <section class="panel flex min-w-0 flex-col p-5" aria-labelledby="admin-revenue-heading">
            @include('partials.admin-monthly-revenue')
        </section>

        <section class="panel flex min-w-0 flex-col p-5"
                 aria-labelledby="admin-status-heading"
                 x-data="{
                     activeSeg: null,
                     total: {{ (int) $activeRepairCount }},
                     segments: @js(array_map(static fn (array $s): array => ['label' => $s['label'], 'count' => $s['count'], 'percent' => $s['percent']], $donutSegments)),
                     centerCount() {
                         if (this.activeSeg === null) return this.total.toLocaleString();
                         const seg = this.segments[this.activeSeg];
                         return seg ? seg.count.toLocaleString() : this.total.toLocaleString();
                     },
                     centerLabel() {
                         if (this.activeSeg === null) return 'Active repairs';
                         const seg = this.segments[this.activeSeg];
                         return seg ? seg.label : 'Active repairs';
                     }
                 }"
                 @mouseleave="activeSeg = null">
            <h2 class="hd h2 m-0" id="admin-status-heading">Repair breakdown</h2>

            <div class="my-4 flex items-center justify-center">
                <div class="relative h-[172px] w-[172px]">
                    <svg viewBox="0 0 160 160" class="h-full w-full -rotate-90" role="img" aria-label="{{ $activeRepairCount }} active repairs across {{ count($donutSegments) }} stages">
                        <circle cx="80" cy="80" r="{{ $donutRadius }}" fill="none" stroke="var(--surface-muted-pill)" stroke-width="18" />
                        @foreach($donutSegments as $seg)
                            <circle cx="80"
                                    cy="80"
                                    r="{{ $donutRadius }}"
                                    fill="none"
                                    stroke="{{ $seg['color'] }}"
                                    class="admin-donut-seg"
                                    :stroke-width="activeSeg === {{ $seg['idx'] }} ? 20 : 18"
                                    :opacity="activeSeg === null || activeSeg === {{ $seg['idx'] }} ? 1 : 0.35"
                                    stroke-dasharray="{{ $seg['dasharray'] }}"
                                    stroke-dashoffset="{{ $seg['dashoffset'] }}"
                                    @mouseenter="activeSeg = {{ $seg['idx'] }}"
                                    @click="activeSeg = activeSeg === {{ $seg['idx'] }} ? null : {{ $seg['idx'] }}">
                                <title>{{ $seg['label'] }}: {{ $seg['count'] }} ({{ $seg['percent'] }}%)</title>
                            </circle>
                        @endforeach
                    </svg>
                    <div class="pointer-events-none absolute inset-[28px] flex flex-col items-center justify-center text-center" aria-live="polite">
                        <span class="hd text-[28px] leading-none tabular-nums" x-text="centerCount()">{{ number_format($activeRepairCount) }}</span>
                        <span class="hint mt-1.5 max-w-[84px] text-[11px] leading-[1.2] text-balance line-clamp-2" x-text="centerLabel()">Active repairs</span>
                    </div>
                </div>
            </div>

            @if($donutSegments === [])
                <p class="hint m-0 mt-1 text-center text-sm">No active repair jobs in the workshop.</p>
            @else
                <ul class="m-0 mt-1 flex list-none flex-col gap-0.5 p-0 text-sm" role="list" aria-labelledby="admin-status-heading">
                    @foreach($donutSegments as $seg)
                        <li>
                            <a href="{{ $seg['href'] }}"
                               class="admin-donut-legend-link"
                               :class="{ 'is-active': activeSeg === {{ $seg['idx'] }} }"
                               :style="activeSeg !== null && activeSeg !== {{ $seg['idx'] }} ? 'opacity: 0.55' : ''"
                               @mouseenter="activeSeg = {{ $seg['idx'] }}"
                               @focus="activeSeg = {{ $seg['idx'] }}"
                               @blur="if (activeSeg === {{ $seg['idx'] }}) activeSeg = null">
                                <span class="flex min-w-0 items-center gap-2.5">
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $seg['color'] }};" aria-hidden="true"></span>
                                    <span class="truncate">{{ $seg['label'] }}</span>
                                </span>
                                <span class="shrink-0 font-semibold tabular-nums">{{ number_format($seg['count']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    {{-- NEEDS ATTENTION --}}
    <section class="panel overflow-hidden" aria-labelledby="admin-attention-heading">
        <div class="px-5 pb-2 pt-4">
            <h2 class="hd h2 m-0" id="admin-attention-heading">Needs attention</h2>
        </div>
        <ul class="m-0 list-none divide-y divide-[var(--border-row)] p-0" role="list">
            @foreach($attention as $alert)
                @php
                    $isActiveAlert = $alert['count'] > 0;
                    $toneClass = $isActiveAlert
                        ? ($alert['tone'] === 'danger' ? 'text-[var(--status-danger-fg)]' : 'text-[var(--link-amber)]')
                        : 'text-[var(--ink-muted)]';
                @endphp
                <li>
                    <a href="{{ $alert['href'] }}" class="admin-attention-link flex min-h-[52px] items-center justify-between gap-3 px-5 py-3 no-underline transition-colors hover:bg-[var(--surface-hover)]">
                        <span class="flex min-w-0 items-center gap-3">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center {{ $toneClass }}" aria-hidden="true">
                                @if($alert['icon'] === 'clock')
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                @elseif($alert['icon'] === 'users')
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                @else
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                                @endif
                            </span>
                            <span class="truncate text-sm font-medium text-[var(--ink-primary)]">{{ $alert['label'] }}</span>
                        </span>
                        <span class="flex shrink-0 items-center gap-2 text-sm font-semibold tabular-nums {{ $toneClass }}">
                            <span>{{ number_format($alert['count']) }}</span>
                            <svg class="h-4 w-4 text-[var(--ink-muted)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- RECENT REPAIRS --}}
    <section class="panel overflow-hidden" aria-labelledby="admin-recent-repairs-heading">
        <div class="ph">
            <h2 class="hd h2 m-0" id="admin-recent-repairs-heading">Recent repairs</h2>
            <a class="lk inline-flex items-center gap-1 text-sm font-medium no-underline hover:underline" href="{{ route('repairs.index') }}">
                <span>View all repairs</span>
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
            </a>
        </div>
        @if($recentRepairs->isEmpty())
            <div class="p-5 flex flex-wrap items-center justify-between gap-3">
                <p class="hint m-0 text-sm">No repairs have been registered yet.</p>
                @if($canCreateRepairs)
                    <a href="{{ route('repairs.create') }}" class="btn btn-q h-9 px-3.5 text-xs">Register first repair</a>
                @endif
            </div>
        @else
            <div class="admin-recent-repairs" tabindex="0" role="region" aria-labelledby="admin-recent-repairs-heading">
                <table class="shop-table admin-recent-table text-sm">
                    <thead>
                        <tr>
                            <th scope="col">Device</th>
                            <th scope="col">Status</th>
                            <th scope="col">Due date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentRepairs as $repair)
                            <tr>
                                <th scope="row">
                                    <a class="font-semibold text-[var(--ink-primary)] no-underline hover:text-[var(--link-amber)] hover:underline wrap-anywhere"
                                       href="{{ route('repairs.show', $repair) }}"
                                       title="{{ $repair->ticket_number }}">
                                        {{ $repair->deviceSummaryLabel() }}
                                    </a>
                                </th>
                                <td>
                                    <span class="text-[var(--ink-muted)]">{{ $repair->staffStatusLabel() }}</span>
                                </td>
                                <td>
                                    @if(!$repair->isClosed() && !$repair->isReadyForPickup())
                                        @if($repair->due_date)
                                            <time datetime="{{ $repair->due_date->toDateString() }}"
                                                  @class(['tabular-nums', 'font-semibold text-[var(--status-danger-fg)]' => $repair->isRepairOverdue()])>{{ $repair->formattedDue() }}</time>
                                        @else
                                            <span class="hint">{{ $repair->due_label ?: 'Unscheduled' }}</span>
                                        @endif
                                    @else
                                        <span class="hint">&mdash;</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</main>
@endsection
