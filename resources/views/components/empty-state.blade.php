@props(['icon' => 'inbox', 'title', 'description' => null])

{{-- Centered empty state: icon, short title, one helpful sentence and an optional action slot. --}}
<div {{ $attributes->class('empty-state') }}>
    <span class="empty-state-icon" aria-hidden="true"><x-icon :name="$icon" /></span>
    <p class="empty-state-title">{{ $title }}</p>
    @if($description)
        <p class="empty-state-text">{{ $description }}</p>
    @endif
    @if(! $slot->isEmpty())
        <div class="mt-2 flex flex-wrap gap-2 justify-center">{{ $slot }}</div>
    @endif
</div>
