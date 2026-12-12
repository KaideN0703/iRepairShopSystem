@extends('layouts.staff')
@section('title', 'Reports')
@section('crumb', 'Reports')

@section('content')
<main class="flex-1 min-w-0 max-w-[1440px] mx-auto w-full px-4 sm:px-8 pt-6 pb-10 flex flex-col gap-5"
      x-data="{ exportOpen: false }">
    {{-- PRINT HEADER --}}
    <div class="hidden print:block pb-3 border-b border-[#111]">
        <div class="hd text-xl">{{ $shopSettings['shop_name'] ?? 'iRepair Gadget Service Center' }}</div>
        <div class="text-sm">{{ $tab }} Report · Generated {{ now()->format('M j, Y g:i A') }}</div>
    </div>

    {{-- PAGE HEADER --}}
    <header class="flex flex-wrap gap-4 items-end justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12] m-0">Reports</h1>
        </div>
        <div class="flex gap-2 flex-wrap items-center no-print">
            <button type="button" class="btn btn-q h-9 px-3.5 text-xs" onclick="window.print()">Print</button>
            <button type="button" class="btn btn-q h-9 px-3.5 text-xs" @click="exportOpen = true">Preview CSV</button>
            <a href="{{ route('reports.export', ['tab' => $tab, 'period' => $period, 'q' => $search !== '' ? $search : null]) }}" data-no-skeleton class="btn btn-p h-9 px-3.5 text-xs">Export CSV</a>
        </div>
    </header>

    <form action="{{ route('reports.index') }}" method="GET" class="flex flex-wrap items-end gap-2 no-print">
        <input type="hidden" name="period" value="{{ $period }}">
        @if($search !== '')
            <input type="hidden" name="q" value="{{ $search }}">
        @endif
        <div class="fld w-full sm:w-72">
            <label for="report-category">Report</label>
            <select id="report-category" class="input-box" name="tab">
                @foreach($reportGroups as $label => $reports)
                    <optgroup label="{{ $label }}">
                        @foreach($reports as $report)
                            <option value="{{ $report }}" @selected($report === $tab)>{{ $report }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-q">View report</button>
    </form>

    <dl class="m-0 flex flex-wrap gap-x-6 gap-y-2 text-sm" aria-label="Report metrics summary">
        @foreach($reportData['tiles'] as $tile)
            <div class="flex gap-1.5"><dt class="hint">{{ $tile['label'] }}</dt><dd class="m-0 font-semibold tabular-nums">{{ $tile['n'] }}</dd></div>
        @endforeach
    </dl>

    {{-- INCOME VISUAL CHART --}}
    @if($tab === 'Income' && ! empty($incomeSeries))
        @php
            $maxChartVal = max(1.0, ...array_column($incomeSeries, 'amount'));
        @endphp
        <section class="panel p-5 flex flex-col gap-4" aria-label="Monthly revenue chart">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="hd text-base m-0">Monthly revenue trend</h2>
                    <p class="hint text-xs mt-0.5 mb-0">Paid invoices per month.</p>
                </div>
                @if(isset($reportData['periods']))
                    <nav aria-label="Report period" class="flex flex-wrap gap-1.5 items-center no-print">
                        @foreach($reportData['periods'] as $p)
                            <a href="{{ route('reports.index', ['tab' => $tab, 'period' => $p['key'], 'q' => $search !== '' ? $search : null]) }}"
                               class="tab-pill {{ $p['active'] ? 'active' : '' }}"
                               @if($p['active']) aria-current="page" @endif>
                                {{ $p['label'] }}
                            </a>
                        @endforeach
                    </nav>
                @endif
            </div>

            <div class="grid gap-2 items-end h-36 pt-4 border-t border-[var(--border-row)]"
                 style="grid-template-columns: repeat({{ min(12, max(3, count($incomeSeries))) }}, minmax(0, 1fr));">
                @foreach($incomeSeries as $bar)
                    @php
                        $heightPct = max(3, (int) round(($bar['amount'] / $maxChartVal) * 100));
                    @endphp
                    <div class="flex flex-col items-center gap-1.5 h-full justify-end">
                        <span class="text-[11px] font-semibold tabular-nums text-[var(--ink-primary)]">{{ \App\Services\ReportAnalyticsService::compactPeso($bar['amount']) }}</span>
                        <div class="w-full max-w-[36px] rounded-t-md transition-all {{ $bar['isLatest'] ? 'bg-[var(--accent-amber)]' : 'bg-[var(--ink-muted)]' }}"
                             style="height: {{ $heightPct }}%;"></div>
                        <span class="text-[11px] font-medium text-[var(--ink-muted)]">{{ $bar['month'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @elseif(isset($reportData['periods']))
        <nav aria-label="Report period" class="flex flex-wrap gap-2 items-center no-print">
            <span class="hint text-xs font-semibold">Period:</span>
            @foreach($reportData['periods'] as $p)
                <a href="{{ route('reports.index', ['tab' => $tab, 'period' => $p['key'], 'q' => $search !== '' ? $search : null]) }}"
                   class="tab-pill {{ $p['active'] ? 'active' : '' }}"
                   @if($p['active']) aria-current="page" @endif>
                    {{ $p['label'] }}
                </a>
            @endforeach
        </nav>
    @endif

    {{-- REPORT TABLE PANEL --}}
    @php
        $repairsMaxCount = $tab === 'Repairs'
            ? max(1, ...array_map(static fn (array $r): int => (int) ($r[1] ?? 0), $reportData['rows'] ?: [[0, 1]]))
            : 1;
    @endphp
    <section class="panel overflow-hidden">
        <div class="px-5 py-3.5 border-b border-[var(--border-row)] bg-[var(--surface-subtle)] flex flex-wrap items-center justify-between gap-3 no-print">
            <div class="font-semibold text-sm">{{ $tab }} breakdown</div>
            <search>
                <form action="{{ route('reports.index') }}" method="GET" class="flex gap-2 items-center flex-wrap">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="hidden" name="period" value="{{ $period }}">
                    <label for="reports-search" class="visually-hidden">Search report</label>
                    <input id="reports-search" class="input-box h-9 text-xs w-full sm:w-56 bg-[var(--surface-panel)]" type="search" name="q" placeholder="Filter rows..." value="{{ $search }}">
                    <button type="submit" class="btn btn-q h-9 px-3 text-xs">Filter</button>
                    @if($search !== '')
                        <a href="{{ route('reports.index', ['tab' => $tab, 'period' => $period]) }}" class="sb text-xs">Clear</a>
                    @endif
                </form>
            </search>
        </div>

        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="reports-table-caption">
            <table class="shop-table min-w-[600px]">
                <caption id="reports-table-caption" class="visually-hidden">{{ $tab }} report</caption>
                <thead>
                    <tr>
                        @foreach($reportData['heads'] as $idx => $head)
                            <th scope="col" class="{{ $idx > 0 ? 'text-right' : '' }}">{{ $head }}</th>
                        @endforeach
                        @if($tab === 'Repairs')
                            <th scope="col" class="w-40">Share</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($reportData['rows'] as $row)
                        <tr>
                            @foreach($row as $idx => $cell)
                                <td class="{{ $idx === 0 ? 'font-semibold' : 'text-right tabular-nums' }}">{{ $cell }}</td>
                            @endforeach
                            @if($tab === 'Repairs')
                                @php
                                    $rowVal = (int) ($row[1] ?? 0);
                                    $barPct = $rowVal > 0 ? max(4, (int) round(($rowVal / $repairsMaxCount) * 100)) : 0;
                                @endphp
                                <td>
                                    <div class="h-2 rounded-full bg-[var(--surface-muted-pill)] overflow-hidden">
                                        <div class="h-full rounded-full bg-[var(--accent-amber)]" style="width: {{ $barPct }}%;"></div>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($reportData['heads']) + ($tab === 'Repairs' ? 1 : 0) }}" class="p-8 text-center hint">
                                {{ $search !== '' ? 'No records match "' . $search . '".' : 'No records found for this period.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex justify-between items-center gap-3 px-5 py-3 border-t border-[var(--border-row)] bg-[var(--surface-subtle)] text-xs">
            <span class="hint">Showing {{ count($reportData['rows']) }} of {{ $totalRows }} rows</span>
            <span class="hint">{{ $tab }} report</span>
        </div>
    </section>

    {{-- CSV EXPORT PREVIEW MODAL --}}
    <dialog x-modal="exportOpen"
            @close="exportOpen = false"
            closedby="any"
            aria-labelledby="export-csv-title"
            class="shop-dialog shop-dialog--wide border-t-4 border-t-[var(--accent-amber)]">
        <div class="p-6 flex flex-col gap-3.5">
            <h2 id="export-csv-title" class="hd text-[26px] leading-tight m-0">{{ $tab }} CSV preview</h2>
            <label for="reports-csv-preview" class="visually-hidden">CSV export preview</label>
            <textarea id="reports-csv-preview" class="input-box font-mono text-xs min-h-[220px]" readonly>{{ $csvPreview }}</textarea>
            <div class="flex gap-2.5 justify-end no-print">
                <button type="button" class="btn btn-q" @click="exportOpen = false">Close</button>
            </div>
        </div>
    </dialog>
</main>
@endsection
