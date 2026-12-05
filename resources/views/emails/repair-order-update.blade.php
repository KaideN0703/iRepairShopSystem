@extends('emails.layouts.plain')

@section('title', $heading)

@section('content')
    <h1>{{ $heading }}</h1>
    <p>Repair order <strong>{{ $order->reference_number }}</strong></p>
    <p>{{ $bodyText }}</p>
    <ul>
        @foreach($devices as $device)
            <li>{{ $device }}</li>
        @endforeach
    </ul>
    <p><a href="{{ route('portal.track', ['ref' => $order->reference_number]) }}">Track your devices</a></p>
@endsection
