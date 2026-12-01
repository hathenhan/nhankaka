{{--
    Order page (/don-hang/{code}): thank-you right after placement, status, payment next step.
    Never cached, noindex. Data: Sales\OrderController::show().
    Variables: $seo, $order (Order with items, statusHistories, payments), $thankYou (bool), $trackPurchase (bool: report
               the purchase to analytics, true once per order), $closed (bool), $dueNow (int: still to pay to confirm the order),
               $outstanding (int: still to pay in total), $gateways (code => PaymentGateway usable for $dueNow),
               $methodLabel, $methodIsOnline, $banner (array|null), $paymentError (string|null)
--}}
@php
    use App\Enums\OrderStatus;
    use App\Enums\PaymentStatus;
    use App\Support\Money;
    use App\View\Storefront;

    $site = Storefront::site();
    $salesTel = Storefront::tel($site['hotline_sales'] ?? null);

    $statusTone = match ($order->status) {
        OrderStatus::Pending => 'cta',
        OrderStatus::Completed => 'ok',
        OrderStatus::Cancelled => 'sale',
        OrderStatus::Refunded => 'neutral',
        default => 'brand',
    };
    $paymentTone = match ($order->payment_status) {
        PaymentStatus::Paid => 'ok',
        PaymentStatus::DepositPaid => 'brand',
        PaymentStatus::Failed => 'sale',
        default => 'neutral',
    };

    $hasRental = $order->items->contains(fn ($item) => $item->isRental());
    $card = 'rounded-lg border border-line bg-white p-5 sm:p-6';

    $purchase = $trackPurchase ? [
        'transaction_id' => $order->code,
        'currency' => 'VND',
        'value' => $order->grand_total,
        'shipping' => $order->shipping_fee,
        'coupon' => $order->coupon_code,
        'payment_type' => $order->payment_method,
        'items' => $order->items->map(fn ($item) => array_filter([
            'item_id' => (string) ($item->sku ?: $item->product_id),
            'item_name' => $item->product_name,
            'item_variant' => $item->isRental() ? 'Thuê' : $item->variant_name,
            'price' => intdiv($item->line_total, max(1, $item->quantity)),
            'quantity' => $item->quantity,
        ], static fn ($value) => $value !== null))->values()->all(),
    ] : null;
@endphp

