@php
    $customerName = $ticket->customer?->name ?? 'Customer';
    $deviceInfo = $ticket->device?->brand_model ?? 'Device';
    $reference = $ticket->trackingReference();
    $messagesUrl = route('portal.track', [
        'ref' => $reference,
        'device' => $ticket->repair_order_id ? $ticket->id : null,
        'tab' => 'messages',
    ]);
    $sentAt = $replyMessage->created_at
        ? $replyMessage->created_at->timezone('Asia/Manila')->format('M j, Y · g:i A').' (PHT)'
        : 'Just now';
@endphp
Message Regarding Repair {!! $reference !!}

Dear {!! $customerName !!},

Our service team has sent a message regarding your {!! $deviceInfo !!} (Reference {!! $reference !!}):

From: {!! $replyMessage->sender_name !!} ({!! $sentAt !!})

"{!! $replyMessage->body !!}"

Reply in Customer Portal:
{!! $messagesUrl !!}

@include('emails.partials.text-footer')
