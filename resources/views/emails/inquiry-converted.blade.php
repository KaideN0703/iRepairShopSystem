@extends('emails.layouts.plain')

@section('title', 'Inquiry Converted to Repair ' . $ticket->trackingReference())

@section('content')
@php
    $trackUrl = route('portal.track', [
        'ref' => $ticket->trackingReference(),
        'device' => $ticket->repair_order_id ? $ticket->id : null,
    ]);
@endphp
<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Dear {{ $inquiry->customer_name }},
</p>

<p style="margin: 0 0 16px; font-size: 15px; color: #374151;">
    Your device <strong>{{ $inquiry->deviceFullName() }}</strong> has been checked in at our shop, and your inquiry <strong>{{ $inquiry->reference_number }}</strong> has been converted into an official repair transaction.
</p>

<div style="background-color: #F9FAFB; border: 1px solid #E5E7EB; border-radius: 6px; padding: 14px 16px; margin: 0 0 20px;">
    <div style="font-size: 12px; color: #6B7280; text-transform: uppercase; letter-spacing: 0.04em;">Official Repair Ticket</div>
    <div style="font-size: 20px; font-weight: 700; color: #111827; margin-top: 2px;">{{ $ticket->trackingReference() }}</div>
    <div style="font-size: 13px; color: #4B5563; margin-top: 6px;">Status: <strong>{{ $ticket->portalStatusLabel() }}</strong></div>
</div>

<p style="margin: 0 0 22px;">
    <a href="{{ $trackUrl }}" style="display: inline-block; background-color: #111827; color: #FFFFFF; text-decoration: none; font-size: 14px; font-weight: 500; padding: 10px 18px; border-radius: 4px;">
        Track Repair Progress
    </a>
</p>

<p style="margin: 0 0 16px; font-size: 13px; color: #6B7280;">
    You can still view your original inquiry conversation here: <a href="{{ $conversationUrl }}" style="color: #111827;">{{ $inquiry->reference_number }}</a>.
</p>

<p style="margin: 0; font-size: 14px; color: #374151;">
    Regards,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }}</span>
</p>
@endsection
