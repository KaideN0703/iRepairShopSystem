@extends('layouts.staff')
@section('title', auth()->user()->isCashier() ? 'Counter queue & receipts' : 'Transactions & invoices')
@section('crumb', auth()->user()->isCashier() ? 'Counter queue' : 'Transactions')

@section('content')
@php
    $user = auth()->user();
    $tabLabels = [
        'collect' => 'Collect payment ('.$awaitingPaymentCount.')',
        'release' => 'Release paid device ('.$awaitingReleaseCount.')',
        'returns' => 'Return without repair ('.$returnCount.')',
        'history' => 'History & receipts ('.$paidCount.')',
        'all' => 'All invoices ('.$totalInvoicesCount.')',
    ];
@endphp

<main class="flex-1 min-w-0 px-4 sm:px-7 pt-6 pb-10 flex flex-col gap-5">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            @if($user->isManager())
                <div class="mb-1"><span class="chip dg">Read-only monitoring</span></div>
            @endif
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">
                {{ $user->isCashier() ? ($historyToday ? 'Today’s transactions' : ($tab === 'history' ? 'Transactions & receipts' : 'Pickup & payments')) : 'Transactions & invoices' }}
            </h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('invoices.index') }}" method="GET" class="flex gap-2 flex-wrap items-center">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    @if($historyToday) <input type="hidden" name="when" value="today"> @endif
                    <label for="invoices-search" class="visually-hidden">Search payment queue or invoices</label>
                    <input id="invoices-search" class="input-box w-full sm:w-64" type="search" name="q" placeholder="Ref #, invoice, customer, device" value="{{ $search }}">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '')
                        <a href="{{ route('invoices.index', ['tab' => $tab]) }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
        </div>
    </header>

    @if($pickupOrders?->isNotEmpty())
        <section class="panel p-4 sm:p-5" aria-labelledby="counter-orders">
            <h2 class="hd h2" id="counter-orders">Matching repair orders</h2>
            <ul class="list-none m-0 p-0 divide-y divide-[var(--border-row)]">
                @foreach($pickupOrders as $order)
                    <li class="flex flex-wrap justify-between items-center gap-2 py-2">
                        <div><strong>{{ $order->reference_number }}</strong> <span class="hint">{{ $order->customer->name }}</span>
                        </div>
                        <a class="btn btn-q" href="{{ route('repair-orders.show', $order) }}">View order</a>
                    </li>
                @endforeach
            </ul>
            {{ $pickupOrders->links() }}
        </section>
    @endif

    <nav aria-label="Payment sections" class="flex flex-wrap gap-2 no-print">
        @foreach($tabs as $t)
            <a href="{{ route('invoices.index', array_filter(['tab' => $t, 'q' => $search ?: null])) }}"
               class="tab-pill {{ $tab === $t ? 'active' : '' }}"
               @if($tab === $t) aria-current="page" @endif>
                {{ $tabLabels[$t] ?? ucfirst($t) }}
            </a>
        @endforeach
    </nav>

    @if($tab === 'returns')
        <section class="panel p-4" aria-label="Devices to return without repair">
            @forelse($returnJobs as $job)
                <div class="flex flex-wrap justify-between items-center gap-2 py-2 border-b border-[var(--border-row)]">
                    <div><strong>{{ $job->deviceSummaryLabel() }}</strong> · {{ $job->customer->name }}
                        <span class="hint block">{{ $job->trackingReference() }} · {{ $job->staffStatusLabel() }}</span>
                    </div>
                    @php
                        $returnUrl = route('repair-orders.show', ['repairOrder' => $job->repairOrder, 'device' => $job->id]);
                    @endphp
                    @if($user->isCashier() || $user->isAdministrator())
                        <a class="btn btn-q" href="{{ $returnUrl }}#order-release-heading">Return device</a>
                    @else
                        <a class="btn btn-q" href="{{ $returnUrl }}">View repair order</a>
                    @endif
                </div>
            @empty
                <p class="hint">No matching devices are waiting for return.</p>
            @endforelse
            {{ $returnJobs->links() }}
        </section>
    @else
    <section class="panel">
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="invoices-table-caption">
            <table class="shop-table min-w-[900px]">
                <caption id="invoices-table-caption" class="visually-hidden">Payment queue and invoice records</caption>
                <thead>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Customer &amp; device</th>
                        <th scope="col">Approved quotation</th>
                        <th scope="col">Repair status</th>
                        <th scope="col">Payment status</th>
                        <th scope="col">Method</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoices as $inv)
                        @php
                            $tk = $inv->repairTicket;
                            $canCollect = $user->can('recordPayment', $inv) && $tk?->isEligibleForPayment();
                            $canRelease = $user->can('releaseDevice', $inv) && $tk?->isEligibleForRelease();
                        @endphp
                        <tr>
                            <td>
                                <span class="font-semibold">{{ $tk?->trackingReference() ?? $inv->invoice_number }}</span>
                                @if($tk)
                                    <div class="hint text-xs">{{ $inv->invoice_number }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="font-semibold">{{ $inv->customer?->name ?? 'Customer' }}</div>
                                <div class="hint">{{ $tk?->device?->brand_model ?? '—' }}</div>
                            </td>
                            <td>
                                <div class="font-semibold tabular-nums">₱{{ number_format((float) $inv->total_due, 2) }}</div>
                                <div class="hint text-xs">
                                    @if($tk?->approved_quotation_version)
                                        Approved v{{ $tk->approved_quotation_version }}
                                    @else
                                        {{ $tk?->quotation_status ?? 'Pending' }}
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if($tk)
                                    <span class="{{ $tk->chipClass() }}">{{ $tk->staffStatusLabel() }}</span>
                                @else
                                    <span class="hint">—</span>
                                @endif
                            </td>
                            <td>
                                <span class="{{ $inv->isPaid() ? 'chip rd' : 'chip wp' }}">{{ $inv->payment_status }}</span>
                                @if($inv->isPaid() && $inv->paid_at)
                                    <div class="hint text-xs mt-0.5">{{ $inv->paid_at->format('M j, g:i a') }}</div>
                                @endif
                            </td>
                            <td>
                                {{ $inv->payment_method ?: 'Counter' }}
                            </td>
                            <td>
                                @if($tab === 'history')
                                    <a href="{{ route('invoices.show', $inv) }}" class="sb">Payment receipt</a>
                                @elseif($canCollect)
                                    <a href="{{ $inv->counterActionUrl() }}" class="btn btn-p h-9 px-3 text-xs">Collect payment</a>
                                @elseif($canRelease)
                                    <a href="{{ $inv->counterActionUrl() }}" class="btn btn-q h-9 px-3 text-xs border-[#2E7D4F] text-[#17502F]">Release device</a>
                                @elseif($inv->isPaid())
                                    <a href="{{ route('invoices.show', $inv) }}" class="sb">View receipt</a>
                                @else
                                    <a href="{{ route('invoices.show', $inv) }}" class="sb">Inspect</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0">
                                <x-empty-state icon="receipt" :title="match ($tab) {
                                    'collect' => 'No matching devices are waiting for payment',
                                    'release' => 'No matching paid devices are waiting for release',
                                    default => 'No matching payment records found',
                                }" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif
    <p class="hint m-0">Collected today <strong class="tabular-nums">₱{{ number_format($paidTodayTotal, 2) }}</strong></p>
</main>
@endsection
