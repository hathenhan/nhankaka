@php
    $table = function (array $rows, string $dayLabel): string {
        $html = '<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-size:14px;">';
        $html .= '<tr style="background:#f1ecfc;text-align:left;"><th>Hợp đồng</th><th>Khách hàng</th><th>Thiết bị</th><th>Hết hạn</th><th>'.e($dayLabel).'</th></tr>';

        foreach ($rows as $row) {
            $html .= '<tr style="border-top:1px solid #e3dcf3;"><td>'.e($row['code']).'</td><td>'.e($row['customer']).'<br>'.e($row['phone']).'</td><td>'.e($row['product']).' ×'.(int) $row['quantity'].'</td><td>'.e($row['end_date']).'</td><td>'.(int) $row['days'].'</td></tr>';
        }

        return $html.'</table>';
    };
@endphp
<!doctype html>
<html lang="vi">
<body style="margin:0;padding:24px;background:#f7f6fa;font-family:Arial,Helvetica,sans-serif;color:#2a1657;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:680px;margin:0 auto;background:#ffffff;border:1px solid #e3dcf3;border-radius:10px;">
        <tr><td style="padding:20px 24px;background:#4c2a92;color:#ffffff;font-size:18px;font-weight:bold;border-radius:10px 10px 0 0;">Nhắc hợp đồng thuê thiết bị</td></tr>
        <tr><td style="padding:20px 24px;font-size:15px;line-height:1.6;">
            <h2 style="margin:0 0 8px;font-size:16px;">Sắp hết hạn trong {{ $windowDays }} ngày ({{ count($expiring) }})</h2>
            @if ($expiring === [])
                <p style="margin:0 0 16px;color:#5b5670;">Không có hợp đồng nào.</p>
            @else
                <div style="margin-bottom:16px;">{!! $table($expiring, 'Còn (ngày)') !!}</div>
            @endif
            <h2 style="margin:0 0 8px;font-size:16px;color:#c8102e;">Quá hạn chưa trả thiết bị ({{ count($overdue) }})</h2>
            @if ($overdue === [])
                <p style="margin:0;color:#5b5670;">Không có hợp đồng nào.</p>
            @else
                <div>{!! $table($overdue, 'Trễ (ngày)') !!}</div>
            @endif
        </td></tr>
    </table>
</body>
</html>
