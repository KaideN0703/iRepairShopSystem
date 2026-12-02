@extends('emails.layouts.plain')

@section('title', 'Inquiry Received — ' . $inquiry->reference_number)

@section('content')
<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Dear {{ $inquiry->customer_name }},
</p>

<p style="margin: 0 0 16px; font-size: 15px; color: #374151;">
    Thank you for contacting <strong>{{ $shopName }}</strong>. We have received your repair inquiry for your <strong>{{ $inquiry->deviceFullName() }}</strong> ({{ $inquiry->issue_category }}).
</p>

<div style="background-color: #F9FAFB; border: 1px solid #E5E7EB; border-radius: 6px; padding: 14px 16px; margin: 0 0 20px;">
    <div style="font-size: 12px; color: #6B7280; text-transform: uppercase; letter-spacing: 0.04em;">Inquiry Reference Number</div>
    <div style="font-size: 20px; font-weight: 700; color: #111827; margin-top: 2px;">{{ $inquiry->reference_number }}</div>
    <div style="font-size: 13px; color: #4B5563; margin-top: 6px;">Status: <strong>{{ $inquiry->status }}</strong></div>
</div>

<p style="margin: 0 0 20px; font-size: 14px; color: #374151; line-height: 1.6;">
    Our staff will review your inquiry and respond as soon as possible. You can open your private conversation anytime using the secure link below:
</p>

<p style="margin: 0 0 22px;">
    <a href="{{ $conversationUrl }}" style="display: inline-block; background-color: #111827; color: #FFFFFF; text-decoration: none; font-size: 14px; font-weight: 500; padding: 10px 18px; border-radius: 4px;">
        Open Inquiry Conversation
    </a>
</p>

<p style="margin: 0; font-size: 14px; color: #374151;">
    Regards,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }}</span>
</p>
@endsection
