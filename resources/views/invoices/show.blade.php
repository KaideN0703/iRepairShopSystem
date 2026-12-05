@extends('layouts.staff')
@section('title', 'Invoice ' . $invoice->invoice_number)
@section('crumb')
    <a href="{{ route('invoices.index') }}" class="hint text-sm no-underline hover:underline">{{ auth()->user()->isCashier() ? 'Payment queue' : 'Transactions' }}</a>
    <span class="hint" aria-hidden="true">/</span>
    <span>{{ $invoice->invoice_number }}</span>
@endsection

@section('content')
@php
    $user = auth()->user();
    $partsCovered = $ticket?->partsUsed->pluck('part_name')->implode(', ') ?: 'the serviced components';
    $canModifyItems = $user->can('modifyItems', $invoice);
    $canRecordPayment = $user->can('recordPayment', $invoice);
    $canReleaseDevice = $user->can('releaseDevice', $invoice);
    $canViewRepairTicket = $ticket !== null && $user->can('view', $ticket);
    $isEligibleForPayment = (bool) ($ticket?->isEligibleForPayment());
    $isEligibleForRelease = (bool) ($ticket?->isEligibleForRelease());
@endphp

<div class="flex-1 min-w-0 flex flex-col" x-data="{ addItemOpen: false }">
    <main class="flex-1 min-w-0 w-full max-w-[1600px] mx-auto px-4 sm:px-7 pt-6 pb-12 flex flex-col gap-5">
        {{-- HEADER --}}
        <header class="flex flex-wrap gap-4 items-end justify-between">
            <div>
                <div class="flex items-center gap-3 no-print mb-1">
                    <a href="{{ route('invoices.index') }}" class="hint text-sm no-underline hover:underline flex items-center gap-1 min-h-[36px]">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
                        Back to {{ $user->isCashier() ? 'payment queue' : 'transactions' }}
                    </a>
                    @if($canViewRepairTicket)
                        <span class="hint" aria-hidden="true">&middot;</span>
                        <a href="{{ route('repairs.show', $ticket) }}" class="hint text-sm no-underline hover:underline min-h-[36px] inline-flex items-center">
                            View repair {{ $ticket->ticket_number }}
                        </a>
                    @endif
                </div>
                <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">{{ $invoice->isPaid() ? 'Official Receipt' : 'Invoice' }} {{ $invoice->invoice_number }}</h1>
                <p class="hint mt-1 mb-0 text-sm">
                    Issued {{ ($invoice->issued_at ?? $invoice->created_at)?->format('j M Y') }}
                    @if($ticket) · Reference {{ $ticket->trackingReference() }} @endif
                    @if($ticket?->repairOrder)<a class="lkb ml-1" href="{{ route('repair-orders.show', $ticket->repairOrder) }}">View repair order</a>@endif
                    · Counter payment only.
                </p>
            </div>
            <div class="flex flex-wrap gap-2 items-center">
                @if($ticket)
                    <span class="{{ $ticket->chipClass() }}">Repair: {{ $ticket->status }}</span>
                @endif
                @if($invoice->isPaid())
                    <span class="chip rd text-sm py-1.5 px-3.5">
                        Paid · {{ $invoice->payment_method ?: 'Cash' }}
                    </span>
                @else
                    <span class="chip wp text-sm py-1.5 px-3.5">
                        Unpaid
                    </span>
                @endif
            </div>
        </header>

        <div class="workbench-grid">
            {{-- LEFT COLUMN: SUMMARY, APPROVED QUOTATION, LINE ITEMS, WARRANTY --}}
            <div class="min-w-0 flex flex-col gap-5">
                <section class="panel px-6 py-5 grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-4">
                    <div>
                        <div class="hint text-xs">Customer</div>
                        <div class="font-semibold">{{ $invoice->customer?->name ?? 'Customer' }}</div>
                        <div class="hint text-xs">{{ $invoice->customer?->mobile ?? '—' }}</div>
                    </div>
                    <div>
                        <div class="hint text-xs">Device</div>
                        <div class="font-semibold">{{ $ticket?->device?->brand_model ?? '—' }}</div>
                        <div class="hint text-xs">{{ $ticket?->device?->type ?? 'Device' }}</div>
                    </div>
                    <div>
                        <div class="hint text-xs">Approved quotation</div>
                        @if($invoice->approvedQuotation)
                            <div class="font-semibold tabular-nums">v{{ $invoice->approvedQuotation->version }} · ₱{{ number_format((float) $invoice->approvedQuotation->estimated_total, 2) }}</div>
                            <div class="hint text-xs">Approved {{ $invoice->approvedQuotation->decided_at?->format('M j, Y g:i a') }}</div>
                        @elseif($ticket?->approved_amount !== null)
                            <div class="font-semibold tabular-nums">v{{ $ticket->approved_quotation_version ?? 1 }} · ₱{{ number_format((float) $ticket->approved_amount, 2) }}</div>
                            <div class="hint text-xs">Locked to customer approval</div>
                        @else
                            <div class="font-semibold text-[#9A2A14]">Not approved</div>
                            <div class="hint text-xs">Awaiting technician quotation approval</div>
                        @endif
                    </div>
                </section>

                <section class="panel overflow-hidden pb-5">
                    <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="invoice-items-caption">
                        <table class="shop-table min-w-[560px]">
                            <caption id="invoice-items-caption" class="visually-hidden">Invoice {{ $invoice->invoice_number }} line items</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Item</th>
                                    <th scope="col" class="!text-right">Qty</th>
                                    <th scope="col" class="!text-right">Unit price</th>
                                    <th scope="col" class="!text-right">Amount</th>
                                    @if($canModifyItems)
                                        <th scope="col" class="w-16 no-print"><span class="visually-hidden">Remove</span></th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($invoice->items as $item)
                                    <tr>
                                        <td>
                                            <div class="font-semibold">{{ $item->description }}</div>
                                            @if($item->subtitle)
                                                <div class="hint">{{ $item->subtitle }}</div>
                                            @endif
                                        </td>
                                        <td class="!text-right tabular-nums">{{ $item->quantity }}</td>
                                        <td class="!text-right tabular-nums">₱{{ number_format((float) $item->unit_price, 2) }}</td>
                                        <td class="!text-right tabular-nums font-semibold">₱{{ number_format((float) $item->amount, 2) }}</td>
                                        @if($canModifyItems)
                                            <td class="!text-right no-print">
                                                @if($item->item_type === 'addon')
                                                    <form action="{{ route('invoices.items.destroy', [$invoice, $item]) }}" method="POST">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-xs text-[#9A2A14] min-h-[36px] px-2 underline bg-transparent border-0 cursor-pointer" title="Remove add-on">Remove</button>
                                                    </form>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $canModifyItems ? 5 : 4 }}" class="p-5 hint">No billable items recorded yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-wrap gap-4 justify-between items-end px-3 pt-4">
                        <div class="no-print">
                            @if($canModifyItems)
                                <button type="button" class="btn btn-q" @click="addItemOpen = true">Add line item</button>
                            @else
                                <span class="hint text-xs">Totals are locked to the customer-approved repair quotation.</span>
                            @endif
                        </div>
                        <div class="min-w-[260px] ml-auto">
                            <div class="flex justify-between gap-4 py-1.5">
                                <span class="hint text-sm">Subtotal</span>
                                <span class="tabular-nums">₱{{ number_format((float) $invoice->subtotal, 2) }}</span>
                            </div>
                            @if((float) $invoice->discount > 0)
                                <div class="flex justify-between gap-4 py-1.5">
                                    <span class="hint text-sm">Approved discount</span>
                                    <span class="tabular-nums">−₱{{ number_format((float) $invoice->discount, 2) }}</span>
                                </div>
                            @endif
                            <div class="flex justify-between gap-4 border-t border-[#D8DDD6] mt-1.5 pt-3 items-baseline">
                                <span class="hd text-xl">Total due</span>
                                <span class="hd text-[26px] tabular-nums">₱{{ number_format((float) $invoice->total_due, 2) }}</span>
                            </div>
                            @if($invoice->isPaid())
                                <div class="flex justify-between gap-4 pt-2 text-[#17502F] font-semibold">
                                    <span>Amount tendered ({{ $invoice->payment_method }})</span>
                                    <span class="tabular-nums">₱{{ number_format((float) $invoice->amount_received, 2) }}</span>
                                </div>
                                <div class="flex justify-between gap-4 pt-1 hint">
                                    <span>Change given</span>
                                    <span class="tabular-nums">₱{{ number_format((float) $invoice->change_given, 2) }}</span>
                                </div>
                                @if($invoice->payment_reference)
                                    <div class="flex justify-between gap-4 pt-1 hint text-xs">
                                        <span>Reference #</span>
                                        <span class="font-mono">{{ $invoice->payment_reference }}</span>
                                    </div>
                                @endif
                                <div class="flex justify-between gap-4 pt-1 hint text-xs">
                                    <span>Processed by</span>
                                    <span>{{ $invoice->processedBy?->name ?? 'Counter Staff' }} · {{ $invoice->paid_at?->format('M j, Y g:i a') }}</span>
                                </div>
                            @endif
                        </div>
                    </div>
                </section>

                @if($ticket && $ticket->partsUsed->isNotEmpty())
                    <section class="panel px-6 py-4">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-2.5">
                            <h2 class="hd text-[18px] leading-tight m-0">Parts consumed on this repair</h2>
                            <span class="hint text-xs">Inventory verification — already covered by approved quotation totals</span>
                        </div>
                        <div class="flex flex-col divide-y divide-[#EEEBE3]">
                            @foreach($ticket->partsUsed as $usedPart)
                                <div class="py-1.5 flex items-center justify-between gap-3 text-xs">
                                    <div class="min-w-0">
                                        <span class="font-semibold">{{ $usedPart->part_name }}</span>
                                        <span class="hint ml-1 tabular-nums">× {{ $usedPart->quantity }}</span>
                                    </div>
                                    <span class="tabular-nums hint">₱{{ number_format((float) $usedPart->unit_price * (int) $usedPart->quantity, 2) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if($ticket?->warranty)
                    @include('partials.warranty-card', [
                        'warranty' => $ticket->warranty,
                        'deviceLabel' => $ticket->deviceSummaryLabel(),
                        'repairLabel' => $ticket->approvedQuotation?->recommended_repair ?: $partsCovered,
                    ])
                @else
                    <section class="panel px-6 py-4">
                        <h2 class="hd text-[22px] leading-tight">Warranty</h2>
                        <p class="hint mt-1.5 mb-0 text-sm">
                            Covers {{ $partsCovered }} for {{ $warrantyDays }} days from pickup.
                            It starts once this invoice is paid and the device is released by the Cashier, and prints with the official receipt.
                        </p>
                    </section>
                @endif
            </div>

            {{-- RIGHT COLUMN: PAYMENT COLLECTION, RECEIPT & DEVICE RELEASE --}}
            <aside class="flex-[1_1_350px] min-w-0 flex flex-col gap-5 no-print">
                {{-- COLLECT PAYMENT (ONLY WHEN UNPAID & ELIGIBLE & CASHIER/ADMIN) --}}
                @if(! $invoice->isPaid())
                    <section class="panel p-6 flex flex-col gap-4"
                             x-data="paymentCalculator({{ $invoice->balanceDue() }}, {{ (float) $invoice->discount }}, {{ (float) $invoice->subtotal }})">
                        <h2 class="hd text-[20px] leading-tight">Collect counter payment</h2>

                        <div class="bg-[#111] text-white rounded-md px-4 py-3.5 flex justify-between items-baseline">
                            <span class="font-semibold">Approved balance due</span>
                            <span class="hd text-[26px] text-[#F5A623] tabular-nums">
                                ₱{{ number_format((float) $invoice->total_due, 2) }}
                            </span>
                        </div>

                        @if($canRecordPayment && $isEligibleForPayment)
                            <form action="{{ route('invoices.pay', $invoice) }}" method="POST" class="flex flex-col gap-4">
                                @csrf
                                <fieldset class="border-0 p-0 m-0 min-w-0">
                                    <legend class="p-0 mb-1.5 font-semibold text-[13px]">Payment method</legend>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach(['Cash', 'GCash', 'Bank transfer'] as $pm)
                                            <label class="inline-flex items-center gap-2 min-h-[42px] px-4 border rounded-full font-semibold cursor-pointer text-sm"
                                                   :class="method === '{{ $pm }}' ? 'border-[#111] bg-[#FFF3DA]' : 'border-[#98A59D] bg-white'">
                                                <input type="radio" name="payment_method" value="{{ $pm }}" x-model="method" class="w-[18px] h-[18px] m-0 accent-[#C77700]">
                                                {{ $pm }}
                                            </label>
                                        @endforeach
                                    </div>
                                    <p class="hint mt-2 mb-0 text-xs">Counter payments only. Approved amount cannot be altered at the register.</p>
                                </fieldset>

                                <div class="fld">
                                    <label for="amt">Amount received (₱)</label>
                                    <input class="input-box" id="amt" name="amount_received" type="number" step="0.01" min="{{ number_format((float) $invoice->total_due, 2, '.', '') }}" placeholder="{{ number_format((float) $invoice->total_due, 2, '.', '') }}" x-model="amountReceived" required>
                                </div>

                                <div class="fld">
                                    <label for="ref">Reference number (for GCash or bank)</label>
                                    <input class="input-box" id="ref" name="payment_reference" type="text" value="{{ old('payment_reference', $invoice->payment_reference) }}" placeholder="Optional for cash">
                                </div>

                                <div class="flex justify-between font-semibold pt-1">
                                    <span>Change to give</span>
                                    <span class="tabular-nums" x-text="formatPeso(changeToGive)">₱0.00</span>
                                </div>

                                <div class="flex flex-col gap-2.5 border-t border-[#D8DDD6] pt-4">
                                    <button type="submit" name="print_receipt" value="1" class="btn btn-p w-full">Confirm payment &amp; print receipt</button>
                                    <button type="submit" class="btn btn-q w-full">Confirm payment</button>
                                </div>
                            </form>
                        @elseif($canRecordPayment && ! $isEligibleForPayment)
                            <div class="p-3.5 rounded-md bg-[#FFF3DA] border border-[#E5D2B2] text-xs text-[#6B4A00]">
                                <strong>Not eligible for payment yet.</strong> A repair can only be paid once the Technician has recorded customer approval on the latest quotation and marked the repair <strong>Ready for pickup</strong>.
                            </div>
                        @else
                            <div class="p-3.5 rounded-md bg-[#FBFAF7] border border-[#E3DFD5] text-xs hint">
                                Read-only monitoring view. Only the Cashier can process counter payments and release devices.
                            </div>
                        @endif
                    </section>
                @else
                    {{-- PAID CONFIRMATION + DEVICE RELEASE --}}
                    <section class="panel p-6 flex flex-col gap-4">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="hd text-[20px] leading-tight m-0">Payment settled</h2>
                            <span class="chip rd">Paid</span>
                        </div>
                        <p class="hint text-xs m-0">
                            Settled via <strong>{{ $invoice->payment_method ?: 'Cash' }}</strong> on {{ $invoice->paid_at?->format('M j, Y g:i a') }}. Duplicate payments are blocked automatically.
                        </p>
                        <button type="button" class="btn btn-q w-full" onclick="window.print()">Print official receipt</button>

                        @if($ticket && $ticket->status === 'Released')
                            <div class="p-3.5 rounded-md bg-[#DDF0E3] text-[#17502F] text-sm flex flex-col gap-1">
                                <div class="font-bold">Device released</div>
                                <div class="text-xs">
                                    Handed over to <strong>{{ $ticket->signature_name ?: $invoice->customer?->name }}</strong>
                                    on {{ $ticket->released_at?->format('M j, Y g:i a') }}
                                    @if($ticket->releasedBy) by {{ $ticket->releasedBy->name }} @endif.
                                </div>
                            </div>
                        @elseif($isEligibleForRelease && $canReleaseDevice)
                            <div class="border-t border-[#D8DDD6] pt-4 flex flex-col gap-3" x-data="signaturePad('')">
                                <h3 class="hd text-lg m-0">Complete device release</h3>
                                <p class="hint text-xs m-0">Payment is confirmed. Complete customer handover to mark the device <strong>Released</strong> and activate warranty.</p>
                                <form action="{{ route('invoices.release', $invoice) }}" method="POST" class="flex flex-col gap-3">
                                    @csrf
                                    <div class="fld">
                                        <label for="rel-name">Received by (optional — defaults to customer name)</label>
                                        <input id="rel-name" name="received_by_name" type="text" class="input-box" value="{{ old('received_by_name', $invoice->customer?->name) }}" placeholder="{{ $invoice->customer?->name }}">
                                    </div>
                                    <input type="hidden" name="signature_svg_path" :value="sigPath">
                                    <div class="fld">
                                        <span class="hint text-xs">Optional handover signature (not required):</span>
                                        <svg viewBox="0 0 520 120" width="100%" height="90" role="img" aria-label="Optional release signature pad"
                                             class="border border-[#98A59D] rounded bg-white touch-none cursor-crosshair"
                                             @pointerdown="startDraw($event)"
                                             @pointermove="moveDraw($event)"
                                             @pointerup="endDraw()"
                                             @pointerleave="endDraw()">
                                            <path :d="sigPath" fill="none" stroke="#111" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"></path>
                                        </svg>
                                        <div><button type="button" class="sb text-xs" @click="clearPad()">Clear signature</button></div>
                                    </div>
                                    @if(str_starts_with($ticket->ticket_number, 'JOB-'))
                                        <label class="flex items-start gap-2"><input type="checkbox" name="identity_confirmed" value="1" required> I verified the recipient’s identity and confirmed they accepted the device.</label>
                                    @endif
                                    <button type="submit" class="btn btn-p w-full">Confirm handover &amp; mark Released</button>
                                </form>
                            </div>
                        @elseif($isEligibleForRelease)
                            <div class="p-3 rounded-md bg-[#FBFAF7] border border-[#E3DFD5] text-xs hint">
                                Payment confirmed. Awaiting Cashier handover to mark the device Released.
                            </div>
                        @endif
                    </section>
                @endif

                {{-- EMAIL RECEIPT --}}
                <section class="panel p-6 flex flex-col gap-2.5">
                    <h3 class="font-bold text-[14px] m-0">Email {{ $invoice->isPaid() ? 'official receipt' : 'invoice' }}</h3>
                    <p class="hint text-xs m-0">Send a copy directly to the customer's email address.</p>
                    <form action="{{ route('invoices.email-receipt', $invoice) }}" method="POST" class="flex flex-col gap-2">
                        @csrf
                        <div class="fld">
                            <label for="inv-email-inp" class="text-xs">Customer email</label>
                            <input class="input-box text-sm" id="inv-email-inp" name="email" type="email" autocomplete="email" spellcheck="false" value="{{ old('email', $invoice->customer?->email ?? '') }}" placeholder="customer@example.com" required>
                        </div>
                        <button type="submit" class="btn btn-q w-full flex items-center justify-center gap-2">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                            Send email {{ $invoice->isPaid() ? 'receipt' : 'invoice' }}
                        </button>
                    </form>
                </section>
            </aside>
        </div>
    </main>

    {{-- ADD LINE ITEM MODAL (ADMINISTRATOR ONLY) --}}
    @if($canModifyItems)
        <dialog x-modal="addItemOpen"
                @close="addItemOpen = false"
                closedby="any"
                aria-labelledby="add-invoice-item-title"
                class="shop-dialog border-t-4 border-t-[#F5A623]">
            <div class="p-6 flex flex-col gap-3.5">
                <h2 id="add-invoice-item-title" class="hd text-[28px] leading-tight m-0">Add line item</h2>
                <form action="{{ route('invoices.items.store', $invoice) }}" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    <div class="fld">
                        <label for="li-d">Item description</label>
                        <input class="input-box" id="li-d" name="description" type="text" placeholder="For example: Tempered glass screen protector" required>
                    </div>
                    <div class="fld">
                        <label for="li-s">Subtitle / category</label>
                        <input class="input-box" id="li-s" name="subtitle" type="text" value="Add-on">
                    </div>
                    <div class="flex gap-3">
                        <div class="fld flex-1">
                            <label for="li-q">Quantity</label>
                            <input class="input-box" id="li-q" name="quantity" type="number" min="1" max="99" value="1" required>
                        </div>
                        <div class="fld flex-1">
                            <label for="li-p">Unit price (₱)</label>
                            <input class="input-box" id="li-p" name="unit_price" type="number" step="0.01" min="0" placeholder="250.00" required>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2.5 pt-2 no-print">
                        <button type="button" class="btn btn-q" @click="addItemOpen = false">Cancel</button>
                        <button type="submit" class="btn btn-p">Add to invoice</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif
</div>

@if(request()->query('receipt') === '1')
<script>
    window.addEventListener('load', function () {
        window.print();
    });
</script>
@endif
@endsection
