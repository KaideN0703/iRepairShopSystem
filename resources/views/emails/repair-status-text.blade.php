@php
    $customerName = $ticket->customer?->name ?? 'Customer';
    $deviceInfo = $ticket->device?->brand_model ?? 'Device';
    $trackUrl = route('portal.track', [
        'ref' => $ticket->ticket_number,
    ]);
    $isReady = $ticket->status === 'Ready for pickup';
    $isReleased = $ticket->status === 'Released';
@endphp
{{ $shopName }}
@if(!empty($branchName)){{ $branchName }}
@endif
------------------------------------------------------------

Dear {{ $customerName }},

@if($isReady)
Your {{ $deviceInfo }} has completed quality inspection and is now ready for pickup at our{{ !empty($branchName) ? ' ' . $branchName : '' }} service counter. Please have your ticket reference available when claiming your device.
@elseif($isReleased)
This message confirms that your {{ $deviceInfo }} has been released from our service center. Your repair warranty is now active.
@else
We are writing to inform you that the repair status for your {{ $deviceInfo }} has been updated to {{ $ticket->status }}.
@endif

Ticket Reference: {{ $ticket->ticket_number }}
Device: {{ $deviceInfo }}
Current Status: {{ $ticket->status }}
@if($ticket->customer_explanation)

Technician Note:
{{ $ticket->customer_explanation }}
@endif

View Repair Status Online:
{{ $trackUrl }}

Thank you,
{{ $shopName }}
@if(!empty($contactNumber))Contact: {{ $contactNumber }}
@endif
