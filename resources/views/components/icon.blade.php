@props(['name'])
<svg {{ $attributes->merge(['class' => 'lucide', 'viewBox' => '0 0 24 24', 'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => '2', 'stroke-linecap' => 'round', 'stroke-linejoin' => 'round', 'aria-hidden' => 'true', 'focusable' => 'false']) }}>{!! \App\Support\LucideIcons::paths($name) !!}</svg>
