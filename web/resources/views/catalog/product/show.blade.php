{{--
    Product page, sale and rental mode (App\Http\Controllers\Catalog\ProductController::show()).

    Variables:
      $page  App\Services\Catalog\ProductPageData   everything the page shows (relations already loaded)
      $seo   App\Support\Seo\SeoData                built by App\Services\Catalog\ProductPage

    The page is page-cached: nothing visitor-specific is rendered. The view beacon, `view_item`
    tracking, the recently-viewed rail, the cart badge and the compare state run in
    resources/js/modules/catalog-product.js.
--}}
@php
    use App\Support\Money;

    $product = $page->product;
    $rental = $page->rentalFirst;
    $hasSpecs = $page->specCount > 0;
    $hasFeatures = filled($product->description) || collect((array) $product->highlights)->filter()->isNotEmpty();
    $tabs = array_filter([
        'tinh-nang' => $hasFeatures ? 'Tính năng' : null,
        'thong-so' => $hasSpecs ? 'Thông số' : null,
        'dieu-kien-thue' => $rental ? 'Điều kiện thuê' : null,
        'cau-hoi-thuong-gap' => $page->faqs !== [] ? 'Câu hỏi thường gặp' : null,
        'danh-gia' => 'Đánh giá ('.$page->reviewTotal.')',
        'hoi-dap' => 'Hỏi đáp',
    ]);
    $primaryImage = $page->images[0]['path'] ?? null;
    $priceText = $rental
        ? ($product->minRentalPlan ? 'Thuê từ '.Money::format($product->minRentalPlan->price_per_unit).'/'.$product->minRentalPlan->unit->unitLabel() : 'Liên hệ báo giá thuê')
        : ($page->quote->onRequest || $page->quote->price <= 0 ? 'Liên hệ báo giá' : Money::format($page->quote->price));
    $config = [
        'id' => $product->getKey(),
        'name' => $product->name,
        'url' => $page->canonical(),
        'image' => $product->imageUrl(240),
        'priceText' => $priceText,
        'viewUrl' => route('products.view', $product, false),
        'item' => $page->tracking,
        'value' => $page->quote->onRequest ? null : $page->quote->price,
    ];
@endphp

<x-layouts.app :seo="$seo">
    <div x-data="productPage(@js($config))" class="pb-10 lg:pb-16" data-product-page>
        <div class="site-container">
            <x-ui.breadcrumb :items="$page->breadcrumb" class="pt-2" />
        </div>

        {{-- Above the fold: gallery + buy box --}}
        <section class="site-container mt-1 grid gap-6 lg:mt-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,452px)] lg:gap-10 xl:grid-cols-[minmax(0,1fr)_minmax(0,500px)] xl:gap-14" aria-label="Thông tin mua hàng">
            <div class="min-w-0">
                @include('catalog.product.partials.gallery')
                @include('catalog.product.partials.commitments', ['class' => 'mt-5 hidden lg:grid'])
            </div>

            <div class="min-w-0">
                @include('catalog.product.partials.summary')

                @if ($rental)
                    @include('catalog.product.partials.rental-box')
                @else
                    @include('catalog.product.partials.buy-box')
                @endif

                @include('catalog.product.partials.contact-box')
                @include('catalog.product.partials.commitments', ['class' => 'mt-5 grid lg:hidden'])
            </div>
        </section>

        @if ($page->compatible->isNotEmpty())
            <section class="site-container mt-10 lg:mt-14" aria-labelledby="tuong-thich-title">
                @include('catalog.product.partials.rail', [
                    'id' => 'tuong-thich',
                    'title' => $page->compatibleTitle,
                    'subtitle' => 'Đã được kiểm tra lắp đặt và vận hành cùng '.$product->name.'.',
                    'products' => $page->compatible,
                    'mode' => 'sale',
                ])
            </section>
        @endif

        {{-- Section tabs --}}
        <nav
            x-data="productTabs"
            class="sticky top-0 z-30 mt-10 border-y border-line bg-white/95 backdrop-blur supports-[backdrop-filter]:bg-white/85 lg:mt-14"
            aria-label="Nội dung sản phẩm"
        >
            <div class="site-container">
                <ul class="no-scrollbar -mx-(--gutter) flex gap-1 overflow-x-auto px-(--gutter) sm:gap-2">
                    @foreach ($tabs as $anchor => $label)
                        <li class="shrink-0">
                            <a
                                href="#{{ $anchor }}"
                                data-tab="{{ $anchor }}"
                                x-on:click="go($event, @js($anchor))"
                                x-bind:aria-current="active === @js($anchor) ? 'true' : null"
                                class="relative inline-flex min-h-13 items-center whitespace-nowrap px-3 text-[15px] font-semibold text-muted transition-colors after:absolute after:inset-x-3 after:bottom-0 after:h-0.5 after:rounded-full after:bg-brand after:opacity-0 after:transition-opacity hover:text-brand aria-[current=true]:text-brand aria-[current=true]:after:opacity-100"
                            >{{ $label }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </nav>

        <div class="site-container mt-8 grid gap-10 lg:mt-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,452px)] lg:gap-10 xl:grid-cols-[minmax(0,1fr)_minmax(0,500px)] xl:gap-14">
            <div class="min-w-0">
                @if ($hasFeatures)
                    @include('catalog.product.partials.description')
                @endif

                @if ($rental)
                    @include('catalog.product.partials.rental-terms')
                @endif
            </div>

            <aside class="min-w-0 space-y-10">
                @include('catalog.product.partials.features')
                @if ($hasSpecs)
                    @include('catalog.product.partials.specs')
                @endif
            </aside>
        </div>

        @if ($page->faqs !== [])
            <section id="cau-hoi-thuong-gap" class="mt-12 scroll-mt-20 bg-lav/60 py-10 lg:mt-16 lg:py-14" aria-labelledby="faq-title">
                <div class="site-container">
                    <h2 id="faq-title" class="text-2xl sm:text-[2rem]">Câu hỏi thường gặp</h2>
                    <x-ui.faq :items="$page->faqs" class="mt-6" />
                </div>
            </section>
        @endif

        @include('catalog.product.partials.reviews')
        @include('catalog.product.partials.questions')

        @if ($page->related->isNotEmpty())
            <section class="site-container mt-12 lg:mt-16" aria-labelledby="tuong-tu-title">
                @include('catalog.product.partials.rail', [
                    'id' => 'tuong-tu',
                    'title' => $rental ? 'Thiết bị cho thuê khác' : 'Sản phẩm tương tự',
                    'subtitle' => null,
                    'products' => $page->related,
                    'mode' => $rental ? 'rental' : 'sale',
                ])
            </section>
        @endif

        @include('catalog.product.partials.recently-viewed')
    </div>

    @include('catalog.product.partials.sticky-bar')

    @push('modals')
        @include('catalog.product.partials.review-modal')
        @include('catalog.product.partials.lightbox')
    @endpush
</x-layouts.app>
