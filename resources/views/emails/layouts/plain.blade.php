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
    $logoUrl = asset('images/irepair-logo.jpg');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $resolvedShopName)</title>
</head>
<body style="margin: 0; padding: 0; background-color: #F8F9FB; color: #111827; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 15px; line-height: 1.6; -webkit-font-smoothing: antialiased;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #F8F9FB;">
        <tr>
            <td align="center" style="padding: 24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 560px; width: 100%; background-color: #FFFFFF; border: 1px solid #E5E7EB; border-radius: 8px; text-align: left;">
                    <tr>
                        <td style="padding: 20px 24px 16px; border-bottom: 1px solid #E5E7EB;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="vertical-align: middle; padding-right: 12px;">
                                        <img src="{{ $logoUrl }}" alt="" width="36" height="36" style="display: block; width: 36px; height: 36px; border-radius: 6px; object-fit: cover; border: 1px solid #E5E7EB;">
                                    </td>
                                    <td style="vertical-align: middle;">
                                        <div style="font-size: 16px; font-weight: 700; color: #111827; letter-spacing: -0.01em; line-height: 1.25;">
                                            {{ $resolvedShopName }}
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px; color: #111827; font-size: 15px; line-height: 1.6;">
                            <h1 style="margin: 0 0 16px; font-size: 20px; font-weight: 700; line-height: 1.3; color: #111827;">@yield('title', 'Service notification')</h1>
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 16px 24px 20px; border-top: 1px solid #E5E7EB; background-color: #FAFAFB; border-bottom-left-radius: 8px; border-bottom-right-radius: 8px; font-size: 12px; color: #6B7280; line-height: 1.6;">
                            <div style="font-weight: 600; color: #374151;">{{ $resolvedShopName }}</div>
                            @if($resolvedAddress !== '')
                                <div>{{ $resolvedAddress }}</div>
                            @endif
                            @if($phones !== [])
                                <div>{{ implode(' · ', $phones) }}</div>
                            @endif
                            <div style="margin-top: 6px; color: #9CA3AF;">This is an automated message from iRepairLink.</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
