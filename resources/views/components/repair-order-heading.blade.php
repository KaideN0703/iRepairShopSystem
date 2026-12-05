@props(['reference', 'status', 'chipClass', 'label' => 'Repair order'])

<div class="flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2.5">
            <h1 class="hd text-[26px] sm:text-[30px] leading-[1.12] tracking-tight m-0 break-words">{{ $label }} {{ $reference }}</h1>
            <span class="{{ $chipClass }} shrink-0">{{ $status }}</span>
            {{ $badges ?? '' }}
        </div>
        <p class="hint text-sm mt-1 mb-0">{{ $slot }}</p>
    </div>
    {{ $actions ?? '' }}
</div>
