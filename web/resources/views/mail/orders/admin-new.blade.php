{{--
    New-order notification for the shop. Data: App\Mail\NewOrderAdminMail.
    Variables: $order, $site, $orderUrl, $methodLabel, $adminUrl
--}}
@php
    use App\Support\Money;
@endphp
@component('mail.layout', ['site' => $site, 'heading' => 'Đơn hàng mới '.$order->code, 'preheader' => $order->customer_name.' · '.$order->customer_phone.' · '.Money::format($order->grand_total)])
    <p style="margin:0 0 12px 0;">
        Khách hàng <strong style="color:#2A1657;">{{ $order->customer_name }}</strong> ({{ $order->customer_phone }}@if ($order->customer_email), {{ $order->customer_email }}@endif)
        vừa đặt đơn hàng trị giá <strong style="color:#C8102E;">{{ Money::format($order->grand_total) }}</strong> lúc {{ $order->placed_at?->format('H:i d/m/Y') }}.
    </p>
    <p style="margin:0 0 12px 0;">
        Cần thu để xác nhận đơn: <strong style="color:#2A1657;">{{ Money::format($order->amount_due_now) }}</strong> · {{ $methodLabel }}
        @if ($order->utm_source)
            <br><span style="color:#5B5670;">Nguồn: {{ $order->utm_source }}{{ $order->utm_medium ? ' / '.$order->utm_medium : '' }}{{ $order->utm_campaign ? ' / '.$order->utm_campaign : '' }}</span>
        @endif
    </p>

    @include('mail.partials.button', ['url' => $adminUrl, 'label' => 'Mở trang quản trị'])

    @include('mail.partials.order')
@endcomponent
