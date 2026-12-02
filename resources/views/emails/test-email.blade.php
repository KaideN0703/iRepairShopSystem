@extends('emails.layouts.plain')

@section('title', $shopName . ' — Email Configuration Verification')

@section('content')
<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Hello,
</p>

<p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
    This message confirms that outgoing email delivery for <strong>{{ $shopName }}</strong> is properly configured and operational. Customer notifications, repair status updates, and payment receipts will be dispatched through this mail connection.
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; border-top: 1px solid #E5E7EB; margin: 0 0 20px;">
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB; width: 42%;">Transport</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 500; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ strtoupper($mailDriver) }}</td>
    </tr>
    @if($host)
        <tr>
            <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Mail Server</td>
            <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $host }}</td>
        </tr>
    @endif
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Initiated By</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $actorName }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Date &amp; Time</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ now()->format('j M Y, g:i A T') }}</td>
    </tr>
</table>

<p style="margin: 0 0 20px; font-size: 13px; color: #6B7280;">
    Store profile and mail transport settings can be managed at any time under Settings &rsaquo; Email &amp; Notifications.
</p>

<p style="margin: 0; font-size: 14px; color: #374151;">
    Regards,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }}</span>
</p>
@endsection
