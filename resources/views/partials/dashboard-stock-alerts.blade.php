{{-- LOW STOCK --}}
<section class="panel" aria-labelledby="lowstock-heading">
    <div class="ph">
        <h2 id="lowstock-heading" class="hd h2">Low &amp; out-of-stock alerts</h2>
        <a class="lk" href="{{ route('parts.index', ['status' => 'reorder']) }}">Low stock list</a>
    </div>
    @unless($canRepairs)
        <div class="flex flex-wrap gap-x-4 gap-y-2 px-5 py-3 text-sm">
            <a class="lk" href="{{ route('parts.index', ['category' => \App\Models\Part::CATEGORY_BATTERY]) }}">Batteries on hand ({{ $batteryUnits }})</a>
            <a class="lk" href="{{ route('parts.index', ['category' => \App\Models\Part::CATEGORY_LCD]) }}">LCDs on hand ({{ $lcdUnits }})</a>
        </div>
    @endunless
    @forelse($lowStockParts as $part)
        <div class="flex flex-wrap gap-3.5 items-center px-5 py-3 border-t border-[var(--border-row)]">
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="{{ $part->categoryChipClass() }}">{{ $part->category }}</span>
                    <span class="font-semibold">{{ $part->name }}</span>
                </div>
                <p class="hint mb-0 mt-1">{{ $part->stock_quantity }} left, reorder at {{ $part->reorder_level }}</p>
            </div>
            @if($canManageParts)
                <div class="flex items-center gap-1.5 shrink-0">
                    <a href="{{ route('parts.index', ['q' => $part->code]) }}" class="sb" aria-label="View {{ $part->name }}">View part</a>
                    @include('partials.part-reorder-action')
                </div>
            @else
                <span class="{{ $part->chipClass() }} shrink-0">{{ $part->statusLabel() }}</span>
            @endif
        </div>
    @empty
        <div class="p-5 hint">No parts are currently low in stock.</div>
    @endforelse
</section>
