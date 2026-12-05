@php
    $trackUrl = route('portal.track', [
        'ref' => $ticket->trackingReference(),
        'device' => $ticket->repair_order_id ? $ticket->id : null,
    ]);
@endphp
{{ $shopName }}
@if(!empty($branchName)){{ $branchName }}
@endif
------------------------------------------------------------

Dear {{ $inquiry->customer_name }},

Your device ({{ $inquiry->deviceFullName() }}) has been checked in at our shop, and your inquiry {{ $inquiry->reference_number }} has been converted into an official repair transaction.

Official Repair Ticket: {{ $ticket->trackingReference() }}
Status: {{ $ticket->portalStatusLabel() }}

Track Repair Progress:
{{ $trackUrl }}

Original Inquiry Conversation:
{{ $conversationUrl }}

Regards,
{{ $shopName }}
@if(!empty($contactNumber))Contact: {{ $contactNumber }}
@endif
