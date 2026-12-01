{{--
    Lines + summary of the cart, or the empty state. Rendered inside the cart page and returned as
    `html` by the cart endpoints (CartController::json()).
    Variables: $lines (array<string, CartLine>), $totals (CartTotals), $coupon (Coupon|null), $notices (list<string>)
--}}
@if ($notices !== [])
    <x-ui.alert type="warning" class="mb-4" title="Giỏ hàng vừa được cập nhật">
        <ul class="list-disc space-y-1 pl-5">
            @foreach ($notices as $notice)
                <li>{{ $notice }}</li>
            @endforeach
        </ul>
    </x-ui.alert>
@endif

@if ($lines === [])
    <x-ui.empty-state title="Giỏ hàng đang trống" icon="heroicon-o-shopping-cart" class="py-16">
        Bạn chưa chọn sản phẩm nào. Khám phá ghế massage, máy chạy bộ, xe đạp tập và thiết bị cho thuê của Toshiko.
        <x-slot:action>
            <x-ui.button href="/" variant="cta" size="lg" icon="heroicon-o-arrow-left">Tiếp tục xem sản phẩm</x-ui.button>
            <x-ui.button href="/tra-cuu-don-hang" variant="outline" size="lg">Tra cứu đơn hàng</x-ui.button>
        </x-slot:action>
    </x-ui.empty-state>
@else
    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px] lg:items-start xl:gap-8">
        <section aria-label="Sản phẩm trong giỏ" class="min-w-0">
            <ul class="divide-y divide-line overflow-hidden rounded-lg border border-line bg-white">
                @foreach ($lines as $line)
                    @include('sales.cart.partials.line', ['line' => $line])
                @endforeach
            </ul>

            <ul class="mt-4 grid gap-x-6 gap-y-2 text-[13px] text-muted sm:grid-cols-3">
                <li class="flex items-center gap-2"><x-ui.icon name="o-truck" class="size-5 shrink-0 text-brand" /> Giao hàng, lắp đặt tận nơi</li>
                <li class="flex items-center gap-2"><x-ui.icon name="o-shield-check" class="size-5 shrink-0 text-brand" /> Bảo hành chính hãng</li>
                <li class="flex items-center gap-2"><x-ui.icon name="o-arrow-path" class="size-5 shrink-0 text-brand" /> Lỗi 1 đổi 1 theo chính sách</li>
            </ul>
        </section>

        <aside aria-label="Tóm tắt đơn hàng" class="rounded-lg border border-line bg-white p-5 sm:p-6 lg:sticky lg:top-24">
            <h2 class="font-display text-xl font-bold text-ink">Tóm tắt đơn hàng</h2>

            {{-- Coupon --}}
            <div class="mt-4">
                @if ($coupon)
                    <div class="flex items-center justify-between gap-3 rounded-md border border-dashed border-ok/50 bg-ok-soft px-3.5 py-2.5">
                        <p class="min-w-0 text-sm text-ink">
                            <span class="flex items-center gap-1.5 font-semibold text-ok"><x-ui.icon name="o-ticket" class="size-5 shrink-0" /> <span class="truncate">{{ $coupon->code }}</span></span>
                            @if ($coupon->description)
                                <span class="mt-0.5 block text-[13px] text-ink-2">{{ $coupon->description }}</span>
                            @endif
                        </p>
                        <form method="post" action="{{ route('cart.coupon.remove') }}" x-on:submit.prevent="removeCoupon()" class="shrink-0">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-sm px-2 text-sm font-semibold text-brand hover:text-ink">Gỡ mã</button>
                        </form>
                    </div>
                @else
                    <form method="post" action="{{ route('cart.coupon.apply') }}" x-on:submit.prevent="applyCoupon($event)" novalidate>
                        @csrf
                        <label for="coupon-code" class="text-sm font-semibold text-ink">Mã giảm giá</label>
                        <div class="mt-1.5 flex gap-2">
                            <input
                                id="coupon-code"
                                type="text"
                                name="code"
                                value="{{ old('code') }}"
                                maxlength="50"
                                autocomplete="off"
                                autocapitalize="characters"
                                placeholder="Nhập mã giảm giá"
                                aria-describedby="coupon-error"
                                class="block min-h-12 w-full min-w-0 rounded-sm border border-line-2 bg-white px-3.5 text-[15px] uppercase text-ink placeholder:normal-case placeholder:text-muted hover:border-brand/60 focus-visible:border-brand"
                            >
                            <x-ui.button type="submit" variant="outline" size="md" class="shrink-0" x-bind:aria-busy="busy" x-bind:disabled="busy">Áp dụng</x-ui.button>
                        </div>
                        <p id="coupon-error" class="mt-1.5 text-[13px] font-medium text-sale" role="alert" x-show="couponError" x-text="couponError" x-cloak></p>
                    </form>
                @endif
            </div>

            @include('sales.cart.partials.totals', ['totals' => $totals])

            <x-ui.button :href="route('checkout.show')" variant="cta" size="xl" block class="mt-5" icon="heroicon-o-lock-closed">
                Tiến hành đặt hàng
            </x-ui.button>

            <p class="mt-3 text-center text-[13px] leading-relaxed text-muted">
                Chọn thanh toán khi nhận hàng (COD), chuyển khoản VietQR hoặc cổng thanh toán trực tuyến ở bước tiếp theo.
            </p>
        </aside>
    </div>
@endif
