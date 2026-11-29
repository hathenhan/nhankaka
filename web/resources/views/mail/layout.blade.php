{{--
    HTML layout of the transactional e-mails (inline styles, table based, brand colours).

    Used with @component('mail.layout', [...]) … @endcomponent:
      site       array         App\View\Storefront::site()
      preheader  string|null   preview text shown by mail clients next to the subject
      heading    string        headline in the purple band
      $slot                    body
--}}
@php
    $name = $site['name'] ?? config('app.name');
    $preheader = $preheader ?? null;
    $heading = $heading ?? '';
@endphp
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background-color:#F7F6FA;font-family:'Be Vietnam Pro',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#3D3654;-webkit-text-size-adjust:100%;">
    @if ($preheader)
        <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">{{ $preheader }}</div>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#F7F6FA;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background-color:#ffffff;border:1px solid #E3DCF3;border-radius:14px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#4C2A92;padding:22px 28px;">
                            <a href="{{ url('/') }}" style="font-size:22px;font-weight:800;letter-spacing:0.5px;color:#ffffff;text-decoration:none;">{{ mb_strtoupper($name) }}</a>
                            <div style="margin-top:10px;font-size:20px;line-height:1.35;font-weight:700;color:#ffffff;">{{ $heading }}</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:26px 28px 8px 28px;font-size:15px;line-height:1.65;color:#3D3654;">
                            {{ $slot }}
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:8px 28px 26px 28px;font-size:13px;line-height:1.6;color:#5B5670;">
                            <div style="border-top:1px solid #E3DCF3;padding-top:16px;">
                                Cần hỗ trợ? Gọi hotline <strong style="color:#2A1657;">{{ $site['hotline_sales'] ?? '' }}</strong>@if (! empty($site['opening_hours'])) ({{ $site['opening_hours'] }})@endif.
                                <br>{{ $site['legal_name'] ?? $name }}@if (! empty($site['address'])) · {{ $site['address'] }}@endif
                            </div>
                        </td>
                    </tr>
                </table>
                <div style="max-width:600px;padding:14px 8px 0 8px;font-size:12px;line-height:1.5;color:#5B5670;">
                    Đây là email tự động từ {{ $name }}. Vui lòng không chia sẻ đường dẫn xem đơn hàng cho người khác.
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
