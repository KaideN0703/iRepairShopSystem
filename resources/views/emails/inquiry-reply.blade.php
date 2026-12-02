@extends('emails.layouts.plain')

@section('title', 'New Reply on Inquiry ' . $inquiry->reference_number)

@section('content')
<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Dear {{ $inquiry->customer_name }},
</p>

<p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
    Our service team has replied to your inquiry <strong>{{ $inquiry->reference_number }}</strong> regarding your <strong>{{ $inquiry->deviceFullName() }}</strong>:
</p>

<div style="border-left: 3px solid #F5A623; padding: 6px 0 6px 14px; margin: 0 0 22px;">
    <div style="font-size: 12px; color: #6B7280; margin-bottom: 6px;">
        {{ $replyMessage->sender_name }} &middot; {{ $replyMessage->created_at?->format('j M Y, g:i A') ?? 'Just now' }}
    </div>
    <div style="font-size: 15px; line-height: 1.6; color: #111827; white-space: pre-wrap;">{{ $replyMessage->message }}</div>
</div>

<p style="margin: 0 0 22px;">
    <a href="{{ $conversationUrl }}" style="display: inline-block; background-color: #111827; color: #FFFFFF; text-decoration: none; font-size: 14px; font-weight: 500; padding: 10px 18px; border-radius: 4px;">
        View &amp; Reply to Inquiry
    </a>
</p>

<p style="margin: 0; font-size: 14px; color: #374151;">
    Regards,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }}</span>
</p>
@endsection
