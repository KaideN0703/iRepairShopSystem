@extends('emails.layouts.plain')

@section('title', 'Message Regarding Repair ' . $ticket->trackingReference())

@section('content')
@php
    $customerName = $ticket->customer?->name ?? 'Customer';
    $deviceInfo = $ticket->device?->brand_model ?? 'Device';
    $reference = $ticket->trackingReference();
    $messagesUrl = route('portal.track', [
        'ref' => $reference,
        'device' => $ticket->repair_order_id ? $ticket->id : null,
        'tab' => 'messages',
    ]);
@endphp

<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Dear {{ $customerName }},
</p>

<p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
    Our service team has sent a message regarding your <strong>{{ $deviceInfo }}</strong> under repair reference <strong>{{ $reference }}</strong>:
</p>

<div style="border-left: 2px solid #D1D5DB; padding: 4px 0 4px 14px; margin: 0 0 22px;">
    <div style="font-size: 12px; color: #6B7280; margin-bottom: 6px;">
        {{ $replyMessage->sender_name }} &middot; {{ $replyMessage->created_at?->format('j M Y, g:i A') ?? 'Just now' }}
    </div>
    <div style="font-size: 15px; line-height: 1.6; color: #111827; white-space: pre-wrap;">{{ $replyMessage->body }}</div>
</div>

<p style="margin: 0 0 22px;">
    <a href="{{ $messagesUrl }}" style="display: inline-block; background-color: #111827; color: #FFFFFF; text-decoration: none; font-size: 14px; font-weight: 500; padding: 9px 18px; border-radius: 4px;">
        Reply in Customer Portal
    </a>
</p>

<p style="margin: 0; font-size: 14px; color: #374151;">
    Regards,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }}</span>
</p>
@endsection
