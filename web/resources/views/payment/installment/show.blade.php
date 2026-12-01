{{--
    Instalment calculator and request form of a product: GET /tra-gop/{product:slug}
    (App\Http\Controllers\Payment\InstallmentController::show()).

    Variables:
      $seo              App\Support\Seo\SeoData           noindex
      $product          App\Models\Product
      $quote            App\Services\Catalog\PriceQuote   the price every number on the page is computed from
      $offers           list<array>                       plans admitting the price, each with its schedules (see the controller)
      $types            array<string, string>             provider types that have plans: value => label
      $selectedPlanId   int|null                          plan shown first
      $selectedPercent  int                               down payment (percent) shown first
      $documents        list<string>                      papers a finance company asks for at this price
      $provinces        array                             optgroups for the province select
      $submitted        array|null                        set right after a request was sent (thank-you state)
      $breadcrumb       list<array{0: string, 1: string|null}>

    The page works without JavaScript (every plan and down payment is a radio button and the server
    recomputes all amounts); the `installmentCalculator` Alpine component (resources/js/modules/payment.js)
    narrows the choices step by step and keeps the schedule in sync.
--}}
@php
    use App\Enums\InstallmentType;
    use App\Support\Money;
    use App\View\Storefront;

    $price = $quote->price;

    // Schedule of an offer at a down payment, or at the closest one it accepts.
    $scheduleAt = static function (array $offer, int $percent): array {
        foreach ($offer['schedules'] as $schedule) {
            if ($schedule['percent'] >= $percent) {
                return $schedule;
            }
        }

        return $offer['schedules'][array_key_last($offer['schedules'])];
    };

    $grouped = [];

    foreach ($offers as $offer) {
        $grouped[$offer['type']][$offer['provider']][] = $offer;
    }

    $percents = [];

    foreach ($offers as $offer) {
        foreach ($offer['schedules'] as $schedule) {
            $percents[$schedule['percent']] = $schedule['down'];
        }
    }

    ksort($percents);

    $current = null;

    foreach ($offers as $offer) {
        if ($offer['id'] === $selectedPlanId) {
            $current = $offer;
        }
    }

    $currentSchedule = $current === null ? null : $scheduleAt($current, $selectedPercent);
    $currentPercent = $currentSchedule['percent'] ?? $selectedPercent;

    $site = Storefront::site();
    $salesTel = Storefront::tel($site['hotline_sales'] ?? null);

    $chip = 'flex min-h-11 cursor-pointer flex-col justify-center rounded-md border border-line-2 bg-white px-4 py-2.5 text-[15px] leading-snug text-ink-2 transition-colors hover:border-brand/60 has-checked:border-brand has-checked:bg-lav has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand';
    $step = 'grid size-7 shrink-0 place-items-center rounded-full bg-brand text-sm font-bold text-white';
@endphp

