{!! $heading !!}
Repair order {!! $order->reference_number !!}

{!! $bodyText !!}
@foreach($devices as $device)
- {!! $device !!}
@endforeach

Track your devices:
{!! route('portal.track', ['ref' => $order->reference_number]) !!}

@include('emails.partials.text-footer')
