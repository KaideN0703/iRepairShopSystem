@php
    $customerName = $ticket->customer?->name ?? 'Customer';
    $deviceInfo = $ticket->device?->brand_model ?? 'Device';
    $messagesUrl = route('portal.track', [
        'ref' => $ticket->ticket_number,
        'tab' => 'messages',
    ]);
@endphp
{{ $shopName }}
@if(!empty($branchName)){{ $branchName }}
@endif
------------------------------------------------------------

Dear {{ $customerName }},

Our service team has sent a message regarding your {{ $deviceInfo }} (Ticket {{ $ticket->ticket_number }}):

From: {{ $replyMessage->sender_name }} ({{ $replyMessage->created_at?->format('j M Y, g:i A') ?? 'Just now' }})

"{{ $replyMessage->body }}"

Reply in Customer Portal:
{{ $messagesUrl }}

Regards,
{{ $shopName }}
@if(!empty($contactNumber))Contact: {{ $contactNumber }}
@endif
