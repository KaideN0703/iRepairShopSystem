{{--
    Compact icon-only row action (shadcn "icon" button size) with a tooltip.
    The label becomes the accessible name and the tooltip text.
--}}
@props(['icon', 'label', 'tip' => null, 'danger' => false, 'type' => 'button'])

<button type="{{ $type }}"
        {{ $attributes->class(['sb icon-btn', 'is-danger' => $danger]) }}
        aria-label="{{ $label }}"
        data-tip="{{ $tip ?? $label }}">
    <x-icon :name="$icon" />
</button>
