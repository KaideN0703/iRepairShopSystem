@extends('emails.layouts.plain')

@section('title', $heading)

@section('content')
<p style="margin: 0 0 14px; font-size: 15px; color: #111827;">
    Repair order <strong>{{ $order->reference_number }}</strong>
</p>

<p style="margin: 0 0 18px; font-size: 15px; color: #374151;">
    {{ $bodyText }}
</p>

@if($devices !== [])
    <ul style="margin: 0 0 22px; padding-left: 20px; color: #111827; font-size: 14px; line-height: 1.7;">
        @foreach($devices as $device)
            <li>{{ $device }}</li>
        @endforeach
    </ul>
@endif

@if($details !== [])
    <p style="margin: 0 0 22px; font-size: 14px; color: #111827; line-height: 1.7;">
        @foreach($details as $label => $value)
            <span style="color: #6B7280;">{{ $label }}:</span> {{ $value }}<br>
        @endforeach
    </p>
@endif

<p style="margin: 0;">
    <a href="{{ route('portal.track', ['ref' => $order->reference_number]) }}" style="display: inline-block; background-color: #111827; color: #FFFFFF; text-decoration: none; font-size: 14px; font-weight: 500; padding: 9px 18px; border-radius: 4px;">
        Track your devices
    </a>
</p>
@endsection
