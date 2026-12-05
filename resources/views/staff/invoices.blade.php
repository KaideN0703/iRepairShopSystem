@extends('layouts.staff')
@section('title', auth()->user()->isCashier() ? 'Payment queue & receipts' : 'Transactions & invoices')
@section('crumb', auth()->user()->isCashier() ? 'Payment queue' : 'Transactions')

@section('content')
@php
    $user = auth()->user();
    $actionQueueCount = $awaitingPaymentCount + $awaitingReleaseCount;
    $tabLabels = [
        'queue' => 'Payment queue ('.$actionQueueCount.')',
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
                {{ $user->isCashier() ? 'Payment queue & receipts' : 'Transactions & invoices' }}
            </h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('invoices.index') }}" method="GET" class="flex gap-2 flex-wrap items-center">
                    <input type="hidden" name="tab" value="{{ $tab }}">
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

    @if($pickupOrders->isNotEmpty())
        <section class="panel p-4 sm:p-5" aria-labelledby="counter-orders">
            <h2 class="hd h2" id="counter-orders">{{ $search === '' ? 'Orders with devices to return' : 'Matching repair orders' }}</h2>
            <ul class="list-none m-0 p-0 divide-y divide-[var(--border-row)]">
                @foreach($pickupOrders as $order)
                    <li class="flex flex-wrap justify-between items-center gap-2 py-2">
                        <div><strong>{{ $order->reference_number }}</strong> <span class="hint">{{ $order->customer->name }}</span>
                            @if($order->awaiting_return_count)<span class="hint block">{{ $order->awaiting_return_count }} awaiting return</span>@endif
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

    <section class="grid grid-cols-2 lg:grid-cols-4 gap-3" aria-label="Payment queue summary">
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block">{{ $awaitingPaymentCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Ready for payment</span>
            <span class="hint text-xs">Approved &amp; Ready for pickup</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block text-[#17502F]">{{ $awaitingReleaseCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Paid — awaiting release</span>
            <span class="hint text-xs">Ready for customer handover</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block">{{ $paidCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Paid transactions</span>
            <span class="hint text-xs">Official receipts issued</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">₱{{ number_format($paidTodayTotal, 2) }}</span>
            <span class="font-semibold block mt-1 text-sm">Collected today</span>
            <span class="hint text-xs">Counter payments settled</span>
        </div>
    </section>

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
                                <a href="{{ route('invoices.show', $inv) }}" class="lk font-semibold">{{ $tk?->trackingReference() ?? $inv->invoice_number }}</a>
                                <div class="hint text-xs">{{ $inv->invoice_number }}</div>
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
                                    <span class="{{ $tk->chipClass() }}">{{ $tk->status }}</span>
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
                                @if($canCollect)
                                    <a href="{{ $tk?->repairOrder ? route('repair-orders.show', $tk->repairOrder) : route('invoices.show', $inv) }}" class="btn btn-p h-9 px-3 text-xs">Collect payment</a>
                                @elseif($canRelease)
                                    <a href="{{ $tk?->repairOrder ? route('repair-orders.show', $tk->repairOrder) : route('invoices.show', $inv) }}" class="btn btn-q h-9 px-3 text-xs border-[#2E7D4F] text-[#17502F]">Release device</a>
                                @elseif($inv->isPaid())
                                    <a href="{{ route('invoices.show', $inv) }}" class="sb">View receipt</a>
                                @else
                                    <a href="{{ route('invoices.show', $inv) }}" class="sb">Inspect</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 hint">
                                @if($tab === 'queue')
                                    No ready-for-pickup approved repairs are currently awaiting payment or release.
                                @else
                                    No matching payment records found.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</main>
@endsection
