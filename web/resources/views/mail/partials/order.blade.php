{{--
    Items, amounts and delivery data of an order for the HTML e-mails.
    Variables: $order (Order with items), $methodLabel
--}}
@php
    use App\Enums\PaymentOption;
    use App\Support\Money;

    $cell = 'padding:10px 0;border-bottom:1px solid #E3DCF3;font-size:14px;line-height:1.5;vertical-align:top;';
    $row = 'padding:5px 0;font-size:14px;';
@endphp

<div style="margin:22px 0 6px 0;font-size:16px;font-weight:700;color:#2A1657;">Đơn hàng {{ $order->code }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
    @foreach ($order->items as $item)
        <tr>
            <td style="{{ $cell }}color:#2A1657;">
                <strong>{{ $item->product_name }}</strong>
                @if ($item->variant_name)
                    <br><span style="color:#5B5670;">Phiên bản: {{ $item->variant_name }}</span>
                @endif
                @if ($item->isRental())
                    <br><span style="color:#5B5670;">Thuê {{ $item->rental_duration }} {{ $item->rental_unit?->unitLabel() }} ({{ $item->rental_start_date?->format('d/m/Y') }} – {{ $item->rental_end_date?->format('d/m/Y') }}) · {{ Money::format($item->unit_price) }}/{{ $item->rental_unit?->unitLabel() }} × {{ $item->quantity }} thiết bị</span>
                    @if ($item->rental_deposit > 0)
                        <br><span style="color:#5B5670;">Tiền cọc: {{ Money::format($item->rental_deposit) }} (hoàn lại)</span>
                    @endif
                @else
                    <br><span style="color:#5B5670;">{{ Money::format($item->unit_price) }} × {{ $item->quantity }}</span>
                @endif
            </td>
            <td align="right" style="{{ $cell }}white-space:nowrap;padding-left:12px;font-weight:700;color:#2A1657;">{{ Money::format($item->line_total) }}</td>
        </tr>
    @endforeach
</table>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;">
    @if ($order->subtotal > 0)
        <tr><td style="{{ $row }}">Tạm tính sản phẩm</td><td align="right" style="{{ $row }}">{{ Money::format($order->subtotal) }}</td></tr>
    @endif
    @if ($order->rental_total > 0)
        <tr><td style="{{ $row }}">Phí thuê</td><td align="right" style="{{ $row }}">{{ Money::format($order->rental_total) }}</td></tr>
    @endif
    @if ($order->discount_total > 0)
        <tr><td style="{{ $row }}color:#1B6B3A;">Giảm giá{{ $order->coupon_code ? ' ('.$order->coupon_code.')' : '' }}</td><td align="right" style="{{ $row }}color:#1B6B3A;">−{{ Money::format($order->discount_total) }}</td></tr>
    @endif
    <tr><td style="{{ $row }}">Phí vận chuyển</td><td align="right" style="{{ $row }}">{{ $order->shipping_fee > 0 ? Money::format($order->shipping_fee) : 'Miễn phí' }}</td></tr>
    <tr>
        <td style="padding:10px 0 5px 0;border-top:1px solid #E3DCF3;font-size:16px;font-weight:700;color:#2A1657;">Tổng cộng</td>
        <td align="right" style="padding:10px 0 5px 0;border-top:1px solid #E3DCF3;font-size:18px;font-weight:800;color:#C8102E;">{{ Money::format($order->grand_total) }}</td>
    </tr>
    @if ($order->deposit_total > 0)
        <tr><td style="{{ $row }}">Tiền cọc thuê (hoàn lại)</td><td align="right" style="{{ $row }}">{{ Money::format($order->deposit_total) }}</td></tr>
    @endif
    @if ($order->amount_due_now !== $order->grand_total + $order->deposit_total)
        <tr><td style="{{ $row }}">{{ $order->payment_option === PaymentOption::Deposit ? 'Đặt cọc trước' : 'Thanh toán đợt đầu' }}</td><td align="right" style="{{ $row }}font-weight:700;">{{ Money::format($order->amount_due_now) }}</td></tr>
    @endif
    @if ($order->paid_total > 0)
        <tr><td style="{{ $row }}">Đã thanh toán</td><td align="right" style="{{ $row }}color:#1B6B3A;font-weight:700;">{{ Money::format($order->paid_total) }}</td></tr>
    @endif
    <tr><td style="{{ $row }}">Phương thức thanh toán</td><td align="right" style="{{ $row }}">{{ $methodLabel }}</td></tr>
</table>

<div style="margin:22px 0 6px 0;font-size:16px;font-weight:700;color:#2A1657;">Thông tin nhận hàng</div>
<div style="font-size:14px;line-height:1.65;">
    {{ $order->customer_name }} · {{ $order->customer_phone }}<br>
    {{ collect([$order->address_line, $order->ward, $order->province_name])->filter()->implode(', ') }}
    @if ($order->note)
        <br><span style="color:#5B5670;">Ghi chú: {{ $order->note }}</span>
    @endif
    @if ($order->wants_vat_invoice)
        <br><span style="color:#5B5670;">Xuất hoá đơn: {{ $order->company_name }} · MST {{ $order->company_tax_code }} · {{ $order->company_address }}</span>
    @endif
</div>
