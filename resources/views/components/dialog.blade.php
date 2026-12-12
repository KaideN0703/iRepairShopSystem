{{--
    Modal dialog (shadcn Dialog) on the native <dialog> element and the x-modal directive.
    model: the Alpine boolean that opens it. When the dialog opens on another expression, pass open
    (e.g. "photo !== null") and close (e.g. "photo = null"); model then only names the ids. Put a form's actions in a .dialog-footer inside the slot.
    size: default | wide | narrow.
    title and description accept a string, or a named slot whose attributes go on the element,
    e.g. <x-slot:title x-text="part.name"></x-slot:title> for a title set by Alpine.
--}}
@props([
    'model',
    'open' => null,
    'close' => null,
    'title',
    'description' => null,
    'size' => 'default',
])

@php
    $open ??= $model;
    $close ??= $model.' = false';
    $titleId = $model.'-title';
    $descriptionId = $description !== null ? $model.'-description' : null;
    $titleAttributes = $title instanceof \Illuminate\View\ComponentSlot ? $title->attributes : new \Illuminate\View\ComponentAttributeBag;
    $descriptionAttributes = $description instanceof \Illuminate\View\ComponentSlot ? $description->attributes : new \Illuminate\View\ComponentAttributeBag;
@endphp

<dialog x-modal="{{ $open }}"
        x-on:close="{{ $close }}"
        closedby="any"
        aria-labelledby="{{ $titleId }}"
        @if($descriptionId) aria-describedby="{{ $descriptionId }}" @endif
        {{ $attributes->class([
            'shop-dialog',
            'shop-dialog--wide' => $size === 'wide',
            'shop-dialog--narrow' => $size === 'narrow',
        ]) }}>
    <div class="dialog-header">
        <h2 {{ $titleAttributes->merge(['id' => $titleId])->class('hd dialog-title') }}>{{ $title }}</h2>
        @if($descriptionId)
            <p {{ $descriptionAttributes->merge(['id' => $descriptionId])->class('dialog-description') }}>{{ $description }}</p>
        @endif
    </div>
    <div class="dialog-body">
        {{ $slot }}
    </div>
    {{-- Last in DOM order so opening the dialog focuses the first field, as in shadcn. --}}
    <x-icon-button icon="x" label="Close" class="dialog-close" data-dialog-close x-on:click="{{ $close }}" />
</dialog>
