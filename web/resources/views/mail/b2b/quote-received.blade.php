@php
    $hotline = \App\Support\Settings::get('site.hotline_sales');
    $hours = \App\Support\Settings::get('site.opening_hours');
@endphp
<!doctype html>
<html lang="vi">
<body style="margin:0;padding:24px;background:#f7f6fa;font-family:Arial,Helvetica,sans-serif;color:#2a1657;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e3dcf3;border-radius:10px;">
        <tr><td style="padding:20px 24px;background:#4c2a92;color:#ffffff;font-size:18px;font-weight:bold;border-radius:10px 10px 0 0;">
            Toshiko đã nhận yêu cầu báo giá của bạn
        </td></tr>
        <tr><td style="padding:20px 24px;font-size:15px;line-height:1.6;">
            <p style="margin:0 0 12px;">Chào {{ $quote->customer_name }},</p>
            <p style="margin:0 0 12px;">Cảm ơn bạn đã gửi yêu cầu báo giá. Mã yêu cầu của bạn là <strong style="color:#4c2a92;">{{ $quote->code }}</strong>.</p>
            <p style="margin:0 0 6px;"><strong>Nhu cầu:</strong> {{ $quote->need->label() }}</p>
            @if ($quote->product)<p style="margin:0 0 6px;"><strong>Sản phẩm:</strong> {{ $quote->product->name }}</p>@endif
            <p style="margin:0 0 12px;"><strong>Số lượng:</strong> {{ $quote->quantity }}</p>
            <p style="margin:0 0 12px;">Chuyên viên sẽ gọi cho bạn trong vòng 30 phút làm việc{{ filled($hours) ? ' ('.$hours.')' : '' }} và gửi báo giá chi tiết trong ngày làm việc.</p>
            @if (filled($hotline))<p style="margin:0;">Cần gấp, gọi hotline <a href="tel:{{ preg_replace('/\D+/', '', $hotline) }}" style="color:#4c2a92;font-weight:bold;">{{ $hotline }}</a>.</p>@endif
        </td></tr>
    </table>
</body>
</html>
