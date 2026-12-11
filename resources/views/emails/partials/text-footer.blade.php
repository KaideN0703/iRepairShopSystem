@php
    $resolvedShopName = trim((string) ($shopName ?? setting('shop_name', 'iRepair Gadget Service Center'))) ?: 'iRepair Gadget Service Center';
    $resolvedAddress = \App\Models\ShopSetting::primaryAddress();
    $phone1 = trim((string) setting('shop_phone_1', '0976 066 6634'));
    $phone2 = trim((string) setting('shop_phone_2', '0927 838 2900'));
    $phones = array_values(array_filter([$phone1, $phone2], static fn (string $p): bool => $p !== ''));
    if ($phones === []) {
        $fallbackContact = trim((string) ($contactNumber ?? setting('contact_number', '')));
        if ($fallbackContact !== '') {
            $phones[] = $fallbackContact;
        }
    }
@endphp
------------------------------------------------------------
{!! $resolvedShopName !!}
@if($resolvedAddress !== ''){!! $resolvedAddress !!}
@endif
@if($phones !== []){!! implode(' · ', $phones) !!}
@endif
This is an automated message from iRepairLink.
