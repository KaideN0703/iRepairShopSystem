{{--
    Pick one of a few options (shadcn ToggleGroup / RadioGroup) as native radio buttons in a segmented row.
    options: [value => label]. class goes on the fieldset; every other attribute (e.g. x-model) goes on each radio.
    Use a select instead when there are more than three or four options.
--}}
@props([
    'legend',
    'name',
    'options' => [],
    'hint' => null,
])

@php
    $hintId = $hint ? 'choice-'.$name.'-hint' : null;
@endphp

<fieldset {{ $attributes->only('class')->class('choice-field') }} @if($hintId) aria-describedby="{{ $hintId }}" @endif>
    <legend class="choice-legend">{{ $legend }}</legend>
    <div class="seg-group seg-group--field">
        @foreach($options as $value => $optionLabel)
            <label class="seg-item">
                <input type="radio" name="{{ $name }}" value="{{ $value }}" class="visually-hidden" {{ $attributes->except('class') }}>
                {{ $optionLabel }}
            </label>
        @endforeach
    </div>
    @if($hint)
        <p id="{{ $hintId }}" class="fld-hint">{{ $hint }}</p>
    @endif
</fieldset>
