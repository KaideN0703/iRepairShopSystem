@php
    $sentAt = $replyMessage->created_at
        ? $replyMessage->created_at->timezone('Asia/Manila')->format('M j, Y · g:i A').' (PHT)'
        : 'Just now';
@endphp
New Reply on Inquiry {!! $inquiry->reference_number !!}

Dear {!! $inquiry->customer_name !!},

Our service team has replied to your inquiry {!! $inquiry->reference_number !!} regarding your {!! $inquiry->deviceFullName() !!}:

From: {!! $replyMessage->sender_name !!} ({!! $sentAt !!})

"{!! $replyMessage->message !!}"

View and reply in your private conversation:
{!! $conversationUrl !!}

@include('emails.partials.text-footer')
