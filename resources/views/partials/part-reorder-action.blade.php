@if($part->reorder_requested)
    <span class="hint text-xs">Requested</span>
@else
    <form action="{{ route('parts.reorder', $part) }}" method="POST" class="m-0">
        @csrf
        <button type="submit" class="sb" aria-label="Request reorder for {{ $part->name }}">Reorder</button>
    </form>
@endif
