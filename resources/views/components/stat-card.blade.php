{{--
    Dashboard summary card (shadcn "SectionCards"): label, figure and one line of context.
    With an href the whole card opens the matching filtered list.
--}}
@props([
    'label',
    'value',
    'description' => null,
    'href' => null,
    'tone' => null,
])

@php
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->class(['stat-card', 'is-link' => $href]) }}>
    <span class="stat-card-label">{{ $label }}</span>
    <span class="stat-card-value">{{ $value }}</span>
    @if($description)
        <span @class(['stat-card-text', 'is-danger' => $tone === 'danger', 'is-warn' => $tone === 'warn'])>{{ $description }}</span>
    @endif
</{{ $tag }}>
