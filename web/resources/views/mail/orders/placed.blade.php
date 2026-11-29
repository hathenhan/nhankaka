{{--
    Order confirmation for the customer. Data: App\Mail\OrderPlacedMail.
    Variables: $order, $site, $orderUrl, $methodLabel, $dueNow, $transfer (TransferInstructions|null), $methodIsOnline
--}}
@php
    use App\Support\Money;

    $box = 'margin:18px 0;padding:16px 18px;background-color:#F1ECFC;border-radius:10px;font-size:14px;line-height:1.65;color:#2A1657;';
@endphp
@component('mail.layout', ['site' => $site, 'heading' => 'Cảm ơn bạn đã đặt hàng!', 'preheader' => 'Toshiko đã nhận đơn hàng '.$order->code.'. Tổng cộng '.Money::format($order->grand_total).'.'])
    <p style="margin:0 0 12px 0;">Xin chào <strong style="color:#2A1657;">{{ $order->customer_name }}</strong>,</p>
    <p style="margin:0 0 12px 0;">
        Toshiko đã nhận đơn hàng <strong style="color:#2A1657;">{{ $order->code }}</strong> của bạn.
        Nhân viên sẽ gọi số {{ $order->customer_phone }} để xác nhận trong thời gian sớm nhất.
    </p>

    @if ($transfer)
        <div style="{{ $box }}">
            <strong>Thông tin chuyển khoản</strong><br>
            Ngân hàng: {{ $transfer->bankName }}<br>
            Số tài khoản: <strong>{{ $transfer->accountNumber }}</strong><br>
            Chủ tài khoản: {{ $transfer->accountName }}<br>
            Số tiền: <strong>{{ Money::format($transfer->amount) }}</strong><br>
            Nội dung chuyển khoản: <strong>{{ $transfer->content }}</strong><br>
            <span style="color:#3D3654;">Vui lòng ghi đúng nội dung để đơn hàng được xác nhận tự động. Mã VietQR có trong trang đơn hàng.</span>
        </div>
    @elseif ($dueNow > 0 && $order->payment_method === 'cod')
        <div style="{{ $box }}">
            <strong>Thanh toán khi nhận hàng</strong><br>
            Bạn thanh toán <strong>{{ Money::format($dueNow) }}</strong> cho nhân viên giao hàng, bằng tiền mặt hoặc chuyển khoản. Bạn được kiểm tra hàng trước khi thanh toán.
        </div>
    @elseif ($dueNow > 0 && $methodIsOnline)
        <div style="{{ $box }}">
            <strong>Thanh toán trực tuyến qua {{ $methodLabel }}</strong><br>
            Nếu bạn chưa hoàn tất thanh toán <strong>{{ Money::format($dueNow) }}</strong>, hãy mở trang đơn hàng và bấm “Thanh toán ngay”.
        </div>
    @endif

    @include('mail.partials.button', ['url' => $orderUrl, 'label' => 'Xem đơn hàng'])

    @include('mail.partials.order')

    @if ($order->items->contains(fn ($item) => $item->isRental()))
        <p style="margin:18px 0 0 0;font-size:14px;color:#5B5670;">
            Đơn hàng có thiết bị thuê: Toshiko sẽ gửi hợp đồng thuê để bạn xác nhận trước khi giao thiết bị. Tiền cọc được hoàn lại khi kết thúc hợp đồng.
        </p>
    @endif
@endcomponent
