<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Repair quotation {{ $ticket->trackingReference() }}</title>
    <style>
        body { font: 15px/1.5 system-ui, sans-serif; max-width: 42rem; margin: 2rem auto; padding: 0 1rem; color: #111; overflow-wrap: anywhere; }
        dt { font-weight: 600; }
        dd { margin: 0 0 .5rem; }
        @media print { .no-print { display: none; } body { margin: 0; padding: 0; } }
    </style>
</head>
<body>
    <h1>iRepairLink</h1>
    <h2>Repair quotation v{{ $quotation->version }}</h2>
    <p>Repair order <strong>{{ $ticket->trackingReference() }}</strong> · {{ $quotation->created_at->format('M j, Y') }}</p>
    <p>{{ $ticket->customer->name }} · {{ $ticket->deviceSummaryLabel() }} <small>{{ $ticket->ticket_number }}</small></p>
    <dl>
        <dt>Diagnosis</dt><dd>{{ $quotation->identified_problem ?: 'Pending' }}</dd>
        <dt>Recommended repair</dt><dd>{{ $quotation->recommended_repair ?: 'Pending' }}</dd>
        @if($quotation->parts_summary)
            <dt>Parts</dt><dd>{{ $quotation->parts_summary }}</dd>
        @endif
        @foreach(['parts_cost' => 'Replacement parts', 'labor_cost' => 'Labor', 'service_fee' => 'Service charge', 'discount' => 'Discount', 'estimated_total' => 'Estimated total'] as $field => $label)
            <dt>{{ $label }}</dt><dd>₱{{ number_format((float) $quotation->$field, 2) }}</dd>
        @endforeach
        <dt>Customer decision</dt><dd>{{ $quotation->approval_status }}</dd>
    </dl>
    <button type="button" class="no-print" onclick="window.print()">Print or save as PDF</button>
</body>
</html>
