{{--
    Search results (/search?q=), noindex. Data: App\Http\Controllers\Catalog\SearchController::index().
--}}
@php
    use App\View\Storefront;

    $tel = Storefront::tel($hotline);
@endphp

<x-layouts.app :seo="$seo">
    <div class="border-b border-line bg-white">
        <div class="site-container pb-5 pt-1 lg:pb-7">
            <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['Tìm kiếm', null]]" />
            <h1 class="mt-2 font-display text-[1.6rem] font-bold leading-tight text-ink sm:text-4xl">
                @if ($term !== '')
                    Kết quả tìm kiếm “{{ $term }}”
                @else
                    Tìm kiếm sản phẩm
                @endif
            </h1>

            <form action="/search" method="get" role="search" class="mt-4 flex max-w-2xl gap-2">
                <label for="search-page-q" class="sr-only">Từ khóa tìm kiếm</label>
                <input
                    id="search-page-q"
                    type="search"
                    name="q"
                    value="{{ $term }}"
                    maxlength="80"
                    placeholder="Nhập tên sản phẩm, mã model…"
                    enterkeyhint="search"
                    class="h-12 min-w-0 flex-1 rounded-sm border border-line-2 bg-white px-4 text-[15px] text-ink placeholder:text-muted focus-visible:border-brand"
                >
                <x-ui.button type="submit" variant="primary" icon="heroicon-o-magnifying-glass">Tìm</x-ui.button>
            </form>

            @if ($categories->isNotEmpty())
                <nav aria-label="Danh mục phù hợp" class="no-scrollbar -mx-(--gutter) mt-4 overflow-x-auto px-(--gutter)">
                    <p class="mb-2 text-sm font-semibold text-muted">Danh mục phù hợp</p>
                    <ul class="flex gap-2 whitespace-nowrap">
                        @foreach ($categories as $category)
                            <li>
                                <a href="{{ $category->url }}" class="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-brand/30 bg-lav px-4 text-sm font-semibold text-ink hover:border-brand hover:text-brand">
                                    <x-ui.icon name="o-squares-2x2" class="size-4 text-brand" />
                                    {{ $category->name }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </div>
    </div>

    <div id="san-pham" class="site-container scroll-mt-4 space-y-4 py-6 lg:py-8">
        @if ($products->total() > 0)
            <h2 class="sr-only">Sản phẩm phù hợp</h2>
            @include('catalog.partials.listing.toolbar', ['withFilterButton' => false, 'baseUrl' => '/search', 'extraQuery' => ['q' => $term]])
            @include('catalog.partials.listing.results', ['mode' => 'sale', 'cols' => 4, 'eager' => 4, 'baseUrl' => '/search'])
        @else
            <x-ui.empty-state :title="$term === '' ? 'Bạn muốn tìm sản phẩm nào?' : 'Không tìm thấy sản phẩm phù hợp với “'.$term.'”'" icon="heroicon-o-magnifying-glass">
                @if ($term !== '')
                    Hãy thử từ khóa ngắn hơn, kiểm tra chính tả hoặc tìm theo tên dòng sản phẩm (ví dụ: “ghế massage”, “T90”, “xe nâng”).
                @else
                    Nhập tên sản phẩm, mã model hoặc chọn một danh mục bên dưới.
                @endif
                <x-slot:action>
                    @if ($tel)
                        <x-ui.button :href="$tel" variant="cta" icon="heroicon-o-phone">Gọi {{ $hotline }}</x-ui.button>
                    @endif
                    <x-ui.button variant="outline" data-modal-open="callback" data-source="search-empty" icon="heroicon-o-chat-bubble-left-right">Nhờ tư vấn</x-ui.button>
                </x-slot:action>
            </x-ui.empty-state>

            @if ($popular->isNotEmpty())
                <section aria-labelledby="popular-title" class="pt-4">
                    <h2 id="popular-title" class="mb-3 font-display text-xl font-bold text-ink sm:text-2xl">Danh mục được quan tâm</h2>
                    <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        @foreach ($popular as $category)
                            <li>
                                <a href="{{ $category->url }}" class="flex min-h-14 items-center gap-3 rounded-md border border-line bg-white px-4 py-3 text-[15px] font-semibold text-ink hover:border-brand hover:text-brand">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-lav text-brand">{{ Storefront::icon($category->icon, 'size-5') }}</span>
                                    {{ $category->name }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif
    </div>
</x-layouts.app>
