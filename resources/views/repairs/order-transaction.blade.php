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
</head>
<body>
    <h1>iRepairLink</h1>
    <h2>{{ $payment ? 'Payment receipt '.$payment->receiptNumber() : 'Device release acknowledgment '.$release->acknowledgmentNumber() }}</h2>
    <p>Repair order <strong>{{ $order->reference_number }}</strong> · {{ ($payment ?? $release)->created_at->format('M j, Y g:i a') }}</p>
    @if($payment)
        <table>
            <thead><tr><th scope="col">Device</th><th scope="col">Invoice</th><th scope="col">Amount paid</th></tr></thead>
            <tbody>
                @foreach($payment->invoices as $allocation)
                    <tr><td>{{ $allocation->repairTicket->deviceSummaryLabel() }}</td><td>{{ $allocation->invoice_number }}</td><td>₱{{ number_format((float) $allocation->total_due, 2) }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p>Method {{ $payment->payment_method }} · Received ₱{{ number_format((float) $payment->amount_received, 2) }} · Change ₱{{ number_format((float) $payment->change_given, 2) }}</p>
    @else
        <p>Received by {{ $release->recipient }}</p>
        <ul>
            @foreach($release->jobs as $job)
                <li>{{ $job->deviceSummaryLabel() }} · {{ ($job->intake_accessories ?? $job->device?->accessories) ?: 'No accessories recorded at intake' }}</li>
            @endforeach
        </ul>
        @if($release->notes)<p>{{ $release->notes }}</p>@endif
    @endif
    <div class="no-print"><a href="{{ route('repair-orders.show', $order) }}">Back to repair order</a> <button type="button" onclick="window.print()">Print or save as PDF</button></div>
</body>
</html>
