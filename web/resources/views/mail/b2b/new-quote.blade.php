<!doctype html>
<html lang="vi">
<body style="margin:0;padding:24px;background:#f7f6fa;font-family:Arial,Helvetica,sans-serif;color:#2a1657;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e3dcf3;border-radius:10px;">
        <tr><td style="padding:20px 24px;background:#4c2a92;color:#ffffff;font-size:18px;font-weight:bold;border-radius:10px 10px 0 0;">
            Yêu cầu báo giá mới {{ $quote->code }}
        </td></tr>
        <tr><td style="padding:20px 24px;font-size:15px;line-height:1.6;">
            <p style="margin:0 0 6px;"><strong>Nhu cầu:</strong> {{ $quote->need->label() }}</p>
            @if ($quote->product)<p style="margin:0 0 6px;"><strong>Sản phẩm:</strong> {{ $quote->product->name }}</p>@endif
            <p style="margin:0 0 6px;"><strong>Số lượng:</strong> {{ $quote->quantity }}</p>
            @if ($quote->rental_duration)<p style="margin:0 0 6px;"><strong>Thời gian thuê:</strong> {{ $quote->rental_duration }}</p>@endif
            <hr style="border:0;border-top:1px solid #e3dcf3;margin:14px 0;">
            <p style="margin:0 0 6px;"><strong>Khách hàng:</strong> {{ $quote->customer_name }}</p>
            <p style="margin:0 0 6px;"><strong>Điện thoại:</strong> <a href="tel:{{ $quote->phone }}" style="color:#4c2a92;">{{ $quote->phone }}</a></p>
            @if ($quote->email)<p style="margin:0 0 6px;"><strong>Email:</strong> {{ $quote->email }}</p>@endif
            @if ($quote->company_name)<p style="margin:0 0 6px;"><strong>Công ty:</strong> {{ $quote->company_name }}@if ($quote->tax_code) (MST {{ $quote->tax_code }})@endif</p>@endif
            @if ($quote->province_code)<p style="margin:0 0 6px;"><strong>Khu vực:</strong> {{ \App\Support\Provinces::name($quote->province_code) }}</p>@endif
            @if ($quote->message)<p style="margin:0 0 6px;"><strong>Nội dung:</strong><br>{!! nl2br(e($quote->message)) !!}</p>@endif
            <hr style="border:0;border-top:1px solid #e3dcf3;margin:14px 0;">
            <p style="margin:0 0 4px;font-size:13px;color:#5b5670;">Nguồn: {{ $quote->source }}@if ($quote->utm_source) · utm_source={{ $quote->utm_source }}@endif @if ($quote->utm_campaign) · {{ $quote->utm_campaign }}@endif</p>
            <p style="margin:0;font-size:13px;color:#5b5670;">Thời gian: {{ $quote->created_at?->format('H:i d/m/Y') }}</p>
        </td></tr>
    </table>
</body>
</html>
