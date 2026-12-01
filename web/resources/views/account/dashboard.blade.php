{{-- Dashboard (/tai-khoan). Variables: $seo, $customer, $orders (latest 3), $orderCount, $address (App\Models\CustomerAddress|null) --}}
@extends('account.layout')

@section('title', 'Xin chào, '.$customer->display_name)

@section('content')
    @php
        use App\Support\Provinces;

        $links = [
            [route('account.orders'), 'Đơn hàng của tôi', $orderCount > 0 ? $orderCount.' đơn hàng' : 'Chưa có đơn hàng', 'heroicon-o-shopping-bag'],
            [route('account.addresses'), 'Sổ địa chỉ', 'Quản lý nơi nhận hàng', 'heroicon-o-map-pin'],
            [route('account.profile'), 'Thông tin tài khoản', 'Họ tên, email, công ty', 'heroicon-o-user'],
            [route('account.password'), 'Đổi mật khẩu', 'Bảo vệ tài khoản của bạn', 'heroicon-o-lock-closed'],
        ];
    @endphp

    <ul class="grid gap-3 sm:grid-cols-2">
        @foreach ($links as [$url, $label, $hint, $icon])
            <li>
                <a href="{{ $url }}" class="flex h-full items-center gap-3 rounded-lg border border-line bg-white p-4 transition-shadow hover:shadow-card">
                    <span class="grid size-12 shrink-0 place-items-center rounded-full bg-lav text-brand">{{ App\View\Storefront::icon($icon, 'size-6') }}</span>
                    <span class="min-w-0">
                        <span class="block font-semibold text-ink">{{ $label }}</span>
                        <span class="block text-[13px] text-muted">{{ $hint }}</span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>

    <section class="mt-8" aria-labelledby="recent-orders">
        <div class="flex items-end justify-between gap-3">
            <h2 id="recent-orders" class="font-display text-xl font-bold text-ink">Đơn hàng gần đây</h2>
            @if ($orderCount > 0)
                <a href="{{ route('account.orders') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-brand hover:underline">Xem tất cả</a>
            @endif
        </div>
        @if ($orders->isEmpty())
            <p class="mt-3 rounded-lg border border-dashed border-line-2 bg-white p-5 text-[15px] text-muted">Bạn chưa có đơn hàng nào. Khi đặt hàng lúc đã đăng nhập, đơn sẽ xuất hiện tại đây.</p>
        @else
            <ul class="mt-3 space-y-3">
                @foreach ($orders as $order)
                    @include('account.orders._row', ['order' => $order])
                @endforeach
            </ul>
        @endif
    </section>

    <section class="mt-8" aria-labelledby="default-address">
        <div class="flex items-end justify-between gap-3">
            <h2 id="default-address" class="font-display text-xl font-bold text-ink">Địa chỉ mặc định</h2>
            <a href="{{ $address ? route('account.addresses') : route('account.addresses.create') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-brand hover:underline">{{ $address ? 'Quản lý' : 'Thêm địa chỉ' }}</a>
        </div>
        @if ($address)
            <div class="mt-3 rounded-lg border border-line bg-white p-4 text-[15px] leading-relaxed text-ink-2 sm:p-5">
                <p class="font-semibold text-ink">{{ $address->recipient_name }} <span class="font-normal text-muted">· {{ \App\Support\Vn::formatPhone($address->phone) }}</span></p>
                <p class="mt-1">{{ collect([$address->address_line, $address->ward, Provinces::name($address->province_code)])->filter()->implode(', ') }}</p>
            </div>
        @else
            <p class="mt-3 rounded-lg border border-dashed border-line-2 bg-white p-5 text-[15px] text-muted">Chưa có địa chỉ nào. Lưu địa chỉ để điền nhanh khi thanh toán.</p>
        @endif
    </section>
@endsection
