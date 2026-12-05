<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Consolidated quotation {{ $order->reference_number }}</title>
    <style>
        body { font: 15px/1.5 system-ui, sans-serif; max-width: 56rem; margin: 2rem auto; padding: 0 1rem; color: #111; }
        h1, h2, h3, p { margin: 0 0 .5rem; }
        .muted { color: #555; font-size: .9rem; }
        table { width: 100%; border-collapse: collapse; margin: 1.25rem 0; }
        th, td { padding: .6rem .5rem; text-align: left; vertical-align: top; border-bottom: 1px solid #d4d4d4; overflow-wrap: anywhere; }
        th.num, td.num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .summary { margin-top: 1rem; border-top: 2px solid #111; padding-top: .75rem; display: flex; flex-direction: column; gap: .35rem; align-items: flex-end; }
        .summary-row { display: flex; justify-content: space-between; gap: 2rem; min-width: 18rem; }
        .summary-row.total { font-size: 1.15rem; font-weight: 700; padding-top: .35rem; border-top: 1px solid #ccc; }
        .actions { margin-top: 1.5rem; display: flex; gap: .5rem; }
        @media screen { .quotation-lines { max-inline-size: 100%; overflow-x: auto; } .quotation-lines table { min-inline-size: 42rem; } }
        @media print { .no-print { display: none; } body { margin: 0; padding: 0; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <h1>iRepairLink</h1>
    <p class="muted">iRepair Gadget Service Center · RH7 Sinsuat Ave, Cotabato City</p>
    <h2 style="margin-top: 1rem;">Consolidated repair quotation</h2>
    <p><strong>Repair order {{ $order->reference_number }}</strong> · {{ now()->format('M j, Y') }}</p>
    <p class="muted">{{ $order->customer->name }} · {{ $order->customer->mobile }}{{ $order->customer->email ? ' · '.$order->customer->email : '' }}</p>

    <div class="quotation-lines" tabindex="0" role="region" aria-label="Itemized device estimates">
    <table>
        <thead>
            <tr>
                <th scope="col">Device</th>
                <th scope="col">Diagnosis &amp; repair plan</th>
                <th scope="col" class="num">Parts</th>
                <th scope="col" class="num">Labor &amp; fees</th>
                <th scope="col" class="num">Discount</th>
                <th scope="col">Decision</th>
                <th scope="col" class="num">Estimate</th>
            </tr>
        </thead>
        <tbody>
            @php
                $approvedSum = 0.0;
                $pendingSum = 0.0;
            @endphp
            @foreach($jobs as $job)
                @php
                    $quote = $job->latestQuotation ?? $job->approvedQuotation;
                    $parts = (float) ($quote?->parts_cost ?? 0);
                    $laborAndFees = (float) ($quote?->labor_cost ?? 0) + (float) ($quote?->service_fee ?? 0);
                    $discount = (float) ($quote?->discount ?? 0);
                    $total = $quote ? (float) $quote->estimated_total : null;
                    if ($quote?->isApproved() && $total !== null) {
                        $approvedSum += $total;
                    } elseif ($quote?->isPending() && $total !== null) {
                        $pendingSum += $total;
                    }
                @endphp
                <tr>
                    <td>
                        <strong>{{ $job->deviceSummaryLabel() }}</strong>
                        <div class="muted">{{ $job->ticket_number }}</div>
                    </td>
                    <td>
                        @if($quote)
                            <div><strong>v{{ $quote->version }}:</strong> {{ $quote->identified_problem ?: $job->problem_description }}</div>
                            @if($quote->recommended_repair)
                                <div class="muted">{{ $quote->recommended_repair }}</div>
                            @endif
                            @if($quote->parts_summary)
                                <div class="muted">Parts: {{ $quote->parts_summary }}</div>
                            @endif
                        @else
                            <div class="muted">Pending diagnosis &amp; estimate</div>
                        @endif
                    </td>
                    <td class="num">{{ $quote ? '₱'.number_format($parts, 2) : '—' }}</td>
                    <td class="num">{{ $quote ? '₱'.number_format($laborAndFees, 2) : '—' }}</td>
                    <td class="num">{{ $quote && $discount > 0 ? '−₱'.number_format($discount, 2) : '—' }}</td>
                    <td>{{ $quote ? $quote->approval_status : 'Pending' }}</td>
                    <td class="num"><strong>{{ $total !== null ? '₱'.number_format($total, 2) : 'Pending' }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>

    <div class="summary">
        <div class="summary-row">
            <span>Approved devices total</span>
            <span>₱{{ number_format($approvedSum, 2) }}</span>
        </div>
        @if($pendingSum > 0)
            <div class="summary-row">
                <span>Pending approval total</span>
                <span>₱{{ number_format($pendingSum, 2) }}</span>
            </div>
        @endif
        <div class="summary-row total">
            <span>Combined quoted total</span>
            <span>₱{{ number_format($approvedSum + $pendingSum, 2) }}</span>
        </div>
    </div>

    <p class="muted" style="margin-top: 1.25rem;">Each device repair may be approved or declined independently. Work proceeds only on approved estimates.</p>

    <div class="actions no-print">
        <button type="button" onclick="window.print()">Print or save as PDF</button>
    </div>
</body>
</html>
