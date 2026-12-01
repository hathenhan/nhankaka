{{--
    Sale listing of a root or child category (/{root}, /{root}/{child}).
    Data: App\Http\Controllers\Catalog\CategoryController::show().
--}}
@php
    use App\Support\Money;

    $isRoot = $category->isRoot();
    $plain = $filters->page === 1 && ! $filters->isFiltered() && $filters->isDefaultSort();
    $hasFacets = $facets['groups'] !== [] || $facets['brands'] !== [] || $facets['prices'] !== [];
    $intro = $category->short_description;
@endphp

<x-layouts.app :seo="$seo">
    <div class="border-b border-line bg-white">
        <div class="site-container pb-5 pt-1 lg:pb-7">
            <x-ui.breadcrumb :items="$breadcrumb" />
            <h1 class="mt-2 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl lg:text-[2.75rem]">
                {{ $category->name }}
                @if ($filters->page > 1)
                    <span class="text-lg font-semibold text-muted sm:text-xl">– Trang {{ $filters->page }}</span>
                @endif
            </h1>
            @if (filled($intro))
                <p class="mt-3 max-w-4xl text-[15px] leading-relaxed text-ink-2 sm:text-base">{{ $intro }}</p>
            @endif

            @if ($children->isNotEmpty())
                <nav aria-label="Danh mục con" class="no-scrollbar -mx-(--gutter) mt-4 overflow-x-auto px-(--gutter)">
                    <ul class="flex gap-2 whitespace-nowrap">
                        <li>
                            <a href="{{ $root->url }}" @class([
                                'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold transition-colors',
                                'border-brand bg-brand text-white' => $isRoot,
                                'border-line-2 bg-white text-ink hover:border-brand hover:text-brand' => ! $isRoot,
                            ]) @if ($isRoot) aria-current="page" @endif>Tất cả {{ mb_strtolower($root->name) }}</a>
                        </li>
                        @foreach ($children as $child)
                            @php $current = $child->is($category); @endphp
                            <li>
                                <a href="{{ $child->url }}" @class([
                                    'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold transition-colors',
                                    'border-brand bg-brand text-white' => $current,
                                    'border-line-2 bg-white text-ink hover:border-brand hover:text-brand' => ! $current,
                                ]) @if ($current) aria-current="page" @endif>{{ $child->name }}</a>
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </div>
    </div>

    @if ($hotSale->isNotEmpty())
        <section class="site-container pt-6 lg:pt-8" aria-labelledby="hot-sale-title">
            <div class="on-dark rounded-lg bg-brand bg-[radial-gradient(120%_140%_at_100%_0%,rgb(255_198_41/0.18),transparent_55%)] p-4 sm:p-6 lg:p-7">
                <div class="mb-4 flex flex-wrap items-baseline gap-x-4 gap-y-1 lg:mb-5">
                    <h2 id="hot-sale-title" class="font-display text-[1.75rem] font-bold italic leading-none text-white sm:text-4xl">Hot Sale</h2>
                    <p class="text-[15px] font-semibold text-cta">{{ $category->name }} đang giảm giá mạnh</p>
                </div>
                @include('catalog.partials.listing.rail', ['products' => $hotSale, 'eager' => 2])
            </div>
        </section>
    @endif

    <div id="san-pham" class="site-container scroll-mt-4 py-6 lg:py-8">
        <h2 class="sr-only">Danh sách sản phẩm {{ $category->name }}</h2>
        <div @class(['lg:grid lg:grid-cols-[16.5rem_minmax(0,1fr)] lg:gap-7' => $hasFacets])>
            @include('catalog.partials.listing.filters', ['total' => $products->total()])

            <div class="min-w-0 space-y-4">
                @include('catalog.partials.listing.toolbar', ['withFilterButton' => $hasFacets])
                @include('catalog.partials.listing.chips')
                @include('catalog.partials.listing.results', [
                    'mode' => 'sale',
                    'cols' => $hasFacets ? 3 : 4,
                    'eager' => $hotSale->isNotEmpty() ? 0 : 2,
                ])
            </div>
        </div>
    </div>

    @if ($root->has_rental)
        <section class="site-container pb-8 lg:pb-10" aria-labelledby="rental-cta-title">
            <div class="flex flex-col gap-5 rounded-lg border border-line bg-lav p-5 sm:p-7 md:flex-row md:items-center md:justify-between">
                <div class="flex items-start gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-full bg-white text-brand shadow-card">
                        <x-ui.icon name="o-arrow-path-rounded-square" class="size-6" />
                    </span>
                    <div>
                        <h2 id="rental-cta-title" class="font-display text-xl font-bold text-ink sm:text-2xl">Cần dùng ngắn hạn? {{ $root->rental_name ?: App\Support\Seo\TitleText::rental($root->name) }}</h2>
                        <p class="mt-1 text-[15px] text-ink-2">Thuê theo ngày, tuần hoặc tháng, giao tận nơi, bảo trì trong suốt thời gian thuê. Doanh nghiệp cần số lượng lớn nhận báo giá riêng.</p>
                    </div>
                </div>
                <div class="flex shrink-0 flex-wrap gap-3">
                    <x-ui.button :href="$root->rental_url" variant="primary" icon="heroicon-o-arrow-right">Xem gói thuê</x-ui.button>
                    <x-ui.button :href="'/bao-gia?need=buy&category='.$root->slug" variant="outline" icon="heroicon-o-document-text">Yêu cầu báo giá</x-ui.button>
                </div>
            </div>
        </section>
    @endif

    @if ($faqs !== [])
        <section class="site-container pb-8 lg:pb-10" aria-labelledby="category-faq-title">
            <div class="mx-auto max-w-4xl">
                <h2 id="category-faq-title" class="mb-4 font-display text-2xl font-bold text-ink sm:text-[2rem]">Câu hỏi thường gặp về {{ mb_strtolower($category->name) }}</h2>
                <x-ui.faq :items="$faqs" />
            </div>
        </section>
    @endif

    @if ($plain)
        @include('catalog.partials.listing.seo-content', ['html' => $category->content, 'title' => 'Tìm hiểu về '.mb_strtolower($category->name)])
    @endif
</x-layouts.app>
