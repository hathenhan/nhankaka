{{-- Printable order sheet. Data: $order (Order with items and payments). --}}
@php
    use App\Enums\LineType;
    use App\Support\Money;
    use App\Support\Settings;

    $address = collect([$order->address_line, $order->ward, $order->province_name])->filter()->implode(', ');
@endphp
<div class="sheet">
    <div class="toolbar"><button type="button" onclick="window.print()">In đơn hàng</button></div>

    <div class="head">
        <div>
            <h1>{{ Settings::get('site.legal_name') }}</h1>
            <div class="muted">{{ Settings::get('site.address') }}</div>
            <div class="muted">MST {{ Settings::get('site.tax_code') }} · Hotline {{ Settings::get('site.hotline_sales') }}</div>
        </div>
        <div style="text-align:right">
            <strong>ĐƠN HÀNG {{ $order->code }}</strong><br>
            <span class="muted">Ngày đặt: {{ $order->placed_at?->format('d/m/Y H:i') }}</span><br>
            <span class="muted">Trạng thái: {{ $order->status->label() }} · {{ $order->payment_status->label() }}</span>
        </div>
    </div>

    <h2>Khách hàng</h2>
    <div><strong>{{ $order->customer_name }}</strong> · {{ $order->customer_phone }}@if ($order->customer_email) · {{ $order->customer_email }}@endif</div>
    <div>{{ $address ?: 'Chưa có địa chỉ giao hàng' }}</div>
    @if ($order->note)
        <div class="muted">Ghi chú của khách: {{ $order->note }}</div>
    @endif
    @if ($order->wants_vat_invoice)
        <div>Xuất hoá đơn VAT: {{ $order->company_name }} · MST {{ $order->company_tax_code }} · {{ $order->company_address }}</div>
    @endif

    <h2>Sản phẩm</h2>
    <table>
        <thead>
            <tr><th>Sản phẩm</th><th class="num">Đơn giá</th><th class="num">SL</th><th class="num">Thành tiền</th></tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td>
                        {{ $item->product_name }}@if ($item->variant_name) — {{ $item->variant_name }}@endif
                        @if ($item->sku)<span class="muted"> ({{ $item->sku }})</span>@endif
                        @if ($item->line_type === LineType::Rental)
                            <br><span class="muted">Thuê {{ $item->rental_duration }} {{ $item->rental_unit?->label() }}
                            ({{ $item->rental_start_date?->format('d/m/Y') }} – {{ $item->rental_end_date?->format('d/m/Y') }}),
                            cọc {{ Money::format($item->rental_deposit) }}</span>
                        @endif
                    </td>
                    <td class="num">{{ Money::format($item->unit_price) }}{{ $item->line_type === LineType::Rental ? ' / '.$item->rental_unit?->label() : '' }}</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num">{{ Money::format($item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Thanh toán</h2>
    <table>
        <tr><td>Tạm tính</td><td class="num">{{ Money::format($order->subtotal) }}</td></tr>
        @if ($order->rental_total > 0)<tr><td>Tiền thuê</td><td class="num">{{ Money::format($order->rental_total) }}</td></tr>@endif
        @if ($order->discount_total > 0)<tr><td>Giảm giá{{ $order->coupon_code ? ' ('.$order->coupon_code.')' : '' }}</td><td class="num">− {{ Money::format($order->discount_total) }}</td></tr>@endif
        <tr><td>Phí giao hàng</td><td class="num">{{ $order->shipping_fee > 0 ? Money::format($order->shipping_fee) : 'Miễn phí' }}</td></tr>
        <tr class="total"><td>Tổng cộng</td><td class="num">{{ Money::format($order->grand_total) }}</td></tr>
        @if ($order->deposit_total > 0)<tr><td>Tiền cọc thiết bị thuê (hoàn lại)</td><td class="num">{{ Money::format($order->deposit_total) }}</td></tr>@endif
        <tr><td>Đã thanh toán</td><td class="num">{{ Money::format($order->paid_total) }}</td></tr>
        <tr><td><strong>Còn phải thu</strong></td><td class="num"><strong>{{ Money::format($order->amountOutstanding()) }}</strong></td></tr>
    </table>

    <p class="muted" style="margin-top:24px">Cảm ơn quý khách đã mua hàng tại {{ Settings::get('site.name') }}.</p>
</div>
