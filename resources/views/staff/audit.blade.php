@extends('layouts.staff')
@section('title', 'Audit trail')
@section('crumb', 'Audit trail')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{ exportLogOpen: false }">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Audit trail</h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('audit.index') }}" method="GET" class="flex gap-2 flex-wrap">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <label for="audit-search" class="visually-hidden">Search audit trail</label>
                    <input id="audit-search" class="input-box w-full sm:w-60" type="search" name="q" placeholder="Search log entries" value="{{ $search }}">
                    <button type="submit" class="btn btn-q">Filter</button>
                    @if($search !== '')
                        <a href="{{ route('audit.index', ['tab' => $tab]) }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            <button type="button" class="btn btn-p" @click="exportLogOpen = true">Export log</button>
        </div>
    </header>

    <section class="grid grid-cols-1 sm:grid-cols-3 gap-3" aria-label="Audit summary">
        @foreach($tiles as $tl)
            <div class="panel px-5 py-4">
                <span class="hd text-3xl leading-none block tabular-nums">{{ $tl['n'] }}</span>
                <span class="font-semibold block mt-1 text-sm">{{ $tl['label'] }}</span>
            </div>
        @endforeach
    </section>

    <nav aria-label="Audit trail categories" class="flex flex-wrap gap-2 no-print">
        @foreach($tabs as $t)
            <a href="{{ route('audit.index', array_filter(['tab' => $t, 'q' => $search])) }}"
               class="tab-pill {{ $tab === $t ? 'active' : '' }}"
               @if($tab === $t) aria-current="page" @endif>
                {{ $t }}
            </a>
        @endforeach
    </nav>

    <section class="panel">
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="audit-table-caption">
            <table class="shop-table min-w-[640px]">
                <caption id="audit-table-caption" class="visually-hidden">Audit trail entries</caption>
                <thead>
                    <tr>
                        @foreach($heads as $head)
                            <th scope="col">{{ $head }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            @foreach($row as $idx => $cell)
                                <td class="{{ $idx === 0 ? 'hint whitespace-nowrap w-44' : '' }}">{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($heads) }}" class="p-0"><x-empty-state icon="activity" title="No audit log entries match this search" /></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex justify-between items-center gap-3 px-4 py-3 border-t border-[var(--border-panel)] bg-[var(--surface-subtle)]">
            <span class="hint">Showing {{ count($rows) }} of {{ $totalRows }} entries</span>
            <span class="hint">{{ $tab }}</span>
        </div>
        @if(isset($paginator) && $paginator->hasPages())
            <div class="px-4 py-2 border-t border-[var(--border-panel)]">{{ $paginator->links() }}</div>
        @endif
    </section>

    {{-- EXPORT AUDIT LOG MODAL --}}
    <dialog x-modal="exportLogOpen"
            @close="exportLogOpen = false"
            closedby="any"
            aria-labelledby="export-audit-title"
            class="shop-dialog shop-dialog--wide border-t-4 border-t-[#F5A623]">
        <div class="p-6 flex flex-col gap-3.5">
            <h2 id="export-audit-title" class="hd text-[30px] leading-tight m-0">Export: {{ $tab }}</h2>
            <p class="hint m-0">CSV preview of the audit log you are viewing. Copy it into a spreadsheet or print this page.</p>
            <label for="audit-csv-preview" class="visually-hidden">Audit CSV preview</label>
            <textarea id="audit-csv-preview" class="input-box font-mono text-xs min-h-[220px]" readonly>{{ $csvPreview }}</textarea>
            <div class="flex gap-2.5 justify-end no-print">
                <button type="button" class="btn btn-q" @click="exportLogOpen = false">Close</button>
                <button type="button" class="btn btn-p" onclick="window.print()">Print</button>
            </div>
        </div>
    </dialog>
</main>
@endsection
