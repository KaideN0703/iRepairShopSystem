@extends('emails.layouts.plain')

@section('title', 'Payment Receipt — ' . $invoice->invoice_number)

@section('content')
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

<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Dear {{ $customer?->name ?? 'Customer' }},
</p>

<p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
    Thank you for your payment. Please find your official service receipt summary below for your records.
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; border-top: 1px solid #E5E7EB; margin: 0 0 22px;">
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB; width: 42%;">Receipt Number</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $invoice->invoice_number }}</td>
    </tr>
    @if($ticket)
        <tr>
            <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Repair Ticket</td>
            <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $ticket->trackingReference() }} ({{ $ticket->device?->brand_model ?? 'Device' }})</td>
        </tr>
    @endif
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Date</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $issuedDate }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Payment Method</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $invoice->payment_method ?: 'Cash' }}</td>
    </tr>
    @if($invoice->payment_reference)
        <tr>
            <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Reference Code</td>
            <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $invoice->payment_reference }}</td>
        </tr>
    @endif
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Payment Status</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $paymentStatusLabel }}</td>
    </tr>
</table>

@if($items && $items->count() > 0)
    <div style="font-size: 12px; font-weight: 600; color: #6B7280; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 8px;">
        Itemized Charges
    </div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; margin: 0 0 16px;">
        <thead>
            <tr style="border-top: 1px solid #E5E7EB; border-bottom: 1px solid #E5E7EB;">
                <th align="left" style="padding: 8px 0; font-size: 12px; font-weight: 600; color: #6B7280;">Description</th>
                <th align="center" style="padding: 8px 8px; font-size: 12px; font-weight: 600; color: #6B7280; width: 48px;">Qty</th>
                <th align="right" style="padding: 8px 0; font-size: 12px; font-weight: 600; color: #6B7280; width: 110px;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                <tr style="border-bottom: 1px solid #F3F4F6;">
                    <td style="padding: 9px 0; font-size: 14px; color: #111827;">
                        {{ $item->description }}
                        @if($item->subtitle)
                            <div style="font-size: 12px; color: #6B7280;">{{ $item->subtitle }}</div>
                        @endif
                    </td>
                    <td align="center" style="padding: 9px 8px; font-size: 14px; color: #4B5563;">{{ $item->quantity }}</td>
                    <td align="right" style="padding: 9px 0; font-size: 14px; color: #111827;">₱{{ number_format((float) $item->amount, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; margin: 0 0 22px;">
    <tr>
        <td align="right" style="padding: 4px 0; font-size: 14px; color: #6B7280;">Subtotal</td>
        <td align="right" style="padding: 4px 0 4px 16px; font-size: 14px; color: #111827; width: 120px;">₱{{ number_format((float) $invoice->subtotal, 2) }}</td>
    </tr>
    @if((float) $invoice->discount > 0)
        <tr>
            <td align="right" style="padding: 4px 0; font-size: 14px; color: #6B7280;">Discount</td>
            <td align="right" style="padding: 4px 0 4px 16px; font-size: 14px; color: #111827; width: 120px;">−₱{{ number_format((float) $invoice->discount, 2) }}</td>
        </tr>
    @endif
    <tr>
        <td align="right" style="padding: 8px 0; font-size: 15px; font-weight: 600; color: #111827; border-top: 1px solid #E5E7EB;">Total Amount</td>
        <td align="right" style="padding: 8px 0 8px 16px; font-size: 15px; font-weight: 600; color: #111827; border-top: 1px solid #E5E7EB; width: 120px;">₱{{ number_format((float) $invoice->total_due, 2) }}</td>
    </tr>
    @if((float) $invoice->amount_received > 0)
        <tr>
            <td align="right" style="padding: 3px 0; font-size: 13px; color: #6B7280;">Amount Tendered</td>
            <td align="right" style="padding: 3px 0 3px 16px; font-size: 13px; color: #4B5563; width: 120px;">₱{{ number_format((float) $invoice->amount_received, 2) }}</td>
        </tr>
        <tr>
            <td align="right" style="padding: 3px 0; font-size: 13px; color: #6B7280;">Change Given</td>
            <td align="right" style="padding: 3px 0 3px 16px; font-size: 13px; color: #4B5563; width: 120px;">₱{{ number_format((float) $invoice->change_given, 2) }}</td>
        </tr>
    @endif
</table>

<p style="margin: 0 0 20px; font-size: 13px; color: #4B5563; line-height: 1.6;">
    <strong>Warranty Terms:</strong> Serviced components carry a {{ $warrantyDays }}-day limited warranty from the date of device release against workmanship and manufacturer defects. Please retain this receipt for warranty verification.
</p>

@if($trackUrl)
    <p style="margin: 0 0 22px;">
        <a href="{{ $trackUrl }}" style="display: inline-block; background-color: #111827; color: #FFFFFF; text-decoration: none; font-size: 14px; font-weight: 500; padding: 9px 18px; border-radius: 4px;">
            View Repair Record
        </a>
    </p>
@endif

<p style="margin: 0; font-size: 14px; color: #374151;">
    Thank you,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }}</span>
</p>
@endsection
