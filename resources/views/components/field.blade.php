{{--
    Labelled form control (shadcn Field): label, control, optional hint and the field's validation error.
    The control gets its id, aria-describedby and aria-invalid wired automatically.

    as: input | select | textarea. The slot holds <option>s for a select, the value for a textarea,
    or trailing markup (such as a <datalist>) for an input.
    class, x-show and x-cloak go on the wrapper; every other attribute goes on the control.
    Escape Alpine bindings with a double colon, e.g. ::required="isStocked".
    bag: the named error bag to read, for forms validated with validateWithBag().
--}}
@props([
    'label',
    'name' => null,
    'id' => null,
    'as' => 'input',
    'type' => 'text',
    'hint' => null,
    'labelHidden' => false,
    'controlClass' => null,
    'bag' => 'default',
])

@php
    $controlId = $id ?? str_replace(['[]', '[', ']', '.'], ['', '-', '', '-'], (string) $name);
    $errorKey = $name ? str_replace(['[]', '[', ']'], ['', '.', ''], $name) : null;
    $errorBag = $errors->getBag($bag);
    $errorMessage = $errorKey && $errorBag->has($errorKey) ? $errorBag->first($errorKey) : null;
    $hintId = $hint ? $controlId.'-hint' : null;
    $errorId = $errorMessage ? $controlId.'-error' : null;
    $describedBy = trim($hintId.' '.$errorId) ?: null;

    $wrapperKeys = ['class', 'x-show', 'x-cloak'];
    $wrapperAttributes = $attributes->filter(fn ($value, $key): bool => in_array($key, $wrapperKeys, true));
    $controlAttributes = $attributes
        ->filter(fn ($value, $key): bool => ! in_array($key, $wrapperKeys, true))
        ->merge(array_filter([
            'id' => $controlId,
            'name' => $name,
            'aria-describedby' => $describedBy,
            'aria-invalid' => $errorMessage ? 'true' : null,
        ]))
        ->class(['input-box', $controlClass]);
@endphp

<div {{ $wrapperAttributes->class('fld') }}>
    <label for="{{ $controlId }}"@if($labelHidden) class="visually-hidden"@endif>{{ $label }}</label>
    @if($as === 'select')
        <select {{ $controlAttributes }}>{{ $slot }}</select>
    @elseif($as === 'textarea')
        <textarea {{ $controlAttributes }}>{{ $slot }}</textarea>
    @else
        <input type="{{ $type }}" {{ $controlAttributes }}>
        {{ $slot }}
    @endif
    @if($hint)
        <p id="{{ $hintId }}" class="fld-hint">{{ $hint }}</p>
    @endif
    @if($errorMessage)
        <p id="{{ $errorId }}" class="fld-error" role="alert">{{ $errorMessage }}</p>
    @endif
</div>
