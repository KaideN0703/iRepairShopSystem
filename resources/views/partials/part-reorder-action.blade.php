@if($part->reorder_requested)
    <span class="hint text-xs">Requested</span>
@else
    <form action="{{ route('parts.reorder', $part) }}" method="POST" class="m-0">
        @csrf
        <button type="submit" class="sb min-h-9 px-3 text-xs" aria-label="Request reorder for {{ $part->name }}">Reorder</button>
    </form>
@endif
