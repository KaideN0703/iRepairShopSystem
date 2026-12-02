{{ $shopName }}
@if(!empty($branchName)){{ $branchName }}
@endif
------------------------------------------------------------

Dear {{ $inquiry->customer_name }},

Our service team has replied to your inquiry {{ $inquiry->reference_number }} regarding your {{ $inquiry->deviceFullName() }}:

From: {{ $replyMessage->sender_name }} ({{ $replyMessage->created_at?->format('j M Y, g:i A') ?? 'Just now' }})

"{{ $replyMessage->message }}"

View and reply in your private conversation:
{{ $conversationUrl }}

Regards,
{{ $shopName }}
@if(!empty($contactNumber))Contact: {{ $contactNumber }}
@endif
