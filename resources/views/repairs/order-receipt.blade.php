<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Device intake receipt {{ $order->reference_number }}</title>
    <style>
        body { font: 15px/1.5 system-ui, sans-serif; max-width: 52rem; margin: 2rem auto; padding: 0 1rem; color: #111; }
        h1, h2, p { margin: 0 0 .6rem; }
        table { width: 100%; border-collapse: collapse; margin: 1.25rem 0; table-layout: fixed; }
        th, td { padding: .5rem; text-align: left; vertical-align: top; border-bottom: 1px solid #bbb; overflow-wrap: anywhere; }
        @media print { .no-print { display: none !important; } body { margin: 0; padding: 0; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
    @include('partials.thermal-print')
</head>
<body>
    <div class="receipt-head" style="display:flex;justify-content:space-between;align-items:flex-start;gap:1.25rem;flex-wrap:wrap;margin-bottom:1rem;">
        <div>
            <h1>iRepairLink</h1>
            <x-shop-letterhead />
            <h2>Device intake receipt</h2>
            <p><strong>Tracking reference {{ $order->reference_number }}</strong></p>
            <p>{{ ($order->intake_receipt['customer'] ?? $order->customer->name) }} · {{ $order->created_at->format('M j, Y g:i a') }}</p>
        </div>
        @if(! empty($qrCode['path']))
            <div style="text-align:center;flex-shrink:0;">
                <svg viewBox="{{ $qrCode['viewBox'] }}" width="96" height="96" role="img" aria-label="QR code to track repair {{ $order->reference_number }}" style="display:block;border:1px solid #ccc;padding:4px;background:#fff;">
                    <path d="{{ $qrCode['path'] }}" fill="#111" />
                </svg>
                <small style="display:block;font-size:11px;color:#444;margin-top:4px;">Scan to track status</small>
            </div>
        @endif
    </div>
    <table>
        <thead><tr><th scope="col">Device</th><th scope="col">Reported issue</th></tr></thead>
        <tbody>
            @if($order->intake_receipt)
                @foreach($order->intake_receipt['devices'] as $device)
                    <tr><th scope="row">{{ $device['device'] }} <small>{{ $device['job'] }}</small><small style="display:block;font-weight:400;">Accessories left: {{ ($device['accessories'] ?? null) ?: 'none' }}</small></th><td>{{ $device['issue'] }}</td></tr>
                @endforeach
            @else
            @foreach($order->jobs as $job)
                @forelse($job->ticketDevices as $entry)
                    <tr><td>{{ $entry->device?->brand_model }}<small style="display:block;">Accessories left: {{ $job->intake_accessories ?: 'none' }}</small></td><td>{{ $entry->problem_description }}</td></tr>
                @empty
                    <tr><td>{{ $job->device?->brand_model }}<small style="display:block;">Accessories left: {{ $job->intake_accessories ?: 'none' }}</small></td><td>{{ $job->problem_description }}</td></tr>
                @endforelse
            @endforeach
            @endif
        </tbody>
    </table>
    <p><strong>Total devices received</strong> {{ $order->jobs->sum(fn ($job) => max($job->ticketDevices->count(), 1)) }}</p>
    <p>Track your devices at {{ $trackUrl ?? route('portal.track', ['ref' => $order->reference_number]) }} using your tracking reference.</p>
    <p>Estimates are subject to diagnosis and customer approval. Keep this receipt for pickup.</p>
    <div class="no-print" style="display:flex;gap:.75rem;align-items:center;margin-top:1rem;">
        <button type="button" onclick="window.print()">Print or save as PDF</button>
        <a href="{{ route('repair-orders.show', $order) }}">Back to repair order</a>
    </div>
</body>
</html>
