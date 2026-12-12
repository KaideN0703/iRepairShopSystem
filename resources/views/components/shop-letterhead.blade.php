@php
    $shop = \App\Models\ShopSetting::allKeyed();
    $phones = array_filter([$shop['shop_phone_1'], $shop['shop_phone_2']]);
@endphp
<p {{ $attributes }}>{{ $shop['shop_name'] }} · {{ \App\Models\ShopSetting::primaryAddress() }}@if($phones) · {{ implode(' / ', $phones) }}@endif</p>