<x-layouts.app :seo="$seo">
    <div class="site-container pb-12 lg:pb-16">
        <x-ui.breadcrumb :items="$breadcrumb" />

        <header class="mt-2 max-w-3xl">
            <h1 class="text-[1.75rem] leading-tight sm:text-4xl">Mua trả góp {{ \App\Support\Vn::inSentence($product->name) }}</h1>
            <p class="mt-3 text-base text-ink-2">
                Chọn hình thức, kỳ hạn và mức trả trước để xem số tiền góp mỗi tháng. Sau khi bạn gửi đăng ký,
                nhân viên Toshiko sẽ gọi lại để hoàn tất hồ sơ, bạn chưa cần thanh toán gì trên website.
            </p>
        </header>

        @if ($submitted)
            {{-- Thank-you state --}}
            <section
                class="mt-8 max-w-3xl rounded-lg border border-ok/25 bg-ok-soft p-6 sm:p-8"
                role="status"
                data-installment-submitted
                data-product-id="{{ $product->getKey() }}"
                data-product-name="{{ $product->name }}"
                data-value="{{ $price }}"
            >
                <div class="flex items-start gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-full bg-white text-ok">
                        <x-ui.icon name="o-check-circle" class="size-8" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-xl font-bold text-ok sm:text-2xl">Đã nhận đăng ký trả góp</h2>
                        <p class="mt-2 text-[15px] leading-relaxed text-ink-2">{{ $submitted['message'] ?? '' }}</p>
                    </div>
                </div>

                <dl class="mt-6 grid gap-3 rounded-md bg-white p-4 text-[15px] sm:grid-cols-2">
                    <div>
                        <dt class="text-[13px] text-muted">Sản phẩm</dt>
                        <dd class="font-semibold text-ink">{{ $product->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-[13px] text-muted">Gói trả góp</dt>
                        <dd class="font-semibold text-ink">{{ $submitted['provider'] ?? '' }}, {{ (int) ($submitted['tenor_months'] ?? 0) }} tháng</dd>
                    </div>
                    <div>
                        <dt class="text-[13px] text-muted">Trả trước</dt>
                        <dd class="font-semibold text-ink">{{ Money::format((int) ($submitted['down_payment'] ?? 0)) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[13px] text-muted">Góp mỗi tháng (dự kiến)</dt>
                        <dd class="font-semibold text-sale">{{ Money::format((int) ($submitted['monthly_payment'] ?? 0)) }}</dd>
                    </div>
                </dl>

                <div class="mt-6 flex flex-wrap gap-3">
                    <x-ui.button :href="$product->url" variant="primary" size="lg">Quay lại sản phẩm</x-ui.button>
                    <x-ui.button :href="route('installment.show', $product, false)" variant="outline" size="lg">Tính gói khác</x-ui.button>
                    @if ($salesTel)
                        <x-ui.button :href="$salesTel" variant="ghost" size="lg" icon="heroicon-o-phone">Gọi {{ $site['hotline_sales'] }}</x-ui.button>
                    @endif
                </div>
            </section>
        @elseif ($offers === [])
            {{-- No plan admits this price --}}
            <div class="mt-8 max-w-3xl rounded-lg border border-line bg-white p-6 sm:p-8">
                <h2 class="text-xl font-bold text-ink">Chưa có gói trả góp phù hợp trên website</h2>
                <p class="mt-2 text-[15px] leading-relaxed text-ink-2">
                    {{ $product->name }} (giá {{ Money::format($price) }}) hiện chưa có gói trả góp áp dụng trực tuyến.
                    Để lại số điện thoại, nhân viên Toshiko sẽ gọi lại tư vấn hình thức trả góp phù hợp tại showroom.
                </p>
                <x-lead.callback-form :product="$product" source="installment" button="Tư vấn trả góp cho tôi" class="mt-5 max-w-xl" />
                <p class="mt-5">
                    <a href="{{ $product->url }}" class="inline-flex min-h-11 items-center font-semibold text-brand hover:underline">Quay lại {{ $product->name }}</a>
                </p>
            </div>
        @else
            <form
                method="post"
                action="{{ route('installment.store', $product, false) }}"
                class="mt-8 grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,26rem)] lg:items-start lg:gap-8"
                x-data="installmentCalculator(@js(['offers' => $offers, 'planId' => $current['id'] ?? null, 'percent' => $currentPercent]))"
            >
                @csrf

                {{-- Honeypot: must stay empty. --}}
                <div class="hidden" aria-hidden="true">
                    <label for="installment-website">Website</label>
                    <input type="text" name="website" id="installment-website" tabindex="-1" autocomplete="off">
                </div>

                <div class="grid gap-6">
                    {{-- Product --}}
                    <div class="flex items-center gap-4 rounded-lg border border-line bg-white p-4">
                        <x-img
                            :src="$product->primaryImagePath()"
                            :alt="$product->name"
                            :width="96"
                            :height="96"
                            class="size-20 shrink-0 rounded-sm object-contain sm:size-24"
                        />
                        <div class="min-w-0">
                            <a href="{{ $product->url }}" class="line-clamp-2 text-base font-semibold text-ink hover:text-brand">{{ $product->name }}</a>
                            <x-product.price :quote="$quote" size="md" discount class="mt-1" />
                        </div>
                    </div>

                    {{-- Step 1: plan --}}
                    <section class="rounded-lg border border-line bg-white p-5 sm:p-6" aria-labelledby="installment-plan-heading">
                        <h2 id="installment-plan-heading" class="flex items-center gap-3 text-xl font-bold text-ink">
                            <span class="{{ $step }}" aria-hidden="true">1</span>
                            Chọn gói trả góp
                        </h2>

                        {{-- Narrowing controls: only with JavaScript (without it every plan is listed below). --}}
                        @if (count($types) > 1)
                            <div class="mt-5" x-cloak>
                                <p class="text-sm font-semibold text-ink" id="installment-type-label">Hình thức</p>
                                <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="installment-type-label">
                                    @foreach ($types as $typeValue => $typeLabel)
                                        <button
                                            type="button"
                                            x-on:click="pickType(@js($typeValue))"
                                            x-bind:aria-pressed="type === @js($typeValue) ? 'true' : 'false'"
                                            x-bind:class="type === @js($typeValue) ? 'border-brand bg-brand text-white' : 'border-line-2 bg-white text-ink-2 hover:border-brand/60'"
                                            class="inline-flex min-h-11 items-center gap-2 rounded-sm border px-4 text-[15px] font-semibold transition-colors"
                                        >
                                            @if ($typeValue === InstallmentType::CreditCard->value)
                                                <x-ui.icon name="o-credit-card" class="size-5" />
                                            @else
                                                <x-ui.icon name="o-building-library" class="size-5" />
                                            @endif
                                            {{ $typeLabel }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div class="mt-5" x-cloak x-show="providers.length > 1">
                            <p class="text-sm font-semibold text-ink" id="installment-provider-label">Ngân hàng / đơn vị tài chính</p>
                            <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="installment-provider-label">
                                <template x-for="name in providers" x-bind:key="name">
                                    <button
                                        type="button"
                                        x-on:click="pickProvider(name)"
                                        x-bind:aria-pressed="provider === name ? 'true' : 'false'"
                                        x-bind:class="provider === name ? 'border-brand bg-lav text-brand' : 'border-line-2 bg-white text-ink-2 hover:border-brand/60'"
                                        class="inline-flex min-h-11 items-center rounded-sm border px-4 text-[15px] font-semibold transition-colors"
                                        x-text="name"
                                    ></button>
                                </template>
                            </div>
                        </div>

                        @foreach ($grouped as $typeValue => $providers)
                            @foreach ($providers as $providerName => $providerOffers)
                                <fieldset
                                    class="mt-5 min-w-0"
                                    x-show="type === @js($typeValue) && provider === @js($providerName)"
                                >
                                    <legend class="text-sm font-semibold text-ink">
                                        Kỳ hạn
                                        <span class="font-normal text-muted">
                                            · {{ $providerName }}
                                            @unless (str_contains(mb_strtolower($providerName), mb_strtolower($types[$typeValue] ?? '')))
                                                ({{ mb_strtolower($types[$typeValue] ?? '') }})
                                            @endunless
                                        </span>
                                    </legend>
                                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                        @foreach ($providerOffers as $offer)
                                            <label for="installment-plan-{{ $offer['id'] }}" class="{{ $chip }}">
                                                <span class="flex items-center gap-2">
                                                    <input
                                                        type="radio"
                                                        name="plan_id"
                                                        id="installment-plan-{{ $offer['id'] }}"
                                                        value="{{ $offer['id'] }}"
                                                        x-model.number="planId"
                                                        @checked(($current['id'] ?? null) === $offer['id'])
                                                        class="size-5 shrink-0 accent-brand"
                                                    >
                                                    <span class="font-semibold text-ink">{{ $offer['tenor'] }} tháng</span>
                                                </span>
                                                <span class="mt-1 block text-[13px] text-muted">
                                                    {{ $offer['zero_interest'] ? 'Lãi suất 0%' : 'Lãi '.$offer['interest_label'] }}
                                                </span>
                                                <span class="block text-[13px] font-semibold text-sale">
                                                    <span x-text="money(monthlyFor({{ $offer['id'] }}))">{{ Money::format($scheduleAt($offer, $currentPercent)['monthly']) }}</span>/tháng
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endforeach
                        @endforeach

                        @error('plan_id')
                            <p class="mt-3 text-[13px] font-medium text-sale" role="alert">{{ $message }}</p>
                        @enderror

                        <fieldset class="mt-6 min-w-0">
                            <legend class="text-sm font-semibold text-ink">Trả trước</legend>
                            <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                @foreach ($percents as $percent => $downAmount)
                                    <label for="installment-down-{{ $percent }}" class="{{ $chip }}" x-show="allows({{ $percent }})">
                                        <span class="flex items-center gap-2">
                                            <input
                                                type="radio"
                                                name="down_payment_percent"
                                                id="installment-down-{{ $percent }}"
                                                value="{{ $percent }}"
                                                x-model.number="percent"
                                                x-bind:disabled="! allows({{ $percent }})"
                                                @checked($currentPercent === $percent)
                                                class="size-5 shrink-0 accent-brand"
                                            >
                                            <span class="font-semibold text-ink">{{ $percent }}%</span>
                                        </span>
                                        <span class="mt-1 block text-[13px] text-muted">{{ $percent === 0 ? 'Không trả trước' : Money::format($downAmount) }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('down_payment_percent')
                                <p class="mt-3 text-[13px] font-medium text-sale" role="alert">{{ $message }}</p>
                            @enderror
                        </fieldset>
                    </section>

                    {{-- Step 2: contact --}}
                    <section class="rounded-lg border border-line bg-white p-5 sm:p-6" aria-labelledby="installment-contact-heading">
                        <h2 id="installment-contact-heading" class="flex items-center gap-3 text-xl font-bold text-ink">
                            <span class="{{ $step }}" aria-hidden="true">2</span>
                            Thông tin đăng ký
                        </h2>

                        <div class="mt-5 grid gap-4 sm:grid-cols-2">
                            <x-form.input name="name" label="Họ và tên" required autocomplete="name" maxlength="120" placeholder="Nguyễn Văn A" />
                            <x-form.input name="phone" label="Số điện thoại" type="tel" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="0981 580 000" />
                            <x-form.select
                                name="province_code"
                                label="Tỉnh / thành phố"
                                :options="$provinces"
                                placeholder="Chọn tỉnh / thành phố"
                                required
                                autocomplete="address-level1"
                                wrapper-class="sm:col-span-2"
                            />
                            <x-form.textarea
                                name="note"
                                label="Ghi chú"
                                rows="3"
                                maxlength="1000"
                                placeholder="Thời gian tiện nghe máy, thẻ ngân hàng bạn đang dùng…"
                                wrapper-class="sm:col-span-2"
                            />
                        </div>

                        <x-ui.button type="submit" variant="cta" size="xl" block class="mt-6 font-bold" icon="heroicon-o-paper-airplane">
                            Gửi đăng ký trả góp
                        </x-ui.button>
                        <p class="mt-3 text-center text-[13px] leading-snug text-muted">
                            Toshiko gọi lại trong giờ làm việc để xác nhận. Việc duyệt hồ sơ do ngân hàng hoặc công ty tài chính quyết định.
                        </p>
                    </section>
                </div>

                {{-- Schedule --}}
                <aside class="rounded-lg border border-brand/25 bg-lav p-5 sm:p-6 lg:sticky lg:top-4" aria-labelledby="installment-schedule-heading">
                    <h2 id="installment-schedule-heading" class="text-xl font-bold text-ink">Bảng tính trả góp</h2>
                    <p class="mt-1 text-sm text-ink-2">
                        <span x-text="plan ? plan.provider : ''">{{ $current['provider'] ?? '' }}</span>,
                        kỳ hạn <span x-text="plan ? plan.tenor : ''">{{ $current['tenor'] ?? '' }}</span> tháng
                    </p>

                    <div class="mt-4 rounded-md bg-white p-4 text-center" aria-live="polite" aria-atomic="true">
                        <p class="text-sm text-muted">Góp mỗi tháng</p>
                        <p class="font-display text-[2rem] font-bold leading-tight tracking-tight text-sale">
                            <span x-text="schedule ? money(schedule.monthly) : ''">{{ Money::format($currentSchedule['monthly'] ?? 0) }}</span>
                        </p>
                        <p class="text-sm text-ink-2">
                            trong <span x-text="plan ? plan.tenor : ''">{{ $current['tenor'] ?? '' }}</span> tháng
                        </p>
                    </div>

                    <dl class="mt-4 divide-y divide-brand/15 text-[15px]">
                        <div class="flex items-baseline justify-between gap-4 py-2.5">
                            <dt class="text-ink-2">Giá sản phẩm</dt>
                            <dd class="font-semibold text-ink">{{ Money::format($price) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 py-2.5">
                            <dt class="text-ink-2">
                                Trả trước
                                (<span x-text="schedule ? schedule.percent : ''">{{ $currentPercent }}</span>%)
                            </dt>
                            <dd class="font-semibold text-ink" x-text="schedule ? money(schedule.down) : ''">{{ Money::format($currentSchedule['down'] ?? 0) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 py-2.5">
                            <dt class="text-ink-2">Số tiền trả góp</dt>
                            <dd class="font-semibold text-ink" x-text="schedule ? money(schedule.financed) : ''">{{ Money::format($currentSchedule['financed'] ?? 0) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 py-2.5">
                            <dt class="text-ink-2">
                                Phí chuyển đổi
                                (<span x-text="plan ? plan.fee_label.toLowerCase() : ''">{{ mb_strtolower($current['fee_label'] ?? '') }}</span>)
                            </dt>
                            <dd class="font-semibold text-ink" x-text="schedule ? money(schedule.fee) : ''">{{ Money::format($currentSchedule['fee'] ?? 0) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 py-2.5">
                            <dt class="text-ink-2">
                                Lãi
                                (<span x-text="plan ? plan.interest_label : ''">{{ $current['interest_label'] ?? '' }}</span>)
                            </dt>
                            <dd class="font-semibold text-ink" x-text="schedule ? money(schedule.interest) : ''">{{ Money::format($currentSchedule['interest'] ?? 0) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 py-2.5">
                            <dt class="font-semibold text-ink">Tổng thanh toán</dt>
                            <dd class="text-lg font-bold text-ink" x-text="schedule ? money(schedule.total) : ''">{{ Money::format($currentSchedule['total'] ?? 0) }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 py-2.5">
                            <dt class="text-ink-2">Chênh lệch so với mua thẳng</dt>
                            <dd class="font-semibold text-ink" x-text="schedule ? money(schedule.difference) : ''">{{ Money::format($currentSchedule['difference'] ?? 0) }}</dd>
                        </div>
                    </dl>

                    <p class="mt-3 text-[13px] leading-snug text-muted">
                        Số liệu mang tính tham khảo. Số tiền góp mỗi tháng được làm tròn lên đến đồng, kỳ cuối có thể thấp hơn vài đồng;
                        mức phí và lãi chính thức theo thông báo của ngân hàng hoặc công ty tài chính khi duyệt hồ sơ.
                    </p>
                </aside>
            </form>

            {{-- Documents and process --}}
            <section class="mt-10 grid gap-6 lg:grid-cols-2" aria-labelledby="installment-documents-heading">
                <div class="rounded-lg border border-line bg-white p-5 sm:p-6">
                    <h2 id="installment-documents-heading" class="text-xl font-bold text-ink">Hồ sơ cần chuẩn bị</h2>

                    @if (isset($types[InstallmentType::CreditCard->value]))
                        <h3 class="mt-4 flex items-center gap-2 text-base font-semibold text-ink">
                            <x-ui.icon name="o-credit-card" class="size-5 text-brand" />
                            Trả góp qua thẻ tín dụng
                        </h3>
                        <p class="mt-1 text-[15px] leading-relaxed text-ink-2">
                            Chỉ cần thẻ tín dụng còn hiệu lực, đủ hạn mức cho số tiền trả góp và CMND/CCCD của chủ thẻ. Không cần chứng minh thu nhập.
                        </p>
                    @endif

                    @if (isset($types[InstallmentType::FinanceCompany->value]))
                        <h3 class="mt-4 flex items-center gap-2 text-base font-semibold text-ink">
                            <x-ui.icon name="o-building-library" class="size-5 text-brand" />
                            Trả góp qua công ty tài chính
                        </h3>
                        <p class="mt-1 text-[15px] leading-relaxed text-ink-2">Với sản phẩm giá {{ Money::format($price) }}, bạn cần:</p>
                        <ul class="mt-2 grid gap-1.5 text-[15px] text-ink-2">
                            @foreach ($documents as $document)
                                <li class="flex items-start gap-2">
                                    <x-ui.icon name="o-check" class="mt-0.5 size-5 shrink-0 text-ok" />
                                    <span>{{ $document }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="rounded-lg border border-line bg-white p-5 sm:p-6">
                    <h2 class="text-xl font-bold text-ink">Quy trình mua trả góp</h2>
                    <ol class="mt-4 grid gap-4 text-[15px] leading-relaxed text-ink-2">
                        <li class="flex items-start gap-3">
                            <span class="{{ $step }}" aria-hidden="true">1</span>
                            <span><strong class="font-semibold text-ink">Gửi đăng ký.</strong> Chọn gói, mức trả trước và để lại thông tin liên hệ trên trang này.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="{{ $step }}" aria-hidden="true">2</span>
                            <span><strong class="font-semibold text-ink">Toshiko gọi xác nhận.</strong> Nhân viên tư vấn hướng dẫn hồ sơ và chuyển đăng ký tới ngân hàng hoặc công ty tài chính.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="{{ $step }}" aria-hidden="true">3</span>
                            <span><strong class="font-semibold text-ink">Duyệt hồ sơ và giao hàng.</strong> Khi hồ sơ được duyệt, bạn thanh toán khoản trả trước (nếu có) và nhận hàng, lắp đặt tại nhà.</span>
                        </li>
                    </ol>
                    @if ($salesTel)
                        <p class="mt-5 text-[15px] text-ink-2">
                            Cần hỗ trợ ngay? Gọi
                            <a href="{{ $salesTel }}" class="font-semibold text-brand hover:underline">{{ $site['hotline_sales'] }}</a>.
                        </p>
                    @endif
                </div>
            </section>
        @endif
    </div>
</x-layouts.app>
