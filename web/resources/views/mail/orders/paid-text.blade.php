@php
    use App\Support\Money;
@endphp
Xin chào {!! $order->customer_name !!},

Toshiko đã nhận {{ Money::format($payment->amount) }} cho đơn hàng {{ $order->code }}. Đơn hàng đã được xác nhận và đang được chuẩn bị.
@if ($outstanding > 0)
Phần còn lại {{ Money::format($outstanding) }} được thanh toán khi nhận hàng.
@endif

Xem đơn hàng: {!! $orderUrl !!}

@include('mail.partials.order-text')
@include('mail.partials.footer-text')
