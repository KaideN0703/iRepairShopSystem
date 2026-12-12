@php
    $ticket = $invoice->repairTicket;
    $customer = $invoice->customer;
    $items = $invoice->items;
    $issuedDate = ($invoice->paid_at ?? $invoice->updated_at ?? now())
        ->timezone('Asia/Manila')
        ->format('M j, Y · g:i A').' (PHT)';
    $paymentStatusLabel = $invoice->isPaid() ? 'Paid in full' : ($invoice->payment_status ?: 'Recorded');
    $trackUrl = $ticket ? route('portal.track', [
        'ref' => $ticket->trackingReference(),
        'device' => $ticket->repair_order_id ? $ticket->id : null,
    ]) : null;
@endphp
Payment Receipt — {!! $invoice->invoice_number !!}

Dear {!! $customer?->name ?? 'Customer' !!},

Thank you for your payment. Please find your official service receipt summary below for your records.

Receipt Number: {!! $invoice->invoice_number !!}
@if($ticket)
Repair Ticket: {!! $ticket->trackingReference() !!} ({!! $ticket->device?->brand_model ?? 'Device' !!})
@endif
Date: {!! $issuedDate !!}
Payment Method: {!! $invoice->payment_method ?: 'Cash' !!}
@if($invoice->payment_reference)
Reference Code: {!! $invoice->payment_reference !!}
@endif
Payment Status: {!! $paymentStatusLabel !!}
@if($items && $items->count() > 0)

Itemized Charges:
@foreach($items as $item)
- {!! $item->description !!} (x{!! $item->quantity !!}): ₱{!! number_format((float) $item->amount, 2) !!}
@endforeach
@endif

Subtotal: ₱{!! number_format((float) $invoice->subtotal, 2) !!}
@if((float) $invoice->discount > 0)
Discount: -₱{!! number_format((float) $invoice->discount, 2) !!}
@endif
Total Amount: ₱{!! number_format((float) $invoice->total_due, 2) !!}
@if($tender['received'] > 0)
Amount Tendered{!! $tender['shared_receipt'] ? ' (all devices on '.$tender['shared_receipt'].')' : '' !!}: ₱{!! number_format($tender['received'], 2) !!}
Change Given: ₱{!! number_format($tender['change'], 2) !!}
@endif

Warranty Terms:
Serviced components carry a {!! $warrantyDays !!}-day limited warranty from the date of device release against workmanship and manufacturer defects. Please retain this receipt for warranty verification.
@if($trackUrl)

View Repair Record:
{!! $trackUrl !!}
@endif

@include('emails.partials.text-footer')
