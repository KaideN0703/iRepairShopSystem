@php
    $ticket = $invoice->repairTicket;
    $customer = $invoice->customer;
    $items = $invoice->items;
    $issuedDate = ($invoice->paid_at ?? $invoice->updated_at)?->format('j M Y, g:i A') ?? now()->format('j M Y');
    $paymentStatusLabel = $invoice->isPaid() ? 'Paid in full' : ($invoice->payment_status ?: 'Recorded');
    $trackUrl = $ticket ? route('portal.track', [
        'ref' => $ticket->trackingReference(),
        'device' => $ticket->repair_order_id ? $ticket->id : null,
    ]) : null;
@endphp
{{ $shopName }}
@if(!empty($branchName)){{ $branchName }}
@endif
------------------------------------------------------------

Dear {{ $customer?->name ?? 'Customer' }},

Thank you for your payment. Please find your official service receipt summary below for your records.

Receipt Number: {{ $invoice->invoice_number }}
@if($ticket)
Repair Ticket: {{ $ticket->trackingReference() }} ({{ $ticket->device?->brand_model ?? 'Device' }})
@endif
Date: {{ $issuedDate }}
Payment Method: {{ $invoice->payment_method ?: 'Cash' }}
@if($invoice->payment_reference)
Reference Code: {{ $invoice->payment_reference }}
@endif
Payment Status: {{ $paymentStatusLabel }}
@if($items && $items->count() > 0)

Itemized Charges:
@foreach($items as $item)
- {{ $item->description }} (x{{ $item->quantity }}): ₱{{ number_format((float) $item->amount, 2) }}
@endforeach
@endif

Subtotal: ₱{{ number_format((float) $invoice->subtotal, 2) }}
@if((float) $invoice->discount > 0)
Discount: -₱{{ number_format((float) $invoice->discount, 2) }}
@endif
Total Amount: ₱{{ number_format((float) $invoice->total_due, 2) }}
@if((float) $invoice->amount_received > 0)
Amount Tendered: ₱{{ number_format((float) $invoice->amount_received, 2) }}
Change Given: ₱{{ number_format((float) $invoice->change_given, 2) }}
@endif

Warranty Terms:
Serviced components carry a {{ $warrantyDays }}-day limited warranty from the date of device release against workmanship and manufacturer defects. Please retain this receipt for warranty verification.
@if($trackUrl)

View Repair Record:
{{ $trackUrl }}
@endif

Thank you,
{{ $shopName }}
@if(!empty($contactNumber))Contact: {{ $contactNumber }}
@endif
