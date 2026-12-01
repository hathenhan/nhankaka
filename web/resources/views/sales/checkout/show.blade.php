{{--
    One-page checkout (/thanh-toan): minimal layout, never cached, noindex.
    Data: Sales\CheckoutController::show().
    Variables: $seo, $lines (array<string, CartLine>), $totals (CartTotals for the chosen payment option),
               $coupon (Coupon|null), $token (one-time checkout token), $customer (Customer|null),
               $addresses (Collection<CustomerAddress>), $provinces (grouped options),
               $gateways (code => PaymentGateway, for the full amount), $depositGateways (list<string>: codes usable with a deposit)

    Every amount on the page is computed by the server (OrderCalculator); the `checkoutForm` Alpine
    component (resources/js/modules/sales.js) only switches between the numbers it is given.
--}}
@php
    use App\Enums\PaymentOption;
    use App\Support\Money;
    use App\Support\Navigation;

    $default = $addresses->first();
    $option = old('payment_option', PaymentOption::Full->value);
    $option = $totals->depositAvailable && $option === PaymentOption::Deposit->value ? $option : PaymentOption::Full->value;
    $invoice = (bool) old('wants_vat_invoice', false);

    $policyUrls = ['/dieu-khoan-su-dung', '/chinh-sach-doi-tra', '/chinh-sach-bao-mat'];
    if ($totals->hasRental()) {
        $policyUrls[] = '/chinh-sach-cho-thue';
    }
    $policies = array_values(array_filter(
        Navigation::footer()['policy']['links'] ?? [],
        static fn (array $link): bool => in_array($link['url'], $policyUrls, true),
    ));

    $selectedMethod = old('payment_method');
    $selectedMethod = is_string($selectedMethod) && isset($gateways[$selectedMethod]) ? $selectedMethod : array_key_first($gateways);

    $config = [
        'invoice' => $invoice,
        'option' => $option,
        'method' => $selectedMethod,
        'payNow' => ['full' => $totals->payNowFull, 'deposit' => $totals->payNowDeposit],
        'payable' => $totals->payable(),
        'depositGateways' => $depositGateways,
        'addresses' => $addresses->map(fn ($address) => [
            'id' => $address->getKey(),
            'name' => $address->recipient_name,
            'phone' => $address->phone,
            'province' => $address->province_code,
            'ward' => $address->ward,
            'line' => $address->address_line,
        ])->values()->all(),
        'tracking' => [
            'currency' => 'VND',
            'value' => $totals->grandTotal,
            'coupon' => $totals->couponCode,
            'items' => array_map(static fn ($line) => $line->trackingItem(), array_values($lines)),
        ],
    ];

    $card = 'rounded-lg border border-line bg-white p-5 sm:p-6';
    $step = 'grid size-8 shrink-0 place-items-center rounded-full bg-brand font-display text-[15px] font-bold text-white';
@endphp

