@php
    use App\Support\Money;
@endphp
ĐƠN HÀNG MỚI {{ $order->code }}

Khách hàng: {!! $order->customer_name !!} - {{ $order->customer_phone }}{!! $order->customer_email ? ' - '.$order->customer_email : '' !!}
Đặt lúc: {{ $order->placed_at?->format('H:i d/m/Y') }}
Cần thu để xác nhận đơn: {{ Money::format($order->amount_due_now) }}
@if ($order->utm_source)
Nguồn: {!! $order->utm_source !!}{!! $order->utm_medium ? ' / '.$order->utm_medium : '' !!}{!! $order->utm_campaign ? ' / '.$order->utm_campaign : '' !!}
@endif
Trang quản trị: {!! $adminUrl !!}

@include('mail.partials.order-text')
