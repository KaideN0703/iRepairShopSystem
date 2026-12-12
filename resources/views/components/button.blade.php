{{--
    Text button (shadcn Button) built on the existing .btn classes.
    variant: primary | secondary | danger | danger-outline (secondary look, red text, for destructive
    actions that still need a confirmation or are minor). size: default | sm. Renders a link when href is given.
--}}
@props([
    'variant' => 'secondary',
    'size' => 'default',
    'href' => null,
    'icon' => null,
    'type' => 'button',
])

@php
    $classes = [
        'btn',
        match ($variant) {
            'primary' => 'btn-p',
            'danger' => 'btn-danger',
            'danger-outline' => 'btn-q btn-q-danger',
            default => 'btn-q',
        },
        'btn-sm' => $size === 'sm',
    ];
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if($icon)<x-icon :name="$icon" class="w-4 h-4 shrink-0" />@endif
        <span>{{ $slot }}</span>
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if($icon)<x-icon :name="$icon" class="w-4 h-4 shrink-0" />@endif
        <span>{{ $slot }}</span>
    </button>
@endif