<x-layouts.minimal :seo="$seo" back-url="/" back-label="Tiếp tục mua sắm">
    {{-- The guest link carries the order's access token (?t=…). From now on this browser opens the order from
         its session, so the token leaves the address bar before any analytics script reads the page URL
         (it would hand third parties a working link to the customer's name, phone and address). --}}
    @push('head')
        <script @if (Storefront::nonce()) nonce="{{ Storefront::nonce() }}" @endif>
            (function () {
                try {
                    var url = new URL(window.location.href);
                    if (navigator.cookieEnabled && url.searchParams.has('t')) {
                        url.searchParams.delete('t');
                        window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
                    }
                } catch (e) {}
            })();
        </script>
    @endpush

    <div class="site-container py-6 sm:py-10" @if ($purchase) data-purchase="{{ json_encode($purchase, JSON_UNESCAPED_UNICODE) }}" @endif>
        <div class="mx-auto max-w-5xl">
            @if ($banner)
                <x-ui.alert :type="$banner['type']" :title="$banner['title']" class="mb-5">{{ $banner['message'] }}</x-ui.alert>
            @endif

            @if ($paymentError)
                <x-ui.alert type="error" title="Chưa khởi tạo được thanh toán trực tuyến" class="mb-5">
                    {{ $paymentError }} Đơn hàng của bạn đã được ghi nhận; bạn có thể thanh toán lại hoặc chọn phương thức khác bên dưới.
                </x-ui.alert>
            @endif

            @if (session('status'))
                <x-ui.alert type="success" class="mb-5" dismissible>{{ session('status') }}</x-ui.alert>
            @endif

            {{-- Header --}}
            <header class="{{ $card }} {{ $thankYou && ! $closed ? 'text-center' : '' }}">
                @if ($thankYou && ! $closed)
                    <span class="mx-auto grid size-16 place-items-center rounded-full bg-ok-soft text-ok">
                        <x-ui.icon name="o-check-circle" class="size-9" />
                    </span>
                    <h1 class="mt-4 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl">Cảm ơn bạn đã đặt hàng!</h1>
                    <p class="mx-auto mt-2 max-w-2xl text-[15px] leading-relaxed text-ink-2">
                        Toshiko đã nhận đơn hàng <strong class="font-semibold text-ink">{{ $order->code }}</strong>.
                        Nhân viên sẽ gọi số <strong class="font-semibold text-ink">{{ \App\Support\Vn::formatPhone($order->customer_phone) }}</strong> để xác nhận trong thời gian sớm nhất.
                        @if ($order->customer_email)
                            Thông tin đơn hàng cũng được gửi tới {{ $order->customer_email }}.
                        @endif
                    </p>
                    <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                        <x-ui.badge :tone="$statusTone">{{ $order->status->label() }}</x-ui.badge>
                        <x-ui.badge :tone="$paymentTone">{{ $order->payment_status->label() }}</x-ui.badge>
                    </div>
                @else
                    <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                        <div>
                            <p class="text-sm font-semibold text-brand">Đơn hàng của bạn</p>
                            <h1 class="mt-0.5 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl">{{ $order->code }}</h1>
                            <p class="mt-1 text-sm text-muted">Đặt lúc {{ $order->placed_at?->format('H:i d/m/Y') }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.badge :tone="$statusTone">{{ $order->status->label() }}</x-ui.badge>
                            <x-ui.badge :tone="$paymentTone">{{ $order->payment_status->label() }}</x-ui.badge>
                        </div>
                    </div>
                @endif

                @include('sales.orders.partials.timeline', ['order' => $order])
            </header>

            {{-- Full width: the transfer instructions (QR + account) need the room. --}}
            <div class="mt-6 empty:hidden">@include('sales.orders.partials.payment')</div>

            <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px] lg:items-start">
                <div class="min-w-0 space-y-6">
                    {{-- Items --}}
                    <section class="{{ $card }}" aria-labelledby="order-items">
                        <h2 id="order-items" class="font-display text-xl font-bold text-ink">Sản phẩm đã đặt</h2>
                        <ul class="mt-3 divide-y divide-line">
                            @foreach ($order->items as $item)
                                <li class="flex gap-4 py-4 first:pt-1 last:pb-0">
                                    <span class="block size-20 shrink-0 overflow-hidden rounded-md border border-line bg-white">
                                        <x-img :src="$item->image_path" alt="" width="80" height="80" sizes="80px" class="size-full object-contain" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        @if ($item->isRental())
                                            <x-ui.badge tone="brand" size="sm" class="mb-1">Thuê thiết bị</x-ui.badge>
                                        @endif
                                        <p class="text-[15px] font-semibold leading-snug text-ink">{{ $item->product_name }}</p>
                                        @if ($item->variant_name)
                                            <p class="mt-0.5 text-[13px] text-muted">Phiên bản: {{ $item->variant_name }}</p>
                                        @endif
                                        @if ($item->isRental())
                                            <dl class="mt-1 space-y-0.5 text-[13px] text-ink-2">
                                                <div class="flex flex-wrap gap-x-1.5"><dt class="shrink-0 text-muted">Thời gian thuê:</dt><dd class="font-medium">{{ $item->rental_duration }} {{ $item->rental_unit?->unitLabel() }} · {{ $item->rental_start_date?->format('d/m/Y') }} – {{ $item->rental_end_date?->format('d/m/Y') }}</dd></div>
                                                <div class="flex flex-wrap gap-x-1.5"><dt class="shrink-0 text-muted">Đơn giá:</dt><dd class="font-medium">{{ Money::format($item->unit_price) }}/{{ $item->rental_unit?->unitLabel() }} × {{ $item->quantity }} thiết bị</dd></div>
                                                @if ($item->rental_deposit > 0)
                                                    <div class="flex flex-wrap gap-x-1.5"><dt class="shrink-0 text-muted">Tiền cọc:</dt><dd class="font-medium">{{ Money::format($item->rental_deposit) }} (hoàn lại)</dd></div>
                                                @endif
                                            </dl>
                                        @else
                                            <p class="mt-0.5 text-[13px] text-muted">{{ Money::format($item->unit_price) }} × {{ $item->quantity }}</p>
                                        @endif
                                    </div>
                                    <p class="shrink-0 text-[15px] font-semibold text-ink">{{ Money::format($item->line_total) }}</p>
                                </li>
                            @endforeach
                        </ul>

                        @if ($hasRental)
                            <x-ui.alert type="info" class="mt-4">
                                Đơn hàng có thiết bị thuê: Toshiko sẽ gửi hợp đồng thuê để bạn xác nhận trước khi giao thiết bị. Tiền cọc được hoàn lại khi kết thúc hợp đồng và thiết bị được trả đúng tình trạng.
                            </x-ui.alert>
                        @endif
                    </section>
                </div>

                <aside class="space-y-6">
                    {{-- Amounts --}}
                    <section class="{{ $card }}" aria-labelledby="order-amounts">
                        <h2 id="order-amounts" class="font-display text-xl font-bold text-ink">Chi tiết thanh toán</h2>
                        <dl class="mt-3 space-y-2.5 text-[15px] text-ink-2">
                            @if ($order->subtotal > 0)
                                <div class="flex justify-between gap-4"><dt>Tạm tính sản phẩm</dt><dd class="font-semibold text-ink">{{ Money::format($order->subtotal) }}</dd></div>
                            @endif
                            @if ($order->rental_total > 0)
                                <div class="flex justify-between gap-4"><dt>Phí thuê</dt><dd class="font-semibold text-ink">{{ Money::format($order->rental_total) }}</dd></div>
                            @endif
                            @if ($order->discount_total > 0)
                                <div class="flex justify-between gap-4 text-ok"><dt>Giảm giá @if ($order->coupon_code)<span class="text-[13px]">({{ $order->coupon_code }})</span>@endif</dt><dd class="font-semibold">−{{ Money::format($order->discount_total) }}</dd></div>
                            @endif
                            <div class="flex justify-between gap-4">
                                <dt>Phí vận chuyển</dt>
                                <dd class="font-semibold text-ink">@if ($order->shipping_fee > 0){{ Money::format($order->shipping_fee) }}@else<span class="text-ok">Miễn phí</span>@endif</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-4 border-t border-line pt-3">
                                <dt class="font-semibold text-ink">Tổng cộng</dt>
                                <dd class="font-display text-2xl font-bold tracking-tight text-sale">{{ Money::format($order->grand_total) }}</dd>
                            </div>
                            @if ($order->deposit_total > 0)
                                <div class="flex justify-between gap-4"><dt>Tiền cọc thuê <span class="text-[13px] text-muted">(hoàn lại)</span></dt><dd class="font-semibold text-ink">{{ Money::format($order->deposit_total) }}</dd></div>
                            @endif
                            @if ($order->amount_due_now !== $order->grand_total + $order->deposit_total)
                                <div class="flex justify-between gap-4"><dt>{{ $order->payment_option === \App\Enums\PaymentOption::Deposit ? 'Đặt cọc trước' : 'Thanh toán đợt đầu' }}</dt><dd class="font-semibold text-ink">{{ Money::format($order->amount_due_now) }}</dd></div>
                            @endif
                            <div class="flex justify-between gap-4"><dt>Đã thanh toán</dt><dd class="font-semibold {{ $order->paid_total > 0 ? 'text-ok' : 'text-ink' }}">{{ Money::format($order->paid_total) }}</dd></div>
                            @if (! $closed && $outstanding > 0)
                                <div class="flex justify-between gap-4 rounded-md bg-lav px-3 py-2.5"><dt class="font-semibold text-ink">Còn phải thanh toán</dt><dd class="font-display text-lg font-bold text-ink">{{ Money::format($outstanding) }}</dd></div>
                            @endif
                        </dl>
                        <p class="mt-3 text-[13px] text-muted">Phương thức: {{ $methodLabel }}</p>
                    </section>

                    {{-- Delivery --}}
                    <section class="{{ $card }}" aria-labelledby="order-delivery">
                        <h2 id="order-delivery" class="font-display text-xl font-bold text-ink">Thông tin nhận hàng</h2>
                        <dl class="mt-3 space-y-2 text-[15px] text-ink-2">
                            <div><dt class="text-[13px] text-muted">Người nhận</dt><dd class="font-semibold text-ink">{{ $order->customer_name }} · {{ \App\Support\Vn::formatPhone($order->customer_phone) }}</dd></div>
                            @if ($order->customer_email)
                                <div><dt class="text-[13px] text-muted">Email</dt><dd class="break-words">{{ $order->customer_email }}</dd></div>
                            @endif
                            <div><dt class="text-[13px] text-muted">Địa chỉ</dt><dd>{{ collect([$order->address_line, $order->ward, $order->province_name])->filter()->implode(', ') }}</dd></div>
                            @if ($order->note)
                                <div><dt class="text-[13px] text-muted">Ghi chú</dt><dd class="whitespace-pre-line break-words">{{ $order->note }}</dd></div>
                            @endif
                            @if ($order->wants_vat_invoice)
                                <div class="border-t border-line pt-2">
                                    <dt class="text-[13px] text-muted">Xuất hoá đơn công ty</dt>
                                    <dd class="break-words">{{ $order->company_name }}<br>MST: {{ $order->company_tax_code }}<br>{{ $order->company_address }}</dd>
                                </div>
                            @endif
                        </dl>
                    </section>

                    <section class="{{ $card }}">
                        <h2 class="font-display text-lg font-bold text-ink">Cần hỗ trợ?</h2>
                        <p class="mt-1.5 text-sm leading-relaxed text-ink-2">Gọi hotline và đọc mã đơn <strong class="font-semibold text-ink">{{ $order->code }}</strong> để được hỗ trợ nhanh nhất.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($salesTel)
                                <x-ui.button :href="$salesTel" variant="outline" size="md" icon="heroicon-o-phone">{{ $site['hotline_sales'] }}</x-ui.button>
                            @endif
                            <x-ui.button href="/" variant="ghost" size="md">Tiếp tục mua sắm</x-ui.button>
                        </div>
                    </section>
                </aside>
            </div>
        </div>
    </div>
</x-layouts.minimal>
