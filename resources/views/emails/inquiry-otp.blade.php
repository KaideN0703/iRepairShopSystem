@extends('emails.layouts.plain')

@section('title', 'Verification Code — ' . $inquiry->reference_number)

@section('content')
<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Dear {{ $inquiry->customer_name }},
</p>

<p style="margin: 0 0 18px; font-size: 15px; color: #374151;">
    Use the verification code below to access your inquiry conversation <strong>{{ $inquiry->reference_number }}</strong>:
</p>

<div style="background-color: #F9FAFB; border: 1px solid #E5E7EB; border-radius: 6px; padding: 16px; text-align: center; margin: 0 0 20px;">
    <div style="font-size: 28px; font-weight: 700; letter-spacing: 0.25em; color: #111827;">{{ $otpCode }}</div>
    <div style="font-size: 12px; color: #6B7280; margin-top: 6px;">This code expires in 15 minutes.</div>
</div>

<p style="margin: 0 0 18px; font-size: 13px; color: #6B7280;">
    If you did not request access to this inquiry, you can safely ignore this email.
</p>

<p style="margin: 0; font-size: 14px; color: #374151;">
    Regards,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }}</span>
</p>
@endsection
