Reset your password

{!! !empty($firstName) ? "Hello {$firstName}," : 'Hello,' !!}

We received a request to reset the password for your RepairLink staff account ({!! $user->name !!} — {!! $user->role !!}).

Reset your password using this link:
{!! $resetUrl !!}

Requested: {!! $requestedAtPht !!}
This link expires in {!! $expireMinutes !!} minutes and can only be used once.

If you did not request a password reset, you can safely ignore this email. Your password will remain unchanged.

@include('emails.partials.text-footer')
