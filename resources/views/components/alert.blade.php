{{--
    Inline message (shadcn Alert): an icon, an optional title and the message.
    variant: info | success | warn | danger. Success and danger are announced (role status/alert);
    info and warn are static notes.
--}}
@props([
    'variant' => 'info',
    'title' => null,
])

@php
    $icon = match ($variant) {
        'success' => 'circle-check',
        'warn' => 'triangle-alert',
        'danger' => 'circle-alert',
        default => 'info',
    };
    $role = match ($variant) {
        'danger' => 'alert',
        'success' => 'status',
        default => null,
    };
@endphp

<div @if($role) role="{{ $role }}" @endif {{ $attributes->class(['alert', 'alert--'.$variant]) }}>
    <x-icon :name="$icon" class="alert-icon" />
    <div class="min-w-0">
        @if($title)
            <p class="alert-title">{{ $title }}</p>
        @endif
        <div class="alert-text">{{ $slot }}</div>
    </div>
</div>
