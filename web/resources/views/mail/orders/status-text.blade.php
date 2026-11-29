Xin chào {!! $order->customer_name !!},

{!! $statusMessage !!}

Mã đơn hàng: {{ $order->code }}
Trạng thái: {{ $status->label() }}
Xem đơn hàng: {!! $orderUrl !!}

@include('mail.partials.order-text')
@include('mail.partials.footer-text')
