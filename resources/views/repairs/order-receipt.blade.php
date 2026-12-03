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
        @media print { .no-print { display: none; } body { margin: 0; padding: 0; } thead { display: table-header-group; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <h1>iRepairLink</h1>
    <p>iRepair Gadget Service Center · RH7 Sinsuat Ave, Cotabato City</p>
    <h2>Device intake receipt</h2>
    <p><strong>Tracking reference {{ $order->reference_number }}</strong></p>
    <p>{{ $order->customer->name }} · {{ $order->created_at->format('M j, Y g:i a') }}</p>
    <table>
        <thead><tr><th scope="col">Device</th><th scope="col">Reported issue</th><th scope="col">Accessories received</th></tr></thead>
        <tbody>
            @foreach($order->jobs as $job)
                @forelse($job->ticketDevices as $entry)
                    <tr><td>{{ $entry->device?->brand_model }}</td><td>{{ $entry->problem_description }}</td><td>{{ ($job->intake_accessories ?? $entry->device?->accessories) ?: 'None' }}</td></tr>
                @empty
                    <tr><td>{{ $job->device?->brand_model }}</td><td>{{ $job->problem_description }}</td><td>{{ ($job->intake_accessories ?? $job->device?->accessories) ?: 'None' }}</td></tr>
                @endforelse
            @endforeach
        </tbody>
    </table>
    <p><strong>Total devices received</strong> {{ $order->jobs->sum(fn ($job) => max($job->ticketDevices->count(), 1)) }}</p>
    <p>Track your devices at {{ route('portal.track') }}. Enter the tracking reference and the last four digits of the mobile number you gave the shop.</p>
    <p>Estimates are subject to diagnosis and customer approval. Keep this receipt for pickup.</p>
    <button type="button" class="no-print" onclick="window.print()">Print or save as PDF</button>
</body>
</html>
