@php
    use App\Enums\PaymentOption;
    use App\Support\Money;
@endphp
ĐƠN HÀNG {{ $order->code }}
----------------------------------------
@foreach ($order->items as $item)
- {!! $item->product_name !!}{!! $item->variant_name ? ' ('.$item->variant_name.')' : '' !!}
@if ($item->isRental())
  Thuê {{ $item->rental_duration }} {{ $item->rental_unit?->unitLabel() }} ({{ $item->rental_start_date?->format('d/m/Y') }} - {{ $item->rental_end_date?->format('d/m/Y') }}), {{ Money::format($item->unit_price) }}/{{ $item->rental_unit?->unitLabel() }} x {{ $item->quantity }} thiết bị: {{ Money::format($item->line_total) }}
@if ($item->rental_deposit > 0)
  Tiền cọc: {{ Money::format($item->rental_deposit) }} (hoàn lại)
@endif
@else
  {{ Money::format($item->unit_price) }} x {{ $item->quantity }} = {{ Money::format($item->line_total) }}
@endif
@endforeach
----------------------------------------
@if ($order->subtotal > 0)
Tạm tính sản phẩm: {{ Money::format($order->subtotal) }}
@endif
@if ($order->rental_total > 0)
Phí thuê: {{ Money::format($order->rental_total) }}
@endif
@if ($order->discount_total > 0)
Giảm giá{!! $order->coupon_code ? ' ('.$order->coupon_code.')' : '' !!}: -{{ Money::format($order->discount_total) }}
@endif
Phí vận chuyển: {{ $order->shipping_fee > 0 ? Money::format($order->shipping_fee) : 'Miễn phí' }}
TỔNG CỘNG: {{ Money::format($order->grand_total) }}
@if ($order->deposit_total > 0)
Tiền cọc thuê (hoàn lại): {{ Money::format($order->deposit_total) }}
@endif
@if ($order->amount_due_now !== $order->grand_total + $order->deposit_total)
{{ $order->payment_option === PaymentOption::Deposit ? 'Đặt cọc trước' : 'Thanh toán đợt đầu' }}: {{ Money::format($order->amount_due_now) }}
@endif
@if ($order->paid_total > 0)
Đã thanh toán: {{ Money::format($order->paid_total) }}
@endif
Phương thức thanh toán: {!! $methodLabel !!}

NHẬN HÀNG
{!! $order->customer_name !!} - {{ $order->customer_phone }}
{!! collect([$order->address_line, $order->ward, $order->province_name])->filter()->implode(', ') !!}
@if ($order->note)
Ghi chú: {!! $order->note !!}
@endif
@if ($order->wants_vat_invoice)
Xuất hoá đơn: {!! $order->company_name !!} - MST {{ $order->company_tax_code }} - {!! $order->company_address !!}
@endif
