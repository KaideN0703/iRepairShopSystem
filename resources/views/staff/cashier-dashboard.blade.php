@extends('layouts.staff')
@section('title', 'Dashboard')
@section('crumb', 'Dashboard')

@section('content')
@php
    $filters = ['all' => 'All', 'unpaid' => 'Unpaid', 'paid' => 'Paid', 'released' => 'Released'];
    $queueUrl = fn (array $parameters = []) => route('dashboard', array_filter($parameters, fn ($value) => $value !== '' && $value !== null)).'#pickup-queue';
@endphp
<main class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 pt-5 pb-10 sm:px-7">
    <header>
        <h1 class="hd m-0 text-[28px] leading-tight">Dashboard</h1>
        <p class="hint m-0 mt-1 text-sm">Today’s counter activity, {{ Str::before(auth()->user()->name, ' ') }}.</p>
    </header>

    @if($canInvoices)
        <div class="grid grid-cols-2 gap-2.5 sm:gap-3 xl:grid-cols-4" aria-label="Counter summary">
            @foreach($metrics as $label => [$value, $url])
                <a href="{{ $url }}" class="panel min-w-0 p-3 no-underline hover:border-[var(--accent-amber-deep)] sm:p-4">
                    <span class="hint block text-xs sm:text-sm">{{ $label }}</span>
                    <strong class="hd mt-1 block text-xl leading-tight tabular-nums wrap-anywhere sm:text-2xl">{{ $value }}</strong>
                </a>
            @endforeach
        </div>
    @endif

    <div @class(['grid items-start gap-4', 'xl:grid-cols-[minmax(0,13fr)_minmax(0,7fr)]' => $canInvoices])>
        @if($canInvoices)
            <section id="pickup-queue" class="panel min-w-0 scroll-mt-16" aria-labelledby="cashier-queue-heading">
                <div class="flex flex-col gap-2.5 p-3 sm:p-4">
                    <h2 id="cashier-queue-heading" class="hd m-0 text-base sm:text-lg">Pickup &amp; payment queue</h2>
                    <search>
                        <form action="{{ route('dashboard') }}#pickup-queue" method="GET" class="flex flex-wrap items-center gap-2">
                            @if($filter !== 'all') <input type="hidden" name="pickup" value="{{ $filter }}"> @endif
                            @if($releasedToday) <input type="hidden" name="when" value="today"> @endif
                            <label for="cashier-search" class="sr-only">Search by customer, device, invoice, or repair reference</label>
                            <input id="cashier-search" class="input-box min-w-0 flex-1" type="search" name="q" value="{{ $search }}" maxlength="120" placeholder="Search customer, device, invoice, or reference">
                            <button type="submit" class="btn btn-q">Search</button>
                            @if($search !== '')
                                <a href="{{ $queueUrl(['pickup' => $filter, 'when' => $releasedToday ? 'today' : null]) }}" class="lk text-sm">Clear</a>
                            @endif
                        </form>
                    </search>
                    <nav class="flex flex-wrap items-center gap-1.5" aria-label="Filter pickup and payment queue">
                        @foreach($filters as $key => $label)
                            <a href="{{ $queueUrl(['pickup' => $key === 'all' ? null : $key, 'q' => $search]) }}"
                               @if($filter === $key && ! $releasedToday) aria-current="page" @endif
                               @class([
                                   'inline-flex min-h-9 items-center rounded-md px-3 text-sm no-underline',
                                   'bg-[var(--status-warn-bg)] font-semibold text-[var(--status-warn-fg)]' => $filter === $key && ! $releasedToday,
                                   'hint hover:bg-[var(--surface-hover)]' => $filter !== $key || $releasedToday,
                               ])>{{ $label }}</a>
                        @endforeach
                        @if($releasedToday)<span class="rounded-md bg-[var(--status-warn-bg)] px-3 py-1.5 text-sm font-semibold text-[var(--status-warn-fg)]" aria-current="page">Released today</span>@endif
                    </nav>
                </div>

                @if($queue->isNotEmpty())
                    <table class="block w-full border-collapse text-left text-sm xl:table" role="table">
                        <caption class="sr-only">Devices awaiting payment or handover and released devices</caption>
                        <thead class="sr-only bg-[var(--surface-subtle)] xl:not-sr-only" role="rowgroup">
                            <tr role="row" class="hint text-xs">
                                <th class="px-4 py-2 font-medium" scope="col">Reference</th>
                                <th class="px-3 py-2 font-medium" scope="col">Customer &amp; device</th>
                                <th class="px-3 py-2 text-right font-medium" scope="col">Balance</th>
                                <th class="px-4 py-2 text-right font-medium" scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody class="block divide-y divide-[var(--border-row)] border-y border-[var(--border-row)] xl:table-row-group" role="rowgroup">
                            @foreach($queue as $job)
                                @php
                                    $invoice = $job->invoice;
                                    $isReleased = $job->released_at !== null;
                                    $isPaid = $invoice?->isPaid() ?? false;
                                    $balance = $job->isReturnOutcome() ? 0 : ($invoice?->balanceDue() ?? 0);
                                    $release = $job->orderRelease;
                                    $receiptUrl = $release && $job->repairOrder
                                        ? route('repair-orders.release-receipt', [$job->repairOrder, $release])
                                        : ($isPaid ? route('invoices.show', $invoice) : null);
                                @endphp
                                <tr role="row" class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-1 px-3 py-3 sm:px-4 xl:table-row xl:p-0">
                                    <th scope="row" role="rowheader" class="col-span-full font-semibold align-top xl:px-4 xl:py-3">
                                        <span>{{ $job->ticket_number }}</span>
                                        @if($job->repairOrder)<span class="hint block text-xs font-normal wrap-anywhere">{{ $job->trackingReference() }}</span>@endif
                                    </th>
                                    <td role="cell" class="min-w-0 align-top xl:px-3 xl:py-3">
                                        <span class="block font-semibold wrap-anywhere">{{ $job->customer?->name ?? 'Customer' }}</span>
                                        <span class="hint block text-xs wrap-anywhere">{{ $job->deviceSummaryLabel() }}</span>
                                        <span class="hint mt-1 block text-xs">{{ $isReleased ? 'Released' : ($isPaid ? 'Completed' : 'Ready for Pickup') }}</span>
                                    </td>
                                    <td role="cell" class="text-right align-top xl:px-3 xl:py-3">
                                        <span class="hint block text-xs xl:hidden">Balance</span>
                                        <span class="whitespace-nowrap font-semibold tabular-nums">₱{{ number_format($balance, 2) }}</span>
                                        <span class="hint block text-xs">{{ $isPaid ? 'Paid' : ($invoice && ! $job->isReturnOutcome() ? 'Unpaid' : 'No payment due') }}</span>
                                    </td>
                                    <td role="cell" class="col-span-full mt-1 flex justify-end align-middle xl:table-cell xl:px-4 xl:py-3 xl:text-right">
                                        @if($isReleased && $receiptUrl)
                                            <a href="{{ $receiptUrl }}" class="btn btn-q whitespace-nowrap">{{ $release?->acknowledgmentNumber() ? 'View receipt · '.$release->acknowledgmentNumber() : 'View receipt' }}</a>
                                        @elseif(! $isReleased && $invoice)
                                            <a href="{{ $invoice->counterActionUrl() }}" class="btn btn-p whitespace-nowrap">{{ $isPaid ? 'Release Device' : 'Collect Payment' }}</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if($queue->hasPages())
                        <div class="p-3 sm:p-4">{{ $queue->links() }}</div>
                    @endif
                @else
                    <p class="hint m-0 border-t border-[var(--border-row)] p-4 text-sm">{{ $search !== '' ? 'No devices match your search in this view.' : 'No devices in this view.' }}</p>
                @endif
            </section>
        @endif

        <aside class="flex min-w-0 flex-col gap-4" aria-label="Counter follow-up">
            @if($canInquiries || $canWarranty)
                <section class="panel px-3 py-3 sm:px-4" aria-labelledby="cashier-attention-heading">
                    <h2 id="cashier-attention-heading" class="hd m-0 text-base">Needs attention</h2>
                    <div class="mt-1 divide-y divide-[var(--border-row)] text-sm">
                        @if($canInquiries)
                            <a href="{{ route('inquiries.index') }}" class="flex items-center justify-between gap-2 py-2.5 no-underline hover:text-[var(--link-amber)]">
                                <span>Pending customer inquiries</span><strong class="tabular-nums">{{ $pendingInquiries }}</strong>
                            </a>
                        @endif
                        @if($canWarranty)
                            <a href="{{ route('warranty.index', ['tab' => 'active']) }}" class="flex items-center justify-between gap-2 py-2.5 no-underline hover:text-[var(--link-amber)]">
                                <span>Pending warranty claims</span><strong class="tabular-nums">{{ $pendingWarrantyClaims }}</strong>
                            </a>
                        @endif
                    </div>
                </section>
            @endif

            @if($canInvoices)
                <section class="panel p-3 sm:p-4" aria-labelledby="cashier-recent-heading">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <h2 id="cashier-recent-heading" class="hd m-0 text-base">Recent transactions</h2>
                        <a href="{{ route('invoices.index', ['tab' => 'history']) }}" class="lk text-xs">View transactions</a>
                    </div>
                    @if($recent->isEmpty())
                        <p class="hint m-0 mt-3 text-sm">No payments recorded yet.</p>
                    @else
                        <ul role="list" class="m-0 mt-2 list-none divide-y divide-[var(--border-row)] p-0">
                            @foreach($recent as $transaction)
                                <li>
                                    <a href="{{ $transaction['url'] }}" class="flex items-start justify-between gap-3 py-2.5 text-sm no-underline hover:text-[var(--link-amber)]">
                                        <span class="min-w-0">
                                            <strong class="block wrap-anywhere">{{ $transaction['reference'] }}</strong>
                                            <span class="hint block text-xs wrap-anywhere">{{ $transaction['customer'] ?? 'Customer' }}@if($transaction['method']) · {{ $transaction['method'] }}@endif</span>
                                            <time class="hint text-xs" datetime="{{ $transaction['date']->toAtomString() }}">{{ $transaction['date']->format('M j · g:i A') }}</time>
                                        </span>
                                        <strong class="whitespace-nowrap tabular-nums">₱{{ number_format((float) $transaction['amount'], 2) }}</strong>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
        </aside>
    </div>
</main>
@endsection
