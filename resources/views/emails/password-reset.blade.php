@extends('emails.layouts.plain')

@section('title', 'Reset your password')

@section('content')
<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    {{ !empty($firstName) ? "Hello {$firstName}," : 'Hello,' }}
</p>

<p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
    We received a request to reset the password for your RepairLink staff account. Use the button below to choose a new password.
</p>

<p style="margin: 0 0 22px;">
    <a href="{{ $resetUrl }}" style="display: inline-block; background-color: #F5A623; color: #111111; text-decoration: none; font-size: 14px; font-weight: 600; padding: 11px 22px; border-radius: 6px;">
        Reset Password
    </a>
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; border-top: 1px solid #E5E7EB; margin: 0 0 20px;">
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB; width: 40%;">Account</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $user->name }} ({{ $user->role }})</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Requested</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $requestedAtPht }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Link expires in</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $expireMinutes }} minutes (single use)</td>
    </tr>
</table>

<p style="margin: 0; font-size: 13px; color: #6B7280; line-height: 1.6;">
    If you did not request a password reset, you can safely ignore this email. Your password will remain unchanged.
</p>
@endsection
