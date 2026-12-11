{{--
    Modal dialog (shadcn Dialog) on the native <dialog> element and the x-modal directive.
    model: the Alpine boolean that opens it. Put a form's actions in a .dialog-footer inside the slot.
    size: default | wide | narrow.
--}}
@props([
    'model',
    'title',
    'description' => null,
    'size' => 'default',
])

@php
    $titleId = $model.'-title';
    $descriptionId = $description ? $model.'-description' : null;
@endphp

<dialog x-modal="{{ $model }}"
        x-on:close="{{ $model }} = false"
        closedby="any"
        aria-labelledby="{{ $titleId }}"
        @if($descriptionId) aria-describedby="{{ $descriptionId }}" @endif
        {{ $attributes->class([
            'shop-dialog',
            'shop-dialog--wide' => $size === 'wide',
            'shop-dialog--narrow' => $size === 'narrow',
        ]) }}>
    <div class="dialog-header">
        <h2 id="{{ $titleId }}" class="hd dialog-title">{{ $title }}</h2>
        @if($description)
            <p id="{{ $descriptionId }}" class="dialog-description">{{ $description }}</p>
        @endif
    </div>
    <div class="dialog-body">
        {{ $slot }}
    </div>
    {{-- Last in DOM order so opening the dialog focuses the first field, as in shadcn. --}}
    <x-icon-button icon="x" label="Close" class="dialog-close" x-on:click="{{ $model }} = false" />
</dialog>
