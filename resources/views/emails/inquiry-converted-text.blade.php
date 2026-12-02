@php
    $trackUrl = route('portal.track', [
        'ref' => $ticket->ticket_number,
    ]);
@endphp
{{ $shopName }}
@if(!empty($branchName)){{ $branchName }}
@endif
------------------------------------------------------------

Dear {{ $inquiry->customer_name }},

Your device ({{ $inquiry->deviceFullName() }}) has been checked in at our shop, and your inquiry {{ $inquiry->reference_number }} has been converted into an official repair transaction.

Official Repair Ticket: {{ $ticket->ticket_number }}
Status: {{ $ticket->status }}

Track Repair Progress:
{{ $trackUrl }}

Original Inquiry Conversation:
{{ $conversationUrl }}

Regards,
{{ $shopName }}
@if(!empty($contactNumber))Contact: {{ $contactNumber }}
@endif
