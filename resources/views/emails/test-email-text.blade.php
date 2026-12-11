Email settings verified

{!! !empty($firstName) ? "Hello {$firstName}," : 'Hello,' !!}

Outgoing email is working. Inquiry replies and repair status updates will be sent to customers from this address.

Sent via: {!! $sentVia !!}
Sent by: {!! $actorName !!}
Date & time: {!! $sentAtPht !!}

This is a test message from Settings › Email & Notifications. No action is needed.

@include('emails.partials.text-footer')
