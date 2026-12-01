{{--
    Rental landing of a root category (/{rental_slug}): rentable products only, cheapest plan first.
    Data: App\Http\Controllers\Catalog\CategoryController::show() in rental mode.
--}}
@php
    use App\Support\Money;
    use App\View\Storefront;

    $name = $category->rental_name ?: App\Support\Seo\TitleText::rental($category->name);
    $hasFacets = $facets['groups'] !== [] || $facets['brands'] !== [] || $facets['prices'] !== [];
    $plain = $filters->page === 1 && ! $filters->isFiltered() && $filters->isDefaultSort();
    $quoteUrl = '/bao-gia?need=rent&category='.$category->slug;
    $tel = Storefront::tel($hotline);

    // Truthful figures from the plans of the products on this page.
    $plans = $products->getCollection()->flatMap(fn ($product) => $product->activeRentalPlans);
    $deposits = $plans->pluck('deposit_amount')->filter(fn ($amount) => $amount > 0);
    $units = $plans->map(fn ($plan) => $plan->unit->unitLabel())->unique()->values();

    $steps = [
        ['Gửi yêu cầu', 'Chọn thiết bị trên website, gửi yêu cầu báo giá hoặc gọi hotline. Chuyên viên liên hệ lại trong giờ làm việc.', 'heroicon-o-chat-bubble-left-right'],
        ['Khảo sát & báo giá', 'Tư vấn đúng nhu cầu tải trọng, công suất, thời gian thuê; báo giá rõ ràng gồm phí thuê, tiền cọc và phí giao nhận.', 'heroicon-o-clipboard-document-check'],
        ['Ký hợp đồng & đặt cọc', 'Ký hợp đồng thuê, đặt cọc theo chính sách. Doanh nghiệp được xuất hóa đơn VAT.', 'heroicon-o-document-text'],
        ['Giao lắp tận nơi', 'Giao thiết bị đến kho, xưởng hoặc cửa hàng, lắp đặt, chạy thử và hướng dẫn vận hành an toàn.', 'heroicon-o-truck'],
        ['Bảo trì & gia hạn', 'Bảo trì định kỳ trong suốt thời gian thuê. Hết hạn có thể gia hạn, đổi model hoặc trả thiết bị và nhận lại cọc.', 'heroicon-o-arrow-path'],
    ];

    $included = [
        ['Bảo trì định kỳ', 'Kỹ thuật viên kiểm tra, bảo dưỡng theo lịch, không tính thêm phí.', 'heroicon-o-wrench-screwdriver'],
        ['Giao nhận tận nơi', 'Vận chuyển, lắp đặt và thu hồi tận địa điểm của bạn.', 'heroicon-o-truck'],
        ['Thay thế khi hỏng', 'Thiết bị gặp sự cố được sửa chữa hoặc đổi máy tương đương để không gián đoạn công việc.', 'heroicon-o-arrows-right-left'],
        ['Hỗ trợ vận hành', 'Hướng dẫn sử dụng an toàn cho nhân viên khi bàn giao.', 'heroicon-o-academic-cap'],
    ];
@endphp

