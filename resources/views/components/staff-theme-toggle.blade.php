@props(['label' => null])

{{-- Icon button by default; with a label it renders as a menu row whose text names the theme it switches to. --}}
<button type="button" id="theme-toggle" {{ $attributes->class(['ib' => ! $label]) }} title="Toggle color theme" @unless($label) aria-label="Toggle color theme" @endunless>
    <span class="theme-opt theme-opt--to-light">
        <x-icon name="sun" />
        @if($label)<span>Light theme</span>@endif
    </span>
    <span class="theme-opt theme-opt--to-dark">
        <x-icon name="moon" />
        @if($label)<span>Dark theme</span>@endif
    </span>
</button>