<x-layouts.minimal :seo="$seo" back-url="/gio-hang" back-label="Quay lại giỏ hàng">
    <div class="site-container py-6 sm:py-10">
        <h1 class="font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl">Thanh toán</h1>
        <p class="mt-1 text-[15px] text-muted">Điền thông tin nhận hàng, chọn cách thanh toán và hoàn tất đơn hàng.</p>

        @if ($errors->any() && $errors->keys() !== ['code'])
            <x-ui.alert type="error" class="mt-5" title="Chưa đặt được hàng">
                @if ($errors->has('checkout'))
                    {{ $errors->first('checkout') }}
                @else
                    Vui lòng kiểm tra lại {{ $errors->count() }} thông tin được đánh dấu bên dưới.
                @endif
            </x-ui.alert>
        @endif

        {{-- Coupon box of the summary: its controls belong to this form through the `form` attribute.
             With JavaScript the checkout form itself is posted (checkoutForm.sendCoupon), so everything
             already typed comes back; without it only the code is sent. --}}
        <form id="checkout-coupon" method="post" action="{{ $coupon ? route('cart.coupon.remove') : route('cart.coupon.apply') }}" class="hidden">
            @csrf
            @if ($coupon)
                @method('DELETE')
            @endif
            <input type="hidden" name="return_to" value="checkout">
        </form>

        <form
            method="post"
            action="{{ route('checkout.place') }}"
            class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_400px] lg:items-start xl:gap-8"
            x-data="checkoutForm(@js($config))"
            x-on:submit="submit($event)"
            novalidate
        >
            @csrf
            <input type="hidden" name="checkout_token" value="{{ $token }}">
            {{-- The total shown on this page. The server only compares it with the real total (a price that changed meanwhile is shown again instead of charged); it is never used as a price. --}}
            <input type="hidden" name="expected_total" value="{{ $totals->grandTotal }}">

            {{-- Honeypot: people never see or fill this field. --}}
            <div class="hidden" aria-hidden="true">
                <label for="checkout-website">Website</label>
                <input id="checkout-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
            </div>

            <div class="min-w-0 space-y-6">
                {{-- 1. Delivery --}}
                <section class="{{ $card }}" aria-labelledby="checkout-delivery">
                    <div class="flex items-center gap-3">
                        <span class="{{ $step }}">1</span>
                        <h2 id="checkout-delivery" class="font-display text-xl font-bold text-ink">Thông tin nhận hàng</h2>
                    </div>

                    @if ($customer)
                        <p class="mt-3 text-sm text-ink-2">
                            Bạn đang đặt hàng bằng tài khoản <strong class="font-semibold text-ink">{{ $customer->display_name }}</strong>. Đơn hàng sẽ được lưu vào tài khoản của bạn.
                        </p>
                    @else
                        <p class="mt-3 text-sm text-ink-2">
                            Đã có tài khoản? <a href="/tai-khoan/dang-nhap" class="font-semibold text-brand underline-offset-2 hover:underline">Đăng nhập</a> để điền nhanh địa chỉ đã lưu.
                        </p>
                    @endif

                    @if ($addresses->count() > 0)
                        <div class="mt-4">
                            <label for="saved-address" class="mb-1.5 block text-sm font-semibold text-ink">Địa chỉ đã lưu</label>
                            <select id="saved-address" x-on:change="useAddress($event.target.value)" class="block min-h-12 w-full rounded-sm border border-line-2 bg-white px-3.5 text-[15px] text-ink hover:border-brand/60 focus-visible:border-brand">
                                @foreach ($addresses as $address)
                                    <option value="{{ $address->getKey() }}">{{ $address->recipient_name }} · {{ $address->address_line }}@if ($address->is_default) (mặc định)@endif</option>
                                @endforeach
                                <option value="">Nhập địa chỉ khác</option>
                            </select>
                        </div>
                    @endif

                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <x-form.input name="customer_name" label="Họ và tên" required autocomplete="name" maxlength="120" :value="$default?->recipient_name ?? $customer?->name" />
                        <x-form.input name="customer_phone" label="Số điện thoại" type="tel" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="09xx xxx xxx" :value="$default?->phone ?? $customer?->phone" />
                        <x-form.input name="customer_email" label="Email" type="email" inputmode="email" autocomplete="email" maxlength="190" hint="Để nhận xác nhận đơn hàng qua email (không bắt buộc)." wrapper-class="sm:col-span-2" :value="$customer?->email" />
                        <x-form.select name="province_code" label="Tỉnh / Thành phố" required :options="$provinces" placeholder="Chọn tỉnh / thành phố" autocomplete="address-level1" :value="$default?->province_code" />
                        <x-form.input name="ward" label="Phường / Xã" required autocomplete="address-level2" maxlength="120" :value="$default?->ward" />
                        <x-form.input name="address_line" label="Địa chỉ nhận hàng" required autocomplete="street-address" maxlength="255" placeholder="Số nhà, tên đường, toà nhà" wrapper-class="sm:col-span-2" :value="$default?->address_line" />
                        <x-form.textarea name="note" label="Ghi chú" rows="3" maxlength="1000" placeholder="Thời gian nhận hàng, hướng dẫn giao hàng, yêu cầu lắp đặt…" wrapper-class="sm:col-span-2" />
                    </div>

                    <div class="mt-5 border-t border-line pt-4">
                        <x-form.checkbox name="wants_vat_invoice" label="Xuất hoá đơn công ty" :checked="$invoice" x-model="invoice" />

                        <div class="mt-4 grid gap-4 sm:grid-cols-2" x-show="invoice" @if (! $invoice) x-cloak @endif>
                            <x-form.input name="company_name" label="Tên công ty" required autocomplete="organization" maxlength="255" wrapper-class="sm:col-span-2" :value="$customer?->company_name" x-bind:disabled="!invoice" />
                            <x-form.input name="company_tax_code" label="Mã số thuế" required inputmode="numeric" maxlength="14" hint="Gồm 10 hoặc 13 chữ số." :value="$customer?->tax_code" x-bind:disabled="!invoice" />
                            <x-form.input name="company_address" label="Địa chỉ công ty" required maxlength="255" x-bind:disabled="!invoice" />
                        </div>
                    </div>
                </section>

                {{-- 2. Payment --}}
                <section class="{{ $card }}" aria-labelledby="checkout-payment">
                    <div class="flex items-center gap-3">
                        <span class="{{ $step }}">2</span>
                        <h2 id="checkout-payment" class="font-display text-xl font-bold text-ink">Thanh toán</h2>
                    </div>

                    @if ($totals->depositAvailable)
                        <fieldset class="mt-4">
                            <legend class="mb-3 text-lg font-bold text-ink">Hình thức thanh toán</legend>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-form.radio card name="payment_option" value="full" :checked="$option === 'full'" x-model="option" label="Thanh toán toàn bộ" hint="Thanh toán {{ Money::format($totals->payNowFull) }} một lần." />
                                <x-form.radio card name="payment_option" value="deposit" :checked="$option === 'deposit'" x-model="option" label="Đặt cọc {{ $totals->depositPercent }}% trước" hint="Cọc {{ Money::format($totals->payNowDeposit) }} để giữ hàng, phần còn lại thanh toán khi nhận." />
                            </div>
                            @error('payment_option')
                                <p class="mt-2 text-[13px] font-medium text-sale" role="alert">{{ $message }}</p>
                            @enderror
                        </fieldset>
                    @else
                        <input type="hidden" name="payment_option" value="full">
                    @endif

                    <div class="mt-5" x-on:change="pickMethod($event)" data-payment-methods>
                        @include('payment.partials.methods', ['gateways' => $gateways, 'selected' => $selectedMethod])
                    </div>

                    <p class="mt-3 text-[13px] leading-relaxed text-muted" x-show="option === 'deposit'" x-cloak>
                        Đặt cọc được thanh toán bằng chuyển khoản hoặc cổng thanh toán trực tuyến; thanh toán khi nhận hàng không áp dụng cho khoản cọc.
                    </p>
                </section>
            </div>

            {{-- Summary --}}
            <aside class="{{ $card }} lg:sticky lg:top-6" aria-labelledby="checkout-summary">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 id="checkout-summary" class="font-display text-xl font-bold text-ink">Đơn hàng của bạn</h2>
                    <a href="/gio-hang" class="text-sm font-semibold text-brand hover:text-ink">Sửa giỏ hàng</a>
                </div>

                <ul class="mt-4 divide-y divide-line">
                    @foreach ($lines as $line)
                        <li class="flex gap-3 py-3 first:pt-0">
                            <span class="relative block size-16 shrink-0 rounded-md border border-line bg-white">
                                <x-img :src="$line->imagePath()" alt="" width="64" height="64" sizes="64px" class="size-full rounded-md object-contain" />
                                <span class="absolute -right-2 -top-2 grid min-w-6 place-items-center rounded-full bg-ink px-1.5 text-xs font-bold leading-6 text-white" aria-label="Số lượng {{ $line->quantity }}">{{ $line->quantity }}</span>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="line-clamp-2 text-sm font-semibold leading-snug text-ink">{{ $line->name() }}</p>
                                @if ($line->isRental())
                                    <p class="mt-0.5 text-[13px] leading-snug text-muted">Thuê {{ $line->durationLabel() }} · {{ $line->periodLabel() }}</p>
                                    @if ($line->deposit() > 0)
                                        <p class="text-[13px] leading-snug text-muted">Cọc {{ Money::format($line->deposit()) }}</p>
                                    @endif
                                @elseif ($line->variantName())
                                    <p class="mt-0.5 text-[13px] text-muted">{{ $line->variantName() }}</p>
                                @endif
                            </div>
                            <p class="shrink-0 text-sm font-semibold text-ink">{{ Money::format($line->lineTotal) }}</p>
                        </li>
                    @endforeach
                </ul>

                {{-- Coupon --}}
                <div class="mt-1 border-t border-line pt-4">
                    @if ($coupon)
                        <div class="flex items-center justify-between gap-3 rounded-md border border-dashed border-ok/50 bg-ok-soft px-3.5 py-2">
                            <p class="min-w-0 text-sm text-ink">
                                <span class="flex items-center gap-1.5 font-semibold text-ok"><x-ui.icon name="o-ticket" class="size-5 shrink-0" /> <span class="truncate">{{ $coupon->code }}</span></span>
                                @if ($coupon->description)
                                    <span class="mt-0.5 block text-[13px] text-ink-2">{{ $coupon->description }}</span>
                                @endif
                            </p>
                            <button type="submit" form="checkout-coupon" class="inline-flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-sm px-2 text-sm font-semibold text-brand hover:text-ink">Gỡ mã</button>
                        </div>
                    @else
                        <label for="checkout-coupon-code" class="text-sm font-semibold text-ink">Mã giảm giá</label>
                        <div class="mt-1.5 flex gap-2">
                            <input
                                id="checkout-coupon-code"
                                type="text"
                                name="code"
                                form="checkout-coupon"
                                value="{{ old('code') }}"
                                maxlength="50"
                                autocomplete="off"
                                autocapitalize="characters"
                                placeholder="Nhập mã giảm giá"
                                @error('code') aria-invalid="true" aria-describedby="checkout-coupon-error" @enderror
                                class="block min-h-12 w-full min-w-0 rounded-sm border border-line-2 bg-white px-3.5 text-[15px] uppercase text-ink placeholder:normal-case placeholder:text-muted hover:border-brand/60 focus-visible:border-brand"
                            >
                            <x-ui.button type="submit" form="checkout-coupon" variant="outline" size="md" class="shrink-0">Áp dụng</x-ui.button>
                        </div>
                        @error('code')
                            <p id="checkout-coupon-error" class="mt-1.5 text-[13px] font-medium text-sale" role="alert">{{ $message }}</p>
                        @enderror
                    @endif

                    @if (session('cart_status'))
                        <p class="mt-1.5 text-[13px] font-medium text-ok" role="status">{{ session('cart_status') }}</p>
                    @endif
                </div>

                @include('sales.cart.partials.totals', ['totals' => $totals, 'payNow' => false])

                <div class="mt-4 rounded-md bg-lav px-4 py-3.5">
                    <div class="flex items-baseline justify-between gap-4">
                        <p class="min-w-0 text-[15px] font-semibold text-ink">Cần thanh toán ngay</p>
                        <p class="shrink-0 whitespace-nowrap font-display text-2xl font-bold tracking-tight text-ink" data-pay-now x-text="payNowText()">{{ Money::format($totals->amountDueNow) }}</p>
                    </div>
                    <p class="mt-1.5 text-[13px] leading-relaxed text-ink-2" x-show="payLater() > 0" @if ($totals->payLater() <= 0) x-cloak @endif>
                        Còn lại <strong class="font-semibold text-ink" x-text="money(payLater())">{{ Money::format($totals->payLater()) }}</strong>
                        {{ $totals->hasRental() ? 'thanh toán khi nhận hàng hoặc theo hợp đồng thuê.' : 'thanh toán khi nhận hàng.' }}
                    </p>
                    <p class="mt-1.5 text-[13px] leading-relaxed text-ink-2" x-show="method === 'cod'" @if ($selectedMethod !== 'cod') x-cloak @endif>
                        Bạn chọn thanh toán khi nhận hàng: chưa cần chuyển tiền trước, thanh toán khoản này cho nhân viên giao hàng.
                    </p>
                </div>

                <div class="mt-5">
                    <x-form.checkbox name="agree" :checked="(bool) old('agree', false)">
                        Tôi đã đọc và đồng ý với
                        @forelse ($policies as $policy)
                            <a href="{{ $policy['url'] }}" target="_blank" rel="noopener" class="font-semibold text-brand underline-offset-2 hover:underline">{{ mb_strtolower(mb_substr($policy['name'], 0, 1)).mb_substr($policy['name'], 1) }}</a>@if (! $loop->last), @endif
                        @empty
                            điều khoản mua hàng
                        @endforelse
                        của Toshiko.
                    </x-form.checkbox>
                </div>

                <x-ui.button type="submit" variant="cta" size="xl" block class="mt-5" icon="heroicon-o-lock-closed" x-bind:aria-busy="submitting" x-bind:disabled="submitting">
                    Đặt hàng
                </x-ui.button>

                <p class="mt-3 flex items-start justify-center gap-1.5 text-center text-[13px] leading-relaxed text-muted">
                    <x-ui.icon name="o-shield-check" class="mt-0.5 size-4 shrink-0 text-ok" />
                    Thông tin của bạn được bảo mật. Nhân viên Toshiko sẽ gọi xác nhận đơn hàng.
                </p>
            </aside>
        </form>
    </div>
</x-layouts.minimal>
