@php
    use App\Support\Money;
@endphp
Xin chào {!! $order->customer_name !!},

Toshiko đã nhận đơn hàng {{ $order->code }} của bạn. Nhân viên sẽ gọi số {{ $order->customer_phone }} để xác nhận trong thời gian sớm nhất.

@if ($transfer)
THÔNG TIN CHUYỂN KHOẢN
Ngân hàng: {!! $transfer->bankName !!}
Số tài khoản: {{ $transfer->accountNumber }}
Chủ tài khoản: {!! $transfer->accountName !!}
Số tiền: {{ Money::format($transfer->amount) }}
Nội dung chuyển khoản: {!! $transfer->content !!}
Vui lòng ghi đúng nội dung để đơn hàng được xác nhận tự động.

@elseif ($dueNow > 0 && $order->payment_method === 'cod')
THANH TOÁN KHI NHẬN HÀNG
Bạn thanh toán {{ Money::format($dueNow) }} cho nhân viên giao hàng, bằng tiền mặt hoặc chuyển khoản.

@elseif ($dueNow > 0 && $methodIsOnline)
THANH TOÁN TRỰC TUYẾN
Nếu bạn chưa hoàn tất thanh toán {{ Money::format($dueNow) }}, hãy mở trang đơn hàng và bấm "Thanh toán ngay".

@endif
Xem đơn hàng: {!! $orderUrl !!}

@include('mail.partials.order-text')
@include('mail.partials.footer-text')
