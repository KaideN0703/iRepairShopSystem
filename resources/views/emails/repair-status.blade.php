@extends('emails.layouts.plain')

@section('title', 'Repair Status Update — ' . $ticket->trackingReference())

@section('content')
@php
    $customerName = $ticket->customer?->name ?? 'Customer';
    $deviceInfo = $ticket->device?->brand_model ?? 'Device';
    $trackUrl = route('portal.track', [
        'ref' => $ticket->trackingReference(),
        'device' => $ticket->repair_order_id ? $ticket->id : null,
    ]);
    $isReady = $ticket->isReadyForPickup();
    $isReleased = $ticket->status === \App\Models\RepairTicket::STATUS_RELEASED;
@endphp

<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Dear {{ $customerName }},
</p>

@if($isReady)
    <p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
        Your <strong>{{ $deviceInfo }}</strong> has completed quality inspection and is now ready for pickup at our{{ !empty($branchName) ? ' ' . $branchName : '' }} service counter. Please have your ticket reference available when claiming your device.
    </p>
@elseif($isReleased)
    <p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
        This message confirms that your <strong>{{ $deviceInfo }}</strong> has been released from our service center. Your repair warranty is now active.
    </p>
@else
    <p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
        We are writing to inform you that the repair status for your <strong>{{ $deviceInfo }}</strong> has been updated to <strong>{{ $ticket->portalStatusLabel() }}</strong>.
    </p>
@endif

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; border-top: 1px solid #E5E7EB; margin: 0 0 20px;">
    <tr>
        <td style="padding: 9px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB; width: 42%;">Ticket Reference</td>
        <td style="padding: 9px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $ticket->trackingReference() }}</td>
    </tr>
    <tr>
        <td style="padding: 9px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Device</td>
        <td style="padding: 9px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $deviceInfo }}</td>
    </tr>
    <tr>
        <td style="padding: 9px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Current Status</td>
        <td style="padding: 9px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $ticket->portalStatusLabel() }}</td>
    </tr>
</table>

@if($ticket->customer_explanation)
    <div style="margin: 0 0 22px;">
        <div style="font-size: 12px; font-weight: 600; color: #6B7280; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 6px;">
            Technician Note
        </div>
        <div style="border-left: 2px solid #D1D5DB; padding: 2px 0 2px 14px; font-size: 14px; color: #374151; line-height: 1.6;">
            {{ $ticket->customer_explanation }}
        </div>
    </div>
@endif

<p style="margin: 0 0 22px;">
    <a href="{{ $trackUrl }}" style="display: inline-block; background-color: #111827; color: #FFFFFF; text-decoration: none; font-size: 14px; font-weight: 500; padding: 9px 18px; border-radius: 4px;">
        View Repair Status
    </a>
</p>

<p style="margin: 0; font-size: 14px; color: #374151;">
    Thank you,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }}</span>
</p>
@endsection
