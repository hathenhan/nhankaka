{{--
    "Payment received" for the customer. Data: App\Mail\OrderPaidMail.
    Variables: $order, $site, $orderUrl, $methodLabel, $payment (Payment), $outstanding (int)
--}}
@php
    use App\Enums\OrderStatus;
    use App\Support\Money;

    // A late payment for an order that was already cancelled (e.g. auto-cancelled while unpaid).
    $closed = in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true);
@endphp
@component('mail.layout', ['site' => $site, 'heading' => 'Toshiko đã nhận thanh toán', 'preheader' => 'Đã nhận '.Money::format($payment->amount).' cho đơn hàng '.$order->code.'.'])
    <p style="margin:0 0 12px 0;">Xin chào <strong style="color:#2A1657;">{{ $order->customer_name }}</strong>,</p>
    <p style="margin:0 0 12px 0;">
        Toshiko đã nhận <strong style="color:#1B6B3A;">{{ Money::format($payment->amount) }}</strong> cho đơn hàng
        <strong style="color:#2A1657;">{{ $order->code }}</strong>.
        @if ($closed)
            Đơn hàng này đã được huỷ trước khi khoản thanh toán về tới Toshiko. Nhân viên Toshiko sẽ liên hệ với bạn để hoàn tiền hoặc đặt lại đơn hàng.
        @else
            Đơn hàng đã được xác nhận và đang được chuẩn bị.
        @endif
    </p>
    @if ($outstanding > 0 && ! $closed)
        <p style="margin:0 0 12px 0;">
            Phần còn lại <strong style="color:#2A1657;">{{ Money::format($outstanding) }}</strong> được thanh toán khi nhận hàng.
        </p>
    @endif

    @include('mail.partials.button', ['url' => $orderUrl, 'label' => 'Xem đơn hàng'])

    @include('mail.partials.order')
@endcomponent
