{{--
    Status update for the customer. Data: App\Mail\OrderStatusMail.
    Variables: $order, $site, $orderUrl, $methodLabel, $status (OrderStatus), $headline, $statusMessage
--}}
@component('mail.layout', ['site' => $site, 'heading' => $headline, 'preheader' => 'Đơn hàng '.$order->code.': '.mb_strtolower($status->label()).'.'])
    <p style="margin:0 0 12px 0;">Xin chào <strong style="color:#2A1657;">{{ $order->customer_name }}</strong>,</p>
    <p style="margin:0 0 12px 0;">{{ $statusMessage }}</p>
    <p style="margin:0 0 12px 0;">Mã đơn hàng: <strong style="color:#2A1657;">{{ $order->code }}</strong> · Trạng thái: <strong style="color:#2A1657;">{{ $status->label() }}</strong></p>

    @include('mail.partials.button', ['url' => $orderUrl, 'label' => 'Xem đơn hàng'])

    @include('mail.partials.order')
@endcomponent
