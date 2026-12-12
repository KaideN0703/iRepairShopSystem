<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $payment ? 'Payment receipt' : 'Device release acknowledgment' }} {{ $order->reference_number }}</title>
    <style>
        body { font: 15px/1.5 system-ui, sans-serif; max-width: 42rem; margin: 2rem auto; padding: 0 1rem; color: #111; }
        table { width: 100%; margin: 1rem 0; border-collapse: collapse; } th, td { text-align: left; padding: .4rem; border-bottom: 1px solid #bbb; }
        li, p { overflow-wrap: anywhere; }
        @media print { .no-print { display: none; } body { margin: 0; padding: 0; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
    @include('partials.thermal-print')
</head>
<body>
    <h1>iRepairLink</h1>
    <x-shop-letterhead />
    <h2>{{ $payment ? 'Payment receipt '.$payment->receiptNumber() : 'Device release acknowledgment '.$release->acknowledgmentNumber() }}</h2>
    <p>Repair order <strong>{{ $order->reference_number }}</strong> · {{ ($payment ?? $release)->created_at->format('M j, Y g:i a') }}</p>
    @if($payment)
        <p>Customer {{ $order->intake_receipt['customer'] ?? $order->customer->name }}@if($payment->processedBy) · Cashier {{ $payment->processedBy->name }}@endif</p>
        <table>
            <thead><tr><th scope="col">Device</th><th scope="col">Invoice</th><th scope="col">Amount paid</th></tr></thead>
            <tbody>
                @foreach($payment->invoices as $allocation)
                    <tr><td>{{ $allocation->paid_device_label ?? $allocation->repairTicket->deviceSummaryLabel() }}</td><td>{{ $allocation->invoice_number }}</td><td>₱{{ number_format((float) $allocation->total_due, 2) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr><th scope="row" colspan="2">Total paid</th><td>₱{{ number_format((float) $payment->invoices->sum('total_due'), 2) }}</td></tr></tfoot>
        </table>
        <p>Method {{ $payment->payment_method }} · Received ₱{{ number_format((float) $payment->amount_received, 2) }}@if($payment->payment_method === 'Cash') · Change ₱{{ number_format((float) $payment->change_given, 2) }}@endif</p>
        @if($payment->payment_reference)<p>Transaction reference {{ $payment->payment_reference }}</p>@endif
    @else
        <p>Received by {{ $release->recipient }}@if($release->releasedBy) · Handed over by {{ $release->releasedBy->name }}@endif</p>
        <ul>
            @if($release->device_receipt)
                @foreach($release->device_receipt as $device)
                    <li>{{ $device['device'] }} <small>{{ $device['job'] }}</small><br>Accessories returned: {{ ($device['accessories'] ?? null) ?: 'none recorded' }}</li>
                @endforeach
            @else
            @foreach($release->jobs as $job)
                <li>{{ $job->deviceSummaryLabel() }}</li>
            @endforeach
            @endif
        </ul>
        @foreach($release->jobs as $job)
            @if($job->warranty)
                <p><strong>{{ $job->ticket_number }} warranty</strong> · {{ $job->warranty->durationDays() }} days from release, through {{ $job->warranty->expires_at->format('M j, Y') }}. Covers {{ $job->warranty->parts_covered }}.</p>
            @endif
        @endforeach
        @if($release->notes)<p>{{ $release->notes }}</p>@endif
        <div class="signatures" style="display:flex;gap:2rem;margin:3rem 0 1.5rem;">
            <p style="flex:1;border-top:1px solid #111;">Recipient signature</p>
            <p style="flex:1;border-top:1px solid #111;">Staff signature</p>
        </div>
    @endif
    <div class="no-print"><a href="{{ route('repair-orders.show', $order) }}">Back to repair order</a> <button type="button" onclick="window.print()">Print or save as PDF</button></div>
</body>
</html>
