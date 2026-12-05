@props(['counts'])
@foreach($counts as $stage => $count)
    {{ $count }} {{ strtolower($stage) }}@unless($loop->last) · @endunless
@endforeach
