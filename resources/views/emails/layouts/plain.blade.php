<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $shopName ?? 'Service Notification')</title>
</head>
<body style="margin: 0; padding: 0; background-color: #FFFFFF; color: #111827; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 15px; line-height: 1.6; -webkit-font-smoothing: antialiased;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #FFFFFF;">
        <tr>
            <td align="center" style="padding: 32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 560px; width: 100%; text-align: left;">
                    <tr>
                        <td style="padding-bottom: 16px; border-bottom: 1px solid #E5E7EB;">
                            <div style="font-size: 16px; font-weight: 600; color: #111827; letter-spacing: -0.01em;">
                                {{ $shopName ?? 'iRepair Gadget Service Center' }}
                            </div>
                            @if(!empty($branchName))
                                <div style="font-size: 13px; color: #6B7280; margin-top: 2px;">
                                    {{ $branchName }}
                                </div>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 0; color: #111827; font-size: 15px; line-height: 1.6;">
                            <h1 style="margin: 0 0 16px; font-size: 21px; line-height: 1.3;">@yield('title', 'Service notification')</h1>
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding-top: 16px; border-top: 1px solid #E5E7EB; font-size: 12px; color: #6B7280; line-height: 1.5;">
                            <div style="font-weight: 500; color: #374151;">{{ $shopName ?? 'iRepair Gadget Service Center' }}</div>
                            @if(!empty($branchName) || !empty($contactNumber))
                                <div>
                                    @if(!empty($branchName)){{ $branchName }}@endif
                                    @if(!empty($branchName) && !empty($contactNumber)) &middot; @endif
                                    @if(!empty($contactNumber)){{ $contactNumber }}@endif
                                </div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
