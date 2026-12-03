@extends('layouts.staff')
@section('title', 'Repair order '.$order->reference_number)
@section('crumb', 'Repair order')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-7 py-6 flex flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="hd text-[28px] m-0">Repair order {{ $order->reference_number }}</h1>
            <p class="hint m-0 mt-1">{{ $order->customer->name }} · {{ $order->customer->mobile }} · {{ $order->created_at->format('M j, Y') }}</p>
        </div>
        @if(!auth()->user()->isTechnician() || $order->received_by_user_id === auth()->id())
            <a class="btn btn-q" href="{{ route('repair-orders.receipt', $order) }}">Intake receipt</a>
        @endif
    </header>

    @if($errors->any())
        <ul role="alert" class="panel m-0 py-3 pl-9 text-[var(--status-danger-fg)]">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <section class="panel p-5 flex flex-col gap-3" aria-labelledby="order-status-heading">
        <h2 id="order-status-heading" class="hd h2">{{ $summary['status'] }}</h2>
        <p class="m-0">{{ $summary['devices'] }} devices · {{ $summary['diagnosing'] }} awaiting diagnosis or being diagnosed · {{ $summary['ongoing'] }} ongoing · {{ $summary['ready'] }} ready · {{ $summary['released'] }} released · {{ $summary['returns'] }} declined, cancelled or unrepairable</p>
        @unless(auth()->user()->isTechnician())
            <dl class="grid grid-cols-2 lg:grid-cols-4 gap-3 m-0">
                @foreach(['pending' => 'Pending estimates', 'approved' => 'Approved estimates', 'declined' => 'Declined estimates', 'charges' => 'Final charges', 'paid' => 'Payments received', 'balance' => 'Outstanding balance'] as $key => $label)
                    <div><dt class="hint">{{ $label }}</dt><dd class="m-0 font-semibold tabular-nums">₱{{ number_format($summary[$key] / 100, 2) }}</dd></div>
                @endforeach
            </dl>
        @endunless
    </section>

    <section class="panel p-5" aria-labelledby="order-device-heading">
        <h2 id="order-device-heading" class="hd h2">Devices</h2>
        <ul class="m-0 p-0 list-none divide-y divide-[var(--border-row)]">
            @foreach($jobs as $job)
                <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0">
                        <strong>{{ $job->deviceSummaryLabel() }}</strong>
                        <div class="hint text-sm">{{ $job->ticket_number }} · {{ $job->technician?->name ?? 'Unassigned' }}</div>
                        <p class="m-0 mt-1 text-sm wrap-break-word">{{ $job->problem_description }}</p>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="{{ $job->chipClass() }}">{{ $job->isReturnOutcome() && $job->released_at ? 'Returned' : $job->status }}</span>
                        @can('view', $job)
                            <a class="btn btn-q" href="{{ route('repairs.show', $job) }}">View details</a>
                        @else
                            @if($job->invoice && auth()->user()->can('view', $job->invoice))
                                <a class="btn btn-q" href="{{ route('invoices.show', $job->invoice) }}">View invoice</a>
                            @endif
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    @if($canProcess)
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <section class="panel p-5">
                <h2 id="order-payment-heading" class="hd h2">Record payment</h2>
                @if($jobs->contains(fn ($job) => $job->invoice && $job->isEligibleForPayment()))
                    <form action="{{ route('repair-orders.pay', $order) }}" method="POST" class="flex flex-col gap-3" aria-labelledby="order-payment-heading">
                        @csrf
                        <fieldset class="m-0 p-0 border-0">
                            <legend class="hint mb-2">Choose devices to pay for</legend>
                            @foreach($jobs as $job)
                                @php($eligible = $job->invoice && $job->isEligibleForPayment())
                                <div class="flex items-start gap-2 py-2 border-t border-[var(--border-row)]">
                                    <input type="checkbox" id="pay-{{ $job->id }}" name="devices[]" value="{{ $job->id }}" class="mt-1" @disabled(!$eligible)>
                                    <label for="pay-{{ $job->id }}" class="min-w-0">
                                        {{ $job->deviceSummaryLabel() }} <span class="hint text-xs">{{ $job->ticket_number }}</span>
                                        <span class="hint block text-sm">{{ $eligible ? '₱'.number_format((float) ($job->approved_amount ?? $job->invoice->total_due), 2) : ($job->invoice?->isPaid() ? 'Paid' : 'Payment unavailable · '.$job->status) }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </fieldset>
                        <div class="fld"><label for="order-method">Payment method</label><select class="input-box" id="order-method" name="payment_method" required><option>Cash</option><option>GCash</option><option>Bank transfer</option></select></div>
                        <div class="fld"><label for="order-amount">Amount received</label><input class="input-box" id="order-amount" name="amount_received" type="number" step="0.01" min="0" required></div>
                        <div class="fld"><label for="order-payment-reference">Payment reference (optional)</label><input class="input-box" id="order-payment-reference" name="payment_reference" maxlength="150"></div>
                        <button class="btn btn-p self-start">Confirm payment</button>
                    </form>
                @else
                    <p class="hint m-0">No unpaid devices are ready for pickup.</p>
                @endif
            </section>
            <section class="panel p-5">
                <h2 id="order-release-heading" class="hd h2">Release devices</h2>
                @if($jobs->contains(fn ($job) => !$job->released_at && ($job->isEligibleForRelease() || $job->isReturnOutcome())))
                    <form action="{{ route('repair-orders.release', $order) }}" method="POST" class="flex flex-col gap-3" aria-labelledby="order-release-heading">
                        @csrf
                        <fieldset class="m-0 p-0 border-0">
                            <legend class="hint mb-2">Choose devices being handed over</legend>
                            @foreach($jobs as $job)
                                @php($eligible = !$job->released_at && ($job->isEligibleForRelease() || $job->isReturnOutcome()))
                                <div class="flex items-start gap-2 py-2 border-t border-[var(--border-row)]">
                                    <input type="checkbox" id="release-{{ $job->id }}" name="devices[]" value="{{ $job->id }}" class="mt-1" @disabled(!$eligible)>
                                    <label for="release-{{ $job->id }}" class="min-w-0">
                                        {{ $job->deviceSummaryLabel() }} <span class="hint text-xs">{{ $job->ticket_number }}</span>
                                        <span class="hint block text-sm">{{ $job->released_at ? 'Already handed over' : ($eligible ? ($job->isReturnOutcome() ? 'Available for return' : 'Paid and ready') : 'Release unavailable · '.$job->status) }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </fieldset>
                        <div class="fld"><label for="release-recipient">Recipient’s full name</label><input class="input-box" id="release-recipient" name="recipient" maxlength="255" required></div>
                        <div class="fld"><label for="release-notes">Accessories returned and handover notes (optional)</label><textarea class="input-box" id="release-notes" name="notes" maxlength="1000"></textarea></div>
                        <div class="flex items-start gap-2"><input type="checkbox" class="mt-1" id="release-verified" name="identity_confirmed" value="1" required><label for="release-verified">I verified the recipient’s identity and confirmed they accepted the devices.</label></div>
                        <button class="btn btn-p self-start">Confirm release</button>
                    </form>
                @else
                    <p class="hint m-0">No devices are eligible for release.</p>
                @endif
            </section>
        </div>
    @endif

    @if($payments->isNotEmpty() || $releases->isNotEmpty())
        <section class="panel p-5">
            <h2 class="hd h2">Payments and handovers</h2>
            <ul class="m-0 p-0 list-none divide-y divide-[var(--border-row)]">
                @foreach($payments as $payment)
                    <li class="py-2"><a class="lkb" href="{{ route('repair-orders.payment-receipt', [$order, $payment]) }}">Payment {{ $payment->receiptNumber() }}</a> <span class="hint">{{ $payment->created_at->format('M j, Y g:i a') }}</span></li>
                @endforeach
                @foreach($releases as $release)
                    <li class="py-2"><a class="lkb" href="{{ route('repair-orders.release-receipt', [$order, $release]) }}">Handover {{ $release->acknowledgmentNumber() }}</a> <span class="hint">{{ $release->created_at->format('M j, Y g:i a') }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</main>
@endsection