<x-layouts.app :seo="$seo">
    <div class="on-dark relative overflow-hidden bg-brand-dark text-white">
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(90%_120%_at_100%_0%,rgb(76_42_146/0.9),transparent_60%)]" aria-hidden="true"></div>
        <div class="site-container relative pb-8 pt-1 lg:pb-12">
            <x-ui.breadcrumb :items="$breadcrumb" class="[&_a]:text-cta [&_a:hover]:text-white [&_span]:text-white/70" />
            <div class="mt-3 grid gap-6 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
                <div class="max-w-3xl">
                    <p class="mb-2 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-bold uppercase tracking-[0.14em] text-cta">
                        <x-ui.icon name="o-arrow-path-rounded-square" class="size-4" /> Dịch vụ cho thuê
                    </p>
                    <h1 class="font-display text-[1.75rem] font-bold leading-tight text-white sm:text-4xl lg:text-[2.75rem]">
                        {{ $name }}
                        @if ($filters->page > 1)
                            <span class="text-lg font-semibold text-white/70 sm:text-xl">– Trang {{ $filters->page }}</span>
                        @endif
                    </h1>
                    @if (filled($category->rental_short_description))
                        <p class="mt-3 text-[15px] leading-relaxed text-white/85 sm:text-base">{{ $category->rental_short_description }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-3">
                    <x-ui.button :href="$quoteUrl" variant="cta" size="lg" icon="heroicon-o-document-text">Nhận báo giá thuê</x-ui.button>
                    @if ($tel)
                        <a href="{{ $tel }}" class="inline-flex min-h-[52px] items-center gap-2 rounded-sm border border-white/40 px-5 text-base font-semibold text-white transition-colors hover:bg-white/10"><x-ui.icon name="o-phone" class="size-5" />{{ $hotline }}</a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div id="san-pham" class="site-container scroll-mt-4 py-6 lg:py-8">
        <h2 class="mb-4 font-display text-2xl font-bold text-ink sm:text-[2rem]">Thiết bị cho thuê</h2>
        <div @class(['lg:grid lg:grid-cols-[16.5rem_minmax(0,1fr)] lg:gap-7' => $hasFacets])>
            @include('catalog.partials.listing.filters', ['total' => $products->total()])

            <div class="min-w-0 space-y-4">
                @include('catalog.partials.listing.toolbar', ['withFilterButton' => $hasFacets])
                @include('catalog.partials.listing.chips')
                @include('catalog.partials.listing.results', [
                    'mode' => 'rental',
                    'cols' => $hasFacets ? 3 : 4,
                    'eager' => 2,
                    'emptyTitle' => $filters->isFiltered() ? null : 'Danh sách thiết bị cho thuê đang cập nhật',
                    'emptyText' => $filters->isFiltered() ? null : 'Gửi yêu cầu, Toshiko báo giá thuê theo đúng nhu cầu của bạn trong ngày.',
                ])
            </div>
        </div>
    </div>

    <section class="bg-ground py-10 lg:py-14" aria-labelledby="rental-steps-title">
        <div class="site-container">
            <x-ui.section-heading title="Quy trình thuê" subtitle="Năm bước đơn giản, minh bạch từ lúc báo giá đến khi trả thiết bị." align="center" id="rental-steps-title" />
            <ol class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                @foreach ($steps as $index => [$title, $text, $icon])
                    <li class="relative rounded-md border border-line bg-white p-5">
                        <span class="absolute right-4 top-3 font-display text-4xl font-bold text-lav" aria-hidden="true">{{ $index + 1 }}</span>
                        <span class="grid size-11 place-items-center rounded-full bg-lav text-brand">{{ Storefront::icon($icon, 'size-6') }}</span>
                        <h3 class="mt-3 font-sans text-base font-bold text-ink">{{ $index + 1 }}. {{ $title }}</h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-ink-2">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="site-container py-10 lg:py-14" aria-labelledby="rental-included-title">
        <div class="grid gap-8 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] lg:gap-10">
            <div>
                <h2 id="rental-included-title" class="font-display text-2xl font-bold text-ink sm:text-[2rem]">Giá thuê đã bao gồm</h2>
                <ul class="mt-5 grid gap-4 sm:grid-cols-2">
                    @foreach ($included as [$title, $text, $icon])
                        <li class="flex gap-3 rounded-md border border-line bg-white p-4">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-ok-soft text-ok">{{ Storefront::icon($icon, 'size-5') }}</span>
                            <div>
                                <h3 class="font-sans text-[15px] font-bold text-ink">{{ $title }}</h3>
                                <p class="mt-0.5 text-sm text-ink-2">{{ $text }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>

            <aside class="rounded-lg border border-line bg-lav p-5 sm:p-6" aria-labelledby="rental-contract-title">
                <h2 id="rental-contract-title" class="flex items-center gap-2 font-display text-xl font-bold text-ink">
                    <x-ui.icon name="o-shield-check" class="size-6 text-brand" /> Đặt cọc &amp; hợp đồng
                </h2>
                <dl class="mt-4 space-y-3 text-[15px]">
                    @if ($units->isNotEmpty())
                        <div class="flex justify-between gap-4 border-b border-line pb-3">
                            <dt class="text-ink-2">Hình thức thuê</dt>
                            <dd class="text-right font-semibold text-ink">Theo {{ $units->implode(', ') }}</dd>
                        </div>
                    @endif
                    @if ($deposits->isNotEmpty())
                        <div class="flex justify-between gap-4 border-b border-line pb-3">
                            <dt class="text-ink-2">Tiền cọc mỗi thiết bị</dt>
                            <dd class="text-right font-semibold text-ink">
                                @if ($deposits->min() === $deposits->max())
                                    {{ Money::format($deposits->min()) }}
                                @else
                                    {{ Money::short($deposits->min()) }} – {{ Money::short($deposits->max()) }}
                                @endif
                            </dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-4 border-b border-line pb-3">
                        <dt class="text-ink-2">Hoàn cọc</dt>
                        <dd class="text-right font-semibold text-ink">Khi trả thiết bị đúng hiện trạng</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-2">Hóa đơn</dt>
                        <dd class="text-right font-semibold text-ink">Xuất VAT cho doanh nghiệp</dd>
                    </div>
                </dl>
                <a href="/chinh-sach-cho-thue" class="mt-5 inline-flex min-h-11 items-center gap-1 text-[15px] font-semibold text-brand hover:text-ink">
                    Xem chính sách cho thuê <x-ui.icon name="o-arrow-right" class="size-4" />
                </a>
            </aside>
        </div>
    </section>

    @if ($faqs !== [])
        <section class="site-container pb-10 lg:pb-14" aria-labelledby="rental-faq-title">
            <div class="mx-auto max-w-4xl">
                <h2 id="rental-faq-title" class="mb-4 font-display text-2xl font-bold text-ink sm:text-[2rem]">Câu hỏi thường gặp khi {{ mb_strtolower($name) }}</h2>
                <x-ui.faq :items="$faqs" />
            </div>
        </section>
    @endif

    <section class="site-container pb-10 lg:pb-14" aria-labelledby="rental-final-cta">
        <div class="on-dark flex flex-col gap-5 rounded-lg bg-brand p-6 text-white sm:p-8 md:flex-row md:items-center md:justify-between">
            <div>
                <h2 id="rental-final-cta" class="font-display text-2xl font-bold text-white">Nhận báo giá {{ mb_strtolower($name) }} trong ngày</h2>
                <p class="mt-1 text-white/85">Cho Toshiko biết thiết bị, số lượng và thời gian thuê, chúng tôi gửi báo giá chi tiết kèm hợp đồng mẫu.</p>
            </div>
            <div class="flex shrink-0 flex-wrap gap-3">
                <x-ui.button :href="$quoteUrl" variant="cta" size="lg" icon="heroicon-o-document-text">Yêu cầu báo giá</x-ui.button>
                @if ($tel)
                    <a href="{{ $tel }}" class="inline-flex min-h-[52px] items-center gap-2 rounded-sm border border-white/40 px-5 text-base font-semibold text-white transition-colors hover:bg-white/10"><x-ui.icon name="o-phone" class="size-5" />Gọi {{ $hotline }}</a>
                @endif
            </div>
        </div>
        <p class="mt-4 text-center text-sm text-muted">
            Muốn mua đứt? Xem <a href="{{ $category->url }}" class="font-semibold text-brand hover:underline">{{ mb_strtolower($category->name) }} giá bán</a>.
        </p>
    </section>

    @if ($plain)
        @include('catalog.partials.listing.seo-content', ['html' => $category->rental_content, 'title' => 'Tìm hiểu về '.mb_strtolower($name)])
    @endif
</x-layouts.app>
