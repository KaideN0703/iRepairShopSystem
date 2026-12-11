@props([
    'number' => '',
])

@php
    $displayNumber = trim((string) $number);
    $normalized = preg_replace('/[^\d+]/', '', $displayNumber) ?? '';

    if (preg_match('/^09\d{9}$/', $normalized) === 1) {
        $telHref = '+63'.substr($normalized, 1);
    } elseif (preg_match('/^639\d{9}$/', $normalized) === 1) {
        $telHref = '+'.$normalized;
    } elseif (preg_match('/^0\d{8,10}$/', $normalized) === 1) {
        $telHref = '+63'.substr($normalized, 1);
    } else {
        $telHref = $normalized;
    }
@endphp

@if($displayNumber !== '' && preg_match('/\d/', $telHref) === 1)
    <a href="tel:{{ $telHref }}" {{ $attributes }}>{{ $slot->isNotEmpty() ? $slot : $displayNumber }}</a>
@endif

