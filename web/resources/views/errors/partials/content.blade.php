{{--
    Body of an error page: status code, message, search box, popular categories and the way out.

    Variables: $code, $title, $message, $static (bool: no database, static category list),
    $retry (bool: offer "Tải lại trang").
--}}
@php
    use App\Support\Navigation;
    use App\View\Storefront;

    $static = $static ?? false;
    $site = Storefront::site($static);
    $categories = array_slice(Navigation::categoriesOf(Storefront::navigation($static)['groups']), 0, 8);
    $salesTel = Storefront::tel($site['hotline_sales'] ?? null);
@endphp

<section class="bg-linear-to-b from-lav to-white">
    <div class="site-container flex flex-col items-center py-14 text-center sm:py-20">
        <p class="font-display text-[5.5rem] font-extrabold leading-none tracking-tight text-brand sm:text-[8rem]" aria-hidden="true">{{ $code }}</p>
        <h1 class="mt-4 text-[1.75rem] sm:text-4xl">{{ $title }}</h1>
        <p class="mt-3 max-w-xl text-base text-ink-2">{{ $message }}</p>

        <form action="/search" method="get" role="search" class="mt-8 flex w-full max-w-xl gap-2">
            <label for="error-search" class="sr-only">Tìm kiếm sản phẩm</label>
            <div class="relative min-w-0 flex-1">
                <x-ui.icon name="o-magnifying-glass" class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-muted" />
                <input type="search" name="q" id="error-search" required placeholder="Bạn đang tìm sản phẩm nào?" class="h-12 w-full rounded-md border border-line-2 bg-white pl-12 pr-4 text-[15px] text-ink placeholder:text-muted hover:border-brand/60 focus-visible:border-brand">
            </div>
            <x-ui.button type="submit" variant="primary">Tìm kiếm</x-ui.button>
        </form>

        <div class="mt-6 flex flex-wrap justify-center gap-3">
            @if ($retry ?? false)
                <x-ui.button :href="url()->current()" variant="cta" icon="heroicon-o-arrow-path">Tải lại trang</x-ui.button>
                <x-ui.button href="/" variant="outline" icon="heroicon-o-home">Về trang chủ</x-ui.button>
            @else
                <x-ui.button href="/" variant="cta" icon="heroicon-o-home">Về trang chủ</x-ui.button>
            @endif
            @if ($salesTel)
                <x-ui.button :href="$salesTel" variant="outline" icon="heroicon-o-phone">Gọi {{ $site['hotline_sales'] }}</x-ui.button>
            @endif
        </div>

        @if ($categories !== [])
            <nav aria-label="Danh mục phổ biến" class="mt-12 w-full max-w-4xl">
                <h2 class="text-lg">Danh mục được xem nhiều</h2>
                <ul class="mt-4 flex flex-wrap justify-center gap-2.5">
                    @foreach ($categories as $category)
                        <li>
                            <a href="{{ $category['url'] }}" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-line-2 bg-white px-4 text-[15px] font-semibold text-ink transition-colors hover:border-brand hover:bg-lav">
                                {{ Storefront::icon($category['icon'] ?? null, 'size-5 text-brand') }}
                                {{ $category['name'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </div>
</section>
