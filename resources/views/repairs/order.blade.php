@extends('layouts.staff')
@section('title', 'Repair #'.$order->reference_number)
@section('crumb')
    <a href="{{ auth()->user()->isCashier() ? route('invoices.index') : route('repairs.index') }}" class="hint text-sm no-underline hover:underline">{{ auth()->user()->isCashier() ? 'Counter' : 'Repairs' }}</a>
    <span class="hint" aria-hidden="true">/</span>
    <span>{{ $order->reference_number }}</span>
@endsection

@section('content')
@php
    $user = auth()->user();
    $canViewReceipt = ! $user->isTechnician() || $order->received_by_user_id === $user->id || $jobs->contains(static fn ($j): bool => $j->technician_id === null);
    $hasAnyQuotation = $jobs->contains(static fn ($j): bool => $j->latestQuotation !== null || $j->approvedQuotation !== null);
    $completedCount = $summary['ready'] + $summary['released'] + $summary['returned'];
    $earliestDue = $jobs->pluck('due_date')->filter()->sort()->first();
@endphp
<main class="flex-1 min-w-0 w-full px-4 sm:px-7 pt-5 pb-12 flex flex-col gap-5">
    {{-- COMPACT REPAIR ORDER HEADER --}}
    <header class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="hd text-[26px] sm:text-[30px] leading-[1.12] tracking-tight m-0">Repair #{{ $order->reference_number }}</h1>
                    <span class="chip {{ in_array($summary['status'], ['Completed', 'Ready for Pickup'], true) ? 'rd' : ($summary['status'] === 'Cancelled' ? 'dc' : 'wp') }} shrink-0">{{ $summary['status'] }}</span>
                </div>
                <p class="hint text-sm mt-1 mb-0">
                    {{ $summary['devices'] }} {{ Str::plural('device', $summary['devices']) }}
                    · Received {{ $order->created_at->format('M j, Y') }}
                    @if($earliestDue) · Due {{ $earliestDue->format('M j, Y') }} @endif
                </p>
            </div>

            @if($canViewReceipt || $hasAnyQuotation || $payments->isNotEmpty() || $releases->isNotEmpty())
                <div class="shrink-0 no-print">
                    <button type="button"
                            id="order-docs-trigger"
                            class="btn btn-q h-9 min-h-[36px] px-3 text-xs inline-flex items-center gap-1.5"
                            popovertarget="order-docs-menu"
                            aria-haspopup="menu">
                        <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                        <span>Documents</span>
                        <svg class="w-3 h-3 opacity-70" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>
                    </button>
                    <div id="order-docs-menu" popover="auto" class="repair-popover-menu" aria-labelledby="order-docs-trigger">
                        @if($canViewReceipt)
                            <a class="repair-popover-item" href="{{ route('repair-orders.receipt', $order) }}">Intake receipt</a>
                        @endif
                        @if($hasAnyQuotation)
                            <a class="repair-popover-item" href="{{ route('repair-orders.quotation', $order) }}">Consolidated quotation</a>
                        @endif
                        @if($payments->isNotEmpty() || $releases->isNotEmpty())
                            <hr>
                            @foreach($payments as $payment)
                                <a class="repair-popover-item" href="{{ route('repair-orders.payment-receipt', [$order, $payment]) }}">Payment {{ $payment->receiptNumber() }}</a>
                            @endforeach
                            @foreach($releases as $release)
                                <a class="repair-popover-item" href="{{ route('repair-orders.release-receipt', [$order, $release]) }}">Handover {{ $release->acknowledgmentNumber() }}</a>
                            @endforeach
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div class="panel px-4 py-3.5 flex flex-col gap-0.5">
                <span class="hint text-xs">Customer</span>
                <div class="font-semibold text-[15px]">{{ $order->customer->name }}</div>
                <div class="hint text-xs mt-0.5">
                    {{ $order->customer->mobile }}@if($order->customer->email) · {{ $order->customer->email }}@endif
                </div>
            </div>
            <div class="panel px-4 py-3.5 flex flex-col gap-0.5">
                <span class="hint text-xs">Repair summary</span>
                <div class="font-semibold text-[15px]">{{ $completedCount }} of {{ $summary['devices'] }} completed</div>
                <div class="hint text-xs mt-0.5">
                    {{ $summary['ongoing'] }} ongoing
                    · {{ $summary['ready'] }} ready for pickup
                    · {{ $summary['released'] }} released
                    @if($summary['returns_due']) · {{ $summary['returns_due'] }} awaiting return @endif
                    @if($summary['returned']) · {{ $summary['returned'] }} returned @endif
                </div>
            </div>
        </div>
    </header>

    @if($errors->any())
        <ul role="alert" class="panel m-0 py-3 pl-9 text-sm text-[var(--status-danger-fg)]">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @unless($user->isTechnician())
        <section class="panel px-4 py-3.5" aria-label="Order financial summary">
            <dl class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 m-0 text-xs">
                @foreach([
                    'combined_estimates' => 'Combined estimates',
                    'approved' => 'Approved total',
                    'pending' => 'Pending approval',
                    'paid' => 'Paid',
                    'approved_unpaid' => 'Approved unpaid',
                    'balance' => 'Due at counter now',
                ] as $key => $label)
                    <div>
                        <dt class="hint">{{ $label }}</dt>
                        <dd class="m-0 mt-0.5 font-semibold text-sm tabular-nums">₱{{ number_format(($summary[$key] ?? 0) / 100, 2) }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endunless

    {{-- DEVICES LIST --}}
    <section class="flex flex-col gap-2" aria-labelledby="order-device-heading">
        <div class="flex items-baseline justify-between gap-2">
            <h2 id="order-device-heading" class="hd text-base m-0">Devices</h2>
            <span class="hint text-xs">{{ $jobs->count() }} registered {{ Str::plural('device', $jobs->count()) }}</span>
        </div>
        <div class="panel overflow-hidden divide-y divide-[var(--border-row)]">
            @foreach($jobs as $job)
                @php
                    $jobLabel = $job->isReturnOutcome() && $job->released_at
                        ? 'Returned'
                        : \App\Models\RepairTicket::workflowStepLabel($job->status);
                    $approvedQ = $job->approvedQuotation;
                @endphp
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3.5">
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold text-sm text-[var(--ink-primary)]">{{ $job->deviceSummaryLabel() }}</div>
                        <div class="hint text-xs mt-0.5">{{ $job->ticket_number }} · {{ $job->technician?->name ?? 'Unassigned' }}</div>
                        <p class="m-0 mt-1 text-xs hint wrap-break-word">{{ $job->problem_description }}</p>
                        @if(! $user->isTechnician() && ($approvedQ || $job->invoice))
                            <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] hint tabular-nums">
                                @if($approvedQ)
                                    <span>Parts ₱{{ number_format((float) $approvedQ->parts_cost, 2) }}</span>
                                    <span>Labor ₱{{ number_format((float) $approvedQ->labor_cost, 2) }}</span>
                                    @if((float) $approvedQ->discount > 0)
                                        <span>Discount −₱{{ number_format((float) $approvedQ->discount, 2) }}</span>
                                    @endif
                                    <span class="font-semibold text-[var(--ink-primary)]">Approved ₱{{ number_format((float) $approvedQ->total_amount, 2) }}</span>
                                @elseif($job->invoice)
                                    <span class="font-semibold text-[var(--ink-primary)]">Invoice ₱{{ number_format((float) $job->invoice->total_due, 2) }}</span>
                                @endif
                                @if($job->invoice?->isPaid())
                                    <span class="text-[#17502F] font-semibold">Paid ({{ $job->invoice->payment_method }})</span>
                                @endif
                            </div>
                        @endif
                    </div>
                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        <span class="{{ $job->chipClass() }}">{{ $jobLabel }}</span>
                        @if($job->invoice && $job->invoice->isPaid() && $user->can('view', $job->invoice))
                            <a class="btn btn-q h-8 min-h-[32px] px-3 text-xs no-underline" href="{{ route('invoices.show', $job->invoice) }}">Receipt</a>
                            @if($canProcess && $order->customer->email)
                                <form action="{{ route('invoices.email-receipt', $job->invoice) }}" method="POST" class="m-0">
                                    @csrf
                                    <button type="submit" class="btn btn-q h-8 min-h-[32px] px-3 text-xs">Email receipt</button>
                                </form>
                            @endif
                        @endif
                        @can('view', $job)
                            <a class="btn btn-q h-8 min-h-[32px] px-3 text-xs no-underline" href="{{ route('repairs.show', $job) }}">Open workspace</a>
                        @else
                            @if($job->invoice && ! $job->invoice->isPaid() && $user->can('view', $job->invoice))
                                <a class="btn btn-q h-8 min-h-[32px] px-3 text-xs no-underline" href="{{ route('invoices.show', $job->invoice) }}">View invoice</a>
                            @endif
                        @endcan
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- COUNTER PAYMENT & PARTIAL RELEASE (CASHIER / ADMIN) --}}
    @if($canProcess)
        @php
            $payableJobs = $jobs->filter(fn ($job) => $job->invoice && $job->isEligibleForPayment())->values();
            $releasableJobs = $jobs->filter(fn ($job) => $job->isEligibleForRelease() || $job->canReturnToCustomer())->values();
            $autoCheckPay = $payableJobs->count() === 1;
            $initialPayCents = $autoCheckPay
                ? (int) round((float) ($payableJobs->first()->approved_amount ?? $payableJobs->first()->invoice->total_due) * 100)
                : 0;
            $autoCheckRelease = $releasableJobs->count() === 1;
        @endphp
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <section class="panel p-5 flex flex-col gap-3">
                <h2 id="order-payment-heading" class="hd text-base m-0">Record payment</h2>
                @if($payableJobs->isNotEmpty())
                    <form action="{{ route('repair-orders.pay', $order) }}"
                          method="POST"
                          x-data="{
                              totalCents: {{ $initialPayCents }},
                              amountReceived: {{ $initialPayCents > 0 ? json_encode(number_format($initialPayCents / 100, 2, '.', '')) : "''" }},
                              method: 'Cash',
                              submitting: false,
                              recalc(formEl) {
                                  this.totalCents = Array.from(formEl.querySelectorAll('input[data-cents]:checked'))
                                      .reduce((sum, item) => sum + Number(item.dataset.cents), 0);
                              },
                              get totalPesos() { return this.totalCents / 100; },
                              get parsedReceived() { const v = parseFloat(this.amountReceived); return Number.isFinite(v) ? v : 0; },
                              get changePesos() { return Math.max(0, Math.round((this.parsedReceived - this.totalPesos) * 100) / 100); },
                              get canSubmit() { return !this.submitting && this.totalCents > 0 && this.parsedReceived + 0.001 >= this.totalPesos; },
                              fmt(val) { return new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(val); }
                          }"
                          @change="recalc($el)"
                          @submit="if (!canSubmit) { $event.preventDefault(); return; } submitting = true;"
                          class="flex flex-col gap-3"
                          aria-labelledby="order-payment-heading">
                        @csrf
                        <fieldset class="m-0 p-0 border-0">
                            <legend class="hint text-xs mb-2">Choose devices to pay for</legend>
                            @foreach($jobs as $job)
                                @php($eligible = $job->invoice && $job->isEligibleForPayment())
                                <div class="flex items-start gap-2 py-2 border-t border-[var(--border-row)] text-sm">
                                    <input type="checkbox"
                                           id="pay-{{ $job->id }}"
                                           @if($eligible) data-cents="{{ (int) round((float) ($job->approved_amount ?? $job->invoice->total_due) * 100) }}" @endif
                                           name="devices[]"
                                           value="{{ $job->id }}"
                                           class="mt-1"
                                           @checked($eligible && $autoCheckPay)
                                           @disabled(! $eligible)>
                                    <label for="pay-{{ $job->id }}" class="min-w-0">
                                        {{ $job->deviceSummaryLabel() }} <span class="hint text-xs">{{ $job->ticket_number }}</span>
                                        <span class="hint block text-xs">{{ $eligible ? '₱'.number_format((float) ($job->approved_amount ?? $job->invoice->total_due), 2) : ($job->invoice?->isPaid() ? 'Paid' : 'Payment unavailable · '.$job->status) }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </fieldset>
                        <div class="rounded-md bg-[#111] text-white px-3.5 py-2.5 flex items-baseline justify-between gap-3">
                            <span class="text-xs font-semibold">Selected total</span>
                            <output aria-live="polite" class="hd text-xl text-[#F5A623] tabular-nums" x-text="fmt(totalPesos)">₱{{ number_format($initialPayCents / 100, 2) }}</output>
                        </div>
                        <div class="fld">
                            <label for="order-method">Payment method</label>
                            <select class="input-box" id="order-method" name="payment_method" x-model="method" required>
                                <option value="Cash">Cash</option>
                                <option value="GCash">GCash</option>
                                <option value="Bank transfer">Bank transfer</option>
                            </select>
                        </div>
                        <div class="fld">
                            <label for="order-amount">Amount received (₱)</label>
                            <input class="input-box"
                                   id="order-amount"
                                   name="amount_received"
                                   type="number"
                                   step="0.01"
                                   min="0"
                                   x-model="amountReceived"
                                   :min="totalPesos.toFixed(2)"
                                   required>
                        </div>
                        <div class="flex items-center justify-between text-xs font-semibold">
                            <span class="hint">Change to give</span>
                            <output aria-live="polite" class="tabular-nums" x-text="fmt(changePesos)">₱0.00</output>
                        </div>
                        <div class="fld">
                            <label for="order-payment-reference">Payment reference (for GCash or bank)</label>
                            <input class="input-box" id="order-payment-reference" name="payment_reference" maxlength="150" placeholder="Optional for cash">
                        </div>
                        <button type="submit"
                                class="btn btn-p self-start disabled:opacity-50 disabled:cursor-not-allowed"
                                :disabled="!canSubmit"
                                x-text="submitting ? 'Recording payment…' : 'Confirm payment'">
                            Confirm payment
                        </button>
                    </form>
                @else
                    <p class="hint text-xs m-0">No unpaid devices are ready for pickup.</p>
                @endif
            </section>

            <section class="panel p-5 flex flex-col gap-3">
                <h2 id="order-release-heading" class="hd text-base m-0">Release devices</h2>
                @if($releasableJobs->isNotEmpty())
                    <form action="{{ route('repair-orders.release', $order) }}"
                          method="POST"
                          x-data="{ submitting: false }"
                          @submit="if (submitting) { $event.preventDefault(); return; } submitting = true;"
                          class="flex flex-col gap-3"
                          aria-labelledby="order-release-heading">
                        @csrf
                        <fieldset class="m-0 p-0 border-0">
                            <legend class="hint text-xs mb-2">Choose devices being handed over</legend>
                            @foreach($jobs as $job)
                                @php($eligible = $job->isEligibleForRelease() || $job->canReturnToCustomer())
                                <div class="flex flex-wrap items-start gap-2 py-2 border-t border-[var(--border-row)] text-sm">
                                    <input type="checkbox"
                                           id="release-{{ $job->id }}"
                                           name="devices[]"
                                           value="{{ $job->id }}"
                                           class="mt-1"
                                           @checked($eligible && $autoCheckRelease)
                                           @disabled(! $eligible)>
                                    <label for="release-{{ $job->id }}" class="min-w-0">
                                        {{ $job->deviceSummaryLabel() }} <span class="hint text-xs">{{ $job->ticket_number }}</span>
                                        <span class="hint block text-xs">{{ $job->released_at ? 'Already handed over' : ($eligible ? ($job->isReturnOutcome() ? 'Available for return' : 'Paid and ready') : 'Release unavailable · '.$job->status) }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </fieldset>
                        <div class="fld"><label for="release-recipient">Recipient’s full name</label><input class="input-box" id="release-recipient" name="recipient" value="{{ old('recipient', $order->customer->name) }}" maxlength="255" required></div>
                        <div class="fld"><label for="release-notes">Handover notes (optional)</label><textarea class="input-box" id="release-notes" name="notes" maxlength="1000">{{ old('notes') }}</textarea></div>
                        <div class="flex items-start gap-2 text-xs"><input type="checkbox" class="mt-0.5" id="release-verified" name="identity_confirmed" value="1" required><label for="release-verified">I verified the recipient’s identity and confirmed they accepted the devices.</label></div>
                        <button type="submit"
                                class="btn btn-p self-start disabled:opacity-50 disabled:cursor-not-allowed"
                                :disabled="submitting"
                                x-text="submitting ? 'Recording handover…' : 'Confirm release'">
                            Confirm release
                        </button>
                    </form>
                @else
                    <p class="hint text-xs m-0">No devices are eligible for release.</p>
                @endif
            </section>
        </div>
    @endif

    @if($activity->isNotEmpty() || $payments->isNotEmpty() || $releases->isNotEmpty())
        <details class="panel px-5 py-3.5">
            <summary class="cursor-pointer text-sm font-semibold">Order activity &amp; receipts ({{ $activity->count() + $payments->count() + $releases->count() }})</summary>
            <div class="mt-3 flex flex-col gap-4">
                @if($payments->isNotEmpty() || $releases->isNotEmpty())
                    <ul class="m-0 p-0 list-none divide-y divide-[var(--border-row)] text-sm">
                        @foreach($payments as $payment)
                            <li class="py-2"><a class="lkb" href="{{ route('repair-orders.payment-receipt', [$order, $payment]) }}">Payment {{ $payment->receiptNumber() }}</a> <span class="hint text-xs">{{ $payment->created_at->format('M j, Y g:i a') }}</span></li>
                        @endforeach
                        @foreach($releases as $release)
                            <li class="py-2"><a class="lkb" href="{{ route('repair-orders.release-receipt', [$order, $release]) }}">Handover {{ $release->acknowledgmentNumber() }}</a> <span class="hint text-xs">{{ $release->created_at->format('M j, Y g:i a') }}</span></li>
                        @endforeach
                    </ul>
                @endif
                @if($activity->isNotEmpty())
                    <ul class="m-0 p-0 list-none divide-y divide-[var(--border-row)] text-xs">
                        @foreach($activity as $event)
                            <li class="py-2"><strong>{{ $event->repairTicket->ticket_number }}</strong> · {{ $event->event_text }}
                                <span class="hint block">{{ $event->actor_name }} · {{ $event->created_at->format('M j, Y g:i a') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </details>
    @endif
</main>
@endsection
