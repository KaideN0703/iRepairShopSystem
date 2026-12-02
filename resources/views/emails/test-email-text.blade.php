{{ $shopName }}
@if(!empty($branchName)){{ $branchName }}
@endif
------------------------------------------------------------

Hello,

This message confirms that outgoing email delivery for {{ $shopName }} is properly configured and operational. Customer notifications, repair status updates, and payment receipts will be dispatched through this mail connection.

Transport: {{ strtoupper($mailDriver) }}
@if($host)
Mail Server: {{ $host }}
@endif
Initiated By: {{ $actorName }}
Date & Time: {{ now()->format('j M Y, g:i A T') }}

Store profile and mail transport settings can be managed at any time under Settings > Email & Notifications.

Regards,
{{ $shopName }}
@if(!empty($contactNumber))Contact: {{ $contactNumber }}
@endif
