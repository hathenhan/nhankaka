<!doctype html>
<html lang="vi">
<body style="margin:0;padding:24px;background:#f7f6fa;font-family:Arial,Helvetica,sans-serif;color:#2a1657;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e3dcf3;border-radius:10px;">
        <tr><td style="padding:20px 24px;background:#4c2a92;color:#ffffff;font-size:18px;font-weight:bold;border-radius:10px 10px 0 0;">
            Khách hàng mới: {{ $lead->type->label() }}
        </td></tr>
        <tr><td style="padding:20px 24px;font-size:15px;line-height:1.6;">
            <p style="margin:0 0 6px;"><strong>Số điện thoại:</strong> <a href="tel:{{ $lead->phone }}" style="color:#4c2a92;">{{ $lead->phone }}</a></p>
            @if ($lead->name)<p style="margin:0 0 6px;"><strong>Họ tên:</strong> {{ $lead->name }}</p>@endif
            @if ($lead->email)<p style="margin:0 0 6px;"><strong>Email:</strong> {{ $lead->email }}</p>@endif
            @if ($lead->product)<p style="margin:0 0 6px;"><strong>Sản phẩm quan tâm:</strong> {{ $lead->product->name }}</p>@endif
            @if ($lead->message)<p style="margin:0 0 6px;"><strong>Nội dung:</strong><br>{!! nl2br(e($lead->message)) !!}</p>@endif
            <hr style="border:0;border-top:1px solid #e3dcf3;margin:16px 0;">
            <p style="margin:0 0 4px;font-size:13px;color:#5b5670;">Nguồn: {{ $lead->source }}@if ($lead->utm_source) · utm_source={{ $lead->utm_source }}@endif @if ($lead->utm_campaign) · {{ $lead->utm_campaign }}@endif</p>
            @if ($lead->page_url)<p style="margin:0 0 4px;font-size:13px;color:#5b5670;word-break:break-all;">Trang: {{ $lead->page_url }}</p>@endif
            <p style="margin:0;font-size:13px;color:#5b5670;">Thời gian: {{ $lead->created_at?->format('H:i d/m/Y') }}</p>
        </td></tr>
    </table>
</body>
</html>
