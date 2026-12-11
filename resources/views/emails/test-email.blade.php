@extends('emails.layouts.plain')

@section('title', 'Email settings verified')

@section('content')
<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    {{ !empty($firstName) ? "Hello {$firstName}," : 'Hello,' }}
</p>

<p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
    Outgoing email is working. Inquiry replies and repair status updates will be sent to customers from this address.
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; border-top: 1px solid #E5E7EB; margin: 0 0 20px;">
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB; width: 38%;">Sent via</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $sentVia }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Sent by</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $actorName }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Date &amp; time</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $sentAtPht }}</td>
    </tr>
</table>

<p style="margin: 0; font-size: 13px; color: #6B7280;">
    This is a test message from Settings &rsaquo; Email &amp; Notifications. No action is needed.
</p>
@endsection
