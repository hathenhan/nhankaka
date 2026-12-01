{{--
    Battery finder (/chon-pin-xe-nang). Filters are GET parameters: dien-ap, dung-luong, cong-nghe, xe.
    Data: App\Http\Controllers\B2b\BatteryFinderController (result from App\Services\B2b\BatteryFinder::search()).
--}}
@php
    use App\Services\B2b\BatteryFinder;
    use App\Support\Money;

    $filters = $result['filters'];
    $options = $result['options'];
    $items = $result['items'];
    $forklift = $result['forklift'];
    $tel = \App\View\Storefront::tel($site['hotline'] ?? null);
    $quoteUrl = fn (array $params = []) => '/bao-gia?'.http_build_query($params);
@endphp
<x-layouts.app :seo="$seo">
    <div class="on-dark bg-brand-dark text-white">
        <div class="site-container pb-7 pt-1 lg:pb-10">
            <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['Chọn pin xe nâng', null]]" class="[&_*]:text-white/70" />
            <p class="mt-3 text-xs font-bold uppercase tracking-[0.14em] text-cta">Pin lithium · Ắc quy · Bán và cho thuê</p>
            <h1 class="mt-2 max-w-3xl font-display text-white text-[1.75rem] font-bold leading-tight sm:text-4xl lg:text-[2.75rem]">Chọn pin xe nâng điện đúng điện áp, đúng dung lượng</h1>
            <p class="mt-3 max-w-2xl text-[15px] leading-relaxed text-white/80 sm:text-base">Chọn điện áp và dung lượng bạn cần, hoặc chọn model xe nâng đang dùng để xem pin tương thích kèm giá bán và giá thuê theo tháng.</p>
        </div>
    </div>

    <div class="site-container py-6 lg:py-9" x-data="batteryFinder">
        <form method="get" action="/chon-pin-xe-nang" id="battery-form" @submit="submit()" class="rounded-lg border border-line bg-white p-4 shadow-card sm:p-6" aria-labelledby="finder-title">
            <h2 id="finder-title" class="font-display text-xl font-bold text-ink sm:text-2xl">Tìm pin phù hợp</h2>
            <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <label for="f-xe" class="mb-1.5 block text-sm font-semibold text-ink">Model xe nâng</label>
                    <div class="relative">
                        <select name="xe" id="f-xe" @change="modelChanged($event)" class="block min-h-12 w-full appearance-none rounded-sm border border-line-2 bg-white py-2 pl-3.5 pr-10 text-[15px] text-ink hover:border-brand/60 focus-visible:border-brand">
                            <option value="">Tất cả / chưa chọn</option>
                            @foreach ($options['forklifts'] as $option)
                                <option value="{{ $option['slug'] }}" @selected($filters['xe'] === $option['slug'])>{{ $option['name'] }}</option>
                            @endforeach
                        </select>
                        <x-ui.icon name="o-chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-5 -translate-y-1/2 text-muted" />
                    </div>
                </div>
                <div>
                    <label for="f-dien-ap" class="mb-1.5 block text-sm font-semibold text-ink">Điện áp</label>
                    <div class="relative">
                        <select name="dien-ap" id="f-dien-ap" data-battery-filter class="block min-h-12 w-full appearance-none rounded-sm border border-line-2 bg-white py-2 pl-3.5 pr-10 text-[15px] text-ink hover:border-brand/60 focus-visible:border-brand">
                            <option value="">Mọi điện áp</option>
                            @foreach ($options['voltages'] as $volt)
                                <option value="{{ $volt }}" @selected($filters['dien-ap'] === (string) $volt)>{{ $volt }}V</option>
                            @endforeach
                        </select>
                        <x-ui.icon name="o-chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-5 -translate-y-1/2 text-muted" />
                    </div>
                </div>
                <div>
                    <label for="f-dung-luong" class="mb-1.5 block text-sm font-semibold text-ink">Dung lượng</label>
                    <div class="relative">
                        <select name="dung-luong" id="f-dung-luong" data-battery-filter class="block min-h-12 w-full appearance-none rounded-sm border border-line-2 bg-white py-2 pl-3.5 pr-10 text-[15px] text-ink hover:border-brand/60 focus-visible:border-brand">
                            <option value="">Mọi dung lượng</option>
                            @foreach ($options['capacities'] as $key => $label)
                                <option value="{{ $key }}" @selected($filters['dung-luong'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-ui.icon name="o-chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-5 -translate-y-1/2 text-muted" />
                    </div>
                </div>
                <div>
                    <label for="f-cong-nghe" class="mb-1.5 block text-sm font-semibold text-ink">Công nghệ</label>
                    <div class="relative">
                        <select name="cong-nghe" id="f-cong-nghe" data-battery-filter class="block min-h-12 w-full appearance-none rounded-sm border border-line-2 bg-white py-2 pl-3.5 pr-10 text-[15px] text-ink hover:border-brand/60 focus-visible:border-brand">
                            <option value="">Lithium hoặc axit-chì</option>
                            @foreach ($options['technologies'] as $key => $label)
                                <option value="{{ $key }}" @selected($filters['cong-nghe'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-ui.icon name="o-chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-5 -translate-y-1/2 text-muted" />
                    </div>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <x-ui.button type="submit" variant="cta" size="lg" class="font-bold" icon="heroicon-o-magnifying-glass">Xem pin phù hợp</x-ui.button>
                @if ($result['filtered'])
                    <a href="/chon-pin-xe-nang" class="inline-flex min-h-11 items-center rounded-sm px-3 text-[15px] font-semibold text-brand hover:bg-lav">Xóa bộ lọc</a>
                @endif
            </div>
        </form>

        <section class="mt-7" aria-labelledby="result-title" id="ket-qua">
            <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                <div>
                    <h2 id="result-title" class="font-display text-2xl font-bold text-ink sm:text-[1.75rem]">
                        @if ($forklift)
                            Pin tương thích với {{ $forklift['name'] }}
                        @elseif ($result['filtered'])
                            Pin phù hợp bộ lọc của bạn
                        @else
                            Pin xe nâng đang bán và cho thuê
                        @endif
                    </h2>
                    <p class="mt-1 text-[15px] text-muted">{{ $items->count() }} sản phẩm</p>
                </div>
                <a href="{{ $quoteUrl(['need' => 'battery_buy', 'category' => 'pin-xe-nang']) }}" class="text-[15px] font-semibold text-brand hover:underline">Không thấy loại cần tìm? Gửi yêu cầu báo giá</a>
            </div>

            @if ($items->isEmpty())
                <x-ui.empty-state title="Chưa có pin khớp bộ lọc này" icon="heroicon-o-battery-50" class="mt-5">
                    Mỗi xe nâng có thể cần pin đặt riêng theo kích thước khoang. Gửi model xe và nhu cầu, Toshiko tư vấn và báo giá pin phù hợp trong ngày làm việc.
                    <x-slot:action>
                        <x-ui.button :href="$quoteUrl(['need' => 'battery_buy', 'category' => 'pin-xe-nang'])" variant="cta" size="lg" class="font-bold">Nhận báo giá pin</x-ui.button>
                    </x-slot:action>
                </x-ui.empty-state>
            @else
                <ul class="mt-5 grid gap-4 lg:grid-cols-2">
                    @foreach ($items as $item)
                        @php
                            $product = $item['product'];
                            $plan = $product->minRentalPlan;
                            $forklifts = $item['forklifts'];
                        @endphp
                        <li class="flex gap-4 rounded-md border border-line bg-white p-3.5 transition-shadow hover:shadow-card sm:p-4">
                            <a href="{{ $product->url }}" class="block size-24 shrink-0 overflow-hidden rounded-sm bg-lav sm:size-32" tabindex="-1" aria-hidden="true">
                                <x-img :src="$product->primaryImagePath()" :alt="$product->name" width="240" height="240" sizes="128px" class="size-full object-contain" />
                            </a>
                            <div class="flex min-w-0 flex-1 flex-col">
                                <div class="flex flex-wrap gap-1.5">
                                    <x-ui.badge tone="brand">{{ $item['voltage'] }}V</x-ui.badge>
                                    <x-ui.badge tone="lav">{{ $item['capacity'] }} Ah</x-ui.badge>
                                    <x-ui.badge tone="{{ $item['technology'] === 'lithium' ? 'ok' : 'neutral' }}">{{ $item['technology'] === 'lithium' ? 'Lithium' : 'Axit-chì' }}</x-ui.badge>
                                </div>
                                <h3 class="mt-1.5 text-[15px] font-bold leading-snug text-ink sm:text-base"><a href="{{ $product->url }}" class="hover:text-brand">{{ $product->name }}</a></h3>
                                <p class="mt-1 text-sm text-muted">
                                    @if ($item['energy']) {{ $item['energy'] }} @endif
                                    @if ($item['cycles']) · {{ $item['cycles'] }} chu kỳ @endif
                                    @if ($item['charge']) · sạc {{ $item['charge'] }} @endif
                                </p>
                                @if ($forklifts !== [])
                                    <p class="mt-1 text-sm text-ink-2"><span class="font-semibold">Phù hợp xe:</span> {{ collect($forklifts)->take(2)->pluck('name')->implode('; ') }}@if (count($forklifts) > 2) và {{ count($forklifts) - 2 }} model khác @endif</p>
                                @endif
                                <div class="mt-auto flex flex-wrap items-end justify-between gap-x-4 gap-y-2 pt-2.5">
                                    <div>
                                        @if ($product->price_on_request || ! $product->allows_sale)
                                            <p class="font-display text-lg font-bold text-ink">Liên hệ báo giá</p>
                                        @else
                                            <p class="font-display text-lg font-bold text-sale">{{ Money::format($product->price) }}</p>
                                        @endif
                                        @if ($plan)
                                            <p class="text-sm font-semibold text-brand">Thuê từ {{ Money::format($plan->price_per_unit) }}/{{ $plan->unit->unitLabel() }}</p>
                                        @endif
                                    </div>
                                    <x-ui.button :href="$quoteUrl(['product' => $product->slug, 'need' => 'battery_buy'])" variant="outline" size="sm">Yêu cầu báo giá</x-ui.button>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="mt-10 grid gap-5 lg:grid-cols-3" aria-labelledby="explainer-title">
            <h2 id="explainer-title" class="font-display text-2xl font-bold text-ink lg:col-span-3 sm:text-[1.75rem]">Chọn pin xe nâng: 3 điều cần khớp</h2>
            @foreach ([
                ['heroicon-o-bolt', 'Điện áp phải khớp', 'Xe 24V dùng pin 24V, xe 48V dùng pin 48V. Sai điện áp có thể cháy bộ điều khiển. Đây là điều kiện bắt buộc, kiểm tra trên tem xe hoặc tem pin cũ.'],
                ['heroicon-o-clock', 'Dung lượng theo ca làm việc', 'Dung lượng Ah quyết định xe chạy được bao lâu. Ca 8 giờ liên tục cần pin lớn hơn ca ngắt quãng. Pin lithium sạc nhanh giữa ca nên thường chọn được dung lượng gọn hơn.'],
                ['heroicon-o-puzzle-piece', 'Bộ sạc đi cùng pin', 'Bộ sạc phải đúng điện áp, dòng sạc và công nghệ pin. Dùng sai bộ sạc làm giảm tuổi thọ pin. Toshiko chọn sạc tương thích và có gói thuê trọn bộ pin và sạc.'],
            ] as [$icon, $head, $text])
                <div class="rounded-md border border-line bg-white p-5">
                    <span class="grid size-11 place-items-center rounded-full bg-lav text-brand">{!! \App\View\Storefront::icon($icon, 'size-6') !!}</span>
                    <h3 class="mt-3 font-display text-lg font-bold text-ink">{{ $head }}</h3>
                    <p class="mt-1.5 text-[15px] leading-relaxed text-ink-2">{{ $text }}</p>
                </div>
            @endforeach
        </section>

        <section class="on-dark mt-10 rounded-lg bg-brand p-6 text-white sm:p-8" aria-labelledby="cta-title">
            <div class="grid gap-5 md:grid-cols-[1fr_auto] md:items-center">
                <div>
                    <h2 id="cta-title" class="font-display text-2xl font-bold text-white">Chưa chắc chọn loại nào? Để Toshiko tư vấn</h2>
                    <p class="mt-1.5 max-w-2xl text-[15px] text-white/85">Gửi model xe và ca làm việc, chuyên viên đề xuất pin, bộ sạc và phương án thuê hoặc mua tối ưu chi phí.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <x-ui.button :href="$quoteUrl(['need' => 'battery_buy', 'category' => 'pin-xe-nang'])" variant="cta" size="lg" class="font-bold">Nhận báo giá pin</x-ui.button>
                    <a href="{{ $quoteUrl(['need' => 'battery_rent', 'category' => 'thue-pin-xe-nang']) }}" class="inline-flex min-h-13 items-center justify-center rounded-md border border-white/40 px-6 text-base font-semibold text-white hover:bg-white/10">Thuê pin xe nâng</a>
                </div>
            </div>
        </section>

        <section class="mt-10" aria-labelledby="battery-faq">
            <x-ui.section-heading id="battery-faq" title="Câu hỏi thường gặp khi chọn pin xe nâng" />
            <x-ui.faq :items="$faqs" class="mt-5 max-w-4xl" />
        </section>
    </div>
</x-layouts.app>
