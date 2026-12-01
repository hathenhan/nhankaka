{{--
    Home page. Data: App\Services\Catalog\HomePage::data() via HomeController.
    Cached by the page cache: nothing visitor-specific in here.
--}}
@php
    use App\Support\Media\ImageUrl;
    use App\Support\Money;
    use App\View\Storefront;
@endphp

<x-layouts.app :seo="$seo">
    {{-- Hero slider --}}
    @if ($banners->isNotEmpty())
        @php
            $first = $banners->first();
        @endphp
        @push('head')
            @if (filled($first->mobile_image_path))
                <link rel="preload" as="image" href="{{ ImageUrl::for($first->mobile_image_path, 800) }}" media="(max-width: 767px)" fetchpriority="high">
                <link rel="preload" as="image" href="{{ ImageUrl::for($first->image_path, 1320) }}" media="(min-width: 768px)" fetchpriority="high">
            @else
                <link rel="preload" as="image" href="{{ ImageUrl::for($first->image_path, 1320) }}" fetchpriority="high">
            @endif
        @endpush

        <section
            class="site-container pt-3 lg:pt-6"
            aria-roledescription="carousel"
            aria-label="Chương trình nổi bật"
            x-data="heroSlider({ count: {{ $banners->count() }}, interval: 6000 })"
            x-on:mouseenter="paused = true"
            x-on:mouseleave="paused = false"
            x-on:focusin="paused = true"
            x-on:focusout="paused = false"
        >
            <div class="group/hero relative overflow-hidden rounded-md bg-lav lg:rounded-lg">
                <div x-ref="track" class="no-scrollbar flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain">
                    @foreach ($banners as $index => $banner)
                        @php
                            $alt = trim($banner->title.($banner->subtitle ? ' – '.$banner->subtitle : ''));
                            $mobile = $banner->mobile_image_path;
                            $mobileSrcset = $mobile ? (ImageUrl::isResizable($mobile) ? ImageUrl::srcset($mobile, [480, 800, 1080]) : ImageUrl::for($mobile, 800)) : null;
                            $tag = filled($banner->link_url) ? 'a' : 'div';
                        @endphp
                        <{{ $tag }}
                            @if ($tag === 'a') href="{{ $banner->link_url }}" @endif
                            data-slide="{{ $index }}"
                            role="group"
                            aria-roledescription="slide"
                            aria-label="{{ $index + 1 }} / {{ $banners->count() }}: {{ $banner->title }}"
                            class="relative block aspect-[39/22] w-full shrink-0 snap-start snap-always md:aspect-[3/1]"
                        >
                            <picture>
                                @if ($mobileSrcset)
                                    <source media="(max-width: 767px)" srcset="{{ $mobileSrcset }}" sizes="100vw" width="780" height="440">
                                @endif
                                <x-img
                                    :src="$banner->image_path"
                                    :alt="$alt"
                                    width="1320"
                                    height="440"
                                    sizes="(min-width: 1368px) 1320px, 100vw"
                                    :loading="$index === 0 ? 'eager' : 'lazy'"
                                    :fetchpriority="$index === 0 ? 'high' : null"
                                    class="absolute inset-0 size-full object-cover"
                                />
                            </picture>
                        </{{ $tag }}>
                    @endforeach
                </div>

                @if ($banners->count() > 1)
                    <button type="button" x-on:click="prev()" class="absolute left-3 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-ink opacity-0 shadow-card transition-opacity hover:bg-white focus-visible:opacity-100 group-hover/hero:opacity-100 md:grid" aria-label="Ảnh trước">
                        <x-ui.icon name="o-chevron-left" class="size-5" />
                    </button>
                    <button type="button" x-on:click="next()" class="absolute right-3 top-1/2 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-ink opacity-0 shadow-card transition-opacity hover:bg-white focus-visible:opacity-100 group-hover/hero:opacity-100 md:grid" aria-label="Ảnh tiếp theo">
                        <x-ui.icon name="o-chevron-right" class="size-5" />
                    </button>
                    <div class="absolute inset-x-0 bottom-1.5 flex justify-center sm:bottom-3">
                        @foreach ($banners as $index => $banner)
                            <button type="button" x-on:click="go({{ $index }})" class="group/dot grid h-6 w-7 place-items-center" aria-label="Xem ảnh {{ $index + 1 }}" x-bind:aria-current="active === {{ $index }} ? 'true' : 'false'">
                                <span class="block h-1.5 w-1.5 rounded-full bg-white/70 shadow transition-all group-aria-[current=true]/dot:w-5 group-aria-[current=true]/dot:bg-cta"></span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- Category tiles --}}
    <section class="site-container pt-7 lg:pt-10" aria-labelledby="home-title">
        <h1 id="home-title" class="font-display text-2xl font-bold leading-tight text-ink sm:text-[2rem]">
            {{ $site['name'] }} – {{ $site['tagline'] ?: 'Thiết bị chăm sóc sức khỏe và thiết bị công nghiệp chính hãng' }}
        </h1>

        @foreach ($groups as $group)
            <div class="mt-5 lg:mt-7">
                <h2 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase tracking-[0.12em] text-brand">
                    @if ($group['key'] === 'industrial')
                        <x-ui.icon name="o-building-office-2" class="size-5" />
                    @else
                        <x-ui.icon name="o-heart" class="size-5" />
                    @endif
                    {{ $group['label'] }}
                </h2>

                @if ($group['key'] === 'industrial')
                    <ul class="grid gap-3 sm:grid-cols-3 lg:gap-5">
                        @foreach ($group['categories'] as $tile)
                            @php $category = $tile['category']; @endphp
                            <li>
                                <a href="{{ $category->url }}" class="group/tile flex h-full items-center gap-3 overflow-hidden rounded-md border border-line bg-linear-to-r from-lav to-white p-2.5 sm:gap-4 sm:p-3 transition-[border-color,box-shadow] hover:border-brand/40 hover:shadow-card">
                                    <span class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-sm bg-white sm:size-24">
                                        <x-img :src="$tile['image']" :alt="$category->name" width="160" height="160" sizes="96px" class="size-full object-contain p-1 transition-transform duration-300 group-hover/tile:scale-105" />
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block font-display text-lg font-bold leading-snug text-ink group-hover/tile:text-brand">{{ $category->name }}</span>
                                        <span class="mt-1 flex flex-wrap gap-1.5 text-xs font-semibold">
                                            <span class="rounded-xs bg-white px-2 py-0.5 text-ink-2">Bán</span>
                                            @if ($category->has_rental)
                                                <span class="rounded-xs bg-cta px-2 py-0.5 text-ink">Cho thuê</span>
                                            @endif
                                            <span class="rounded-xs bg-white px-2 py-0.5 text-ink-2">Báo giá</span>
                                        </span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="no-scrollbar -mx-(--gutter) overflow-x-auto px-(--gutter) sm:mx-0 sm:overflow-visible sm:px-0">
                    <ul class="grid auto-cols-[30%] grid-flow-col gap-2.5 sm:grid-flow-row sm:grid-cols-4 sm:gap-3 lg:grid-cols-7 lg:gap-4">
                        @foreach ($group['categories'] as $tile)
                            @php $category = $tile['category']; @endphp
                            <li>
                                <a href="{{ $category->url }}" class="group/tile flex h-full flex-col items-center overflow-hidden rounded-md border border-line bg-linear-to-b from-white to-lav p-2 text-center transition-[border-color,box-shadow] hover:border-brand/40 hover:shadow-card sm:p-3">
                                    <span class="block aspect-square w-full">
                                        <x-img :src="$tile['image']" :alt="$category->name" width="240" height="240" sizes="(min-width: 1024px) 170px, 30vw" class="size-full object-contain mix-blend-multiply transition-transform duration-300 group-hover/tile:scale-105" />
                                    </span>
                                    <span class="mt-1.5 line-clamp-2 text-[13px] font-semibold leading-snug text-ink group-hover/tile:text-brand sm:text-[15px]">{{ $category->name }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    </div>
                @endif
            </div>
        @endforeach
    </section>

    {{-- Flash sale --}}
    @if ($flash['products']->isNotEmpty() && $flash['endsAt'])
        <section class="site-container pt-8 lg:pt-12" aria-labelledby="flash-title">
            <div class="on-dark rounded-lg bg-sale bg-[radial-gradient(110%_140%_at_0%_0%,rgb(255_198_41/0.28),transparent_50%)] p-4 sm:p-6 lg:p-7">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 lg:mb-5">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <h2 id="flash-title" class="flex items-center gap-1.5 font-display text-[1.75rem] font-bold italic leading-none text-white sm:text-4xl">
                            <x-ui.icon name="s-bolt" class="size-7 text-cta sm:size-8" /> Flash Sale
                        </h2>
                        <div x-data="countdown(@js($flash['endsAt']->toIso8601String()))" x-show="!expired" class="flex items-center gap-1.5 text-white" role="timer" aria-label="Thời gian còn lại">
                            <span class="text-sm font-medium text-white/85">Kết thúc sau</span>
                            <template x-if="days > 0"><span class="min-w-9 rounded-xs bg-white px-1.5 py-1 text-center font-display text-base font-bold tabular-nums text-sale"><span x-text="days"></span>n</span></template>
                            <span class="min-w-9 rounded-xs bg-white px-1.5 py-1 text-center font-display text-base font-bold tabular-nums text-sale" x-text="hours">00</span>
                            <span class="font-bold">:</span>
                            <span class="min-w-9 rounded-xs bg-white px-1.5 py-1 text-center font-display text-base font-bold tabular-nums text-sale" x-text="minutes">00</span>
                            <span class="font-bold">:</span>
                            <span class="min-w-9 rounded-xs bg-white px-1.5 py-1 text-center font-display text-base font-bold tabular-nums text-sale" x-text="seconds">00</span>
                        </div>
                    </div>
                    @if ($flash['name'])
                        <p class="text-sm font-semibold text-white">{{ $flash['name'] }} · Số lượng có hạn</p>
                    @endif
                </div>
                @include('catalog.partials.listing.rail', ['products' => $flash['products']->take(5), 'cols' => 5])
            </div>
        </section>
    @endif

    {{-- One rail per featured root category --}}
    @foreach ($rails as $rail)
        <section class="site-container pt-8 lg:pt-12" aria-labelledby="rail-{{ $rail['category']->slug }}">
            <x-ui.section-heading :title="$rail['category']->name" :href="$rail['category']->url" class="mb-4 lg:mb-5 [&_h2]:font-display [&_h2]:font-bold [&_h2]:text-ink" id="rail-{{ $rail['category']->slug }}" />
            @include('catalog.partials.listing.rail', ['products' => $rail['products'], 'scroll' => true])
        </section>
    @endforeach

    {{-- Rental services --}}
    @if ($rentals !== [])
        <section class="mt-10 bg-brand-dark py-10 lg:mt-14 lg:py-14" aria-labelledby="rental-title">
            <div class="site-container on-dark">
                <div class="mb-6 max-w-3xl">
                    <p class="mb-1.5 text-xs font-bold uppercase tracking-[0.14em] text-cta">Dành cho doanh nghiệp</p>
                    <h2 id="rental-title" class="font-display text-2xl font-bold text-white sm:text-[2rem]">Dịch vụ cho thuê thiết bị</h2>
                    <p class="mt-2 text-[15px] text-white/80 sm:text-base">Không cần vốn đầu tư ban đầu: thuê theo ngày hoặc tháng, giao lắp tận nơi, bảo trì và thay thế trong suốt thời gian thuê.</p>
                </div>
                <ul class="grid gap-4 md:grid-cols-3 lg:gap-5">
                    @foreach ($rentals as $rental)
                        @php $category = $rental['category']; @endphp
                        <li class="flex flex-col rounded-md bg-white p-5 text-ink">
                            <h3 class="font-display text-xl font-bold text-ink">
                                <a href="{{ $category->rental_url }}" class="hover:text-brand">{{ $category->rental_name ?: App\Support\Seo\TitleText::rental($category->name) }}</a>
                            </h3>
                            @if (filled($category->rental_short_description))
                                <p class="mt-2 line-clamp-3 text-sm leading-relaxed text-ink-2">{{ $category->rental_short_description }}</p>
                            @endif
                            <p class="mt-4 leading-tight">
                                @if ($rental['price'])
                                    <span class="block text-xs font-medium text-muted">Thuê từ</span>
                                    <span class="font-display text-2xl font-bold text-sale">{{ Money::format($rental['price']) }}</span><span class="text-sm font-medium text-ink-2">/{{ $rental['unit']?->unitLabel() }}</span>
                                @else
                                    <span class="font-display text-lg font-bold text-brand">Liên hệ báo giá thuê</span>
                                @endif
                            </p>
                            <div class="mt-auto flex flex-wrap gap-2 pt-5">
                                <x-ui.button :href="$category->rental_url" variant="primary" size="sm" class="flex-1">Xem thiết bị</x-ui.button>
                                <x-ui.button :href="'/bao-gia?need=rent&category='.$category->slug" variant="cta" size="sm" class="flex-1">Nhận báo giá</x-ui.button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Trust strip --}}
    <section class="site-container pt-8 lg:pt-12" aria-label="Cam kết của {{ $site['name'] }}">
        <ul class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-5">
            @foreach ([
                ['heroicon-o-truck', 'Miễn phí vận chuyển & lắp đặt', 'Giao tận nhà, lắp đặt và hướng dẫn sử dụng'],
                ['heroicon-o-wrench-screwdriver', 'Bảo hành tận nơi', 'Kỹ thuật viên đến tận nhà khi cần hỗ trợ'],
                ['heroicon-o-credit-card', 'Trả góp 0%', 'Qua thẻ tín dụng và công ty tài chính'],
                ['heroicon-o-building-storefront', 'Hệ thống showroom toàn quốc', $stores['total'] > 0 ? $stores['total'].' showroom & đại lý trên cả nước' : 'Trải nghiệm trực tiếp tại showroom'],
            ] as [$icon, $title, $text])
                <li class="flex flex-col gap-2 rounded-md border border-line bg-white p-4 sm:flex-row sm:items-center sm:gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-lav text-brand">{{ Storefront::icon($icon, 'size-6') }}</span>
                    <span>
                        <span class="block text-sm font-bold leading-snug text-ink sm:text-[15px]">{{ $title }}</span>
                        <span class="mt-0.5 block text-xs leading-snug text-muted sm:text-sm">{{ $text }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Showrooms --}}
    @if ($stores['total'] > 0)
        <section class="site-container pt-8 lg:pt-12" aria-labelledby="stores-title">
            <div class="grid gap-5 rounded-lg border border-line bg-lav p-5 sm:p-7 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)] lg:items-center lg:gap-8">
                <div>
                    <h2 id="stores-title" class="font-display text-2xl font-bold text-ink sm:text-[2rem]">Hệ thống {{ $stores['total'] }} showroom &amp; đại lý</h2>
                    <p class="mt-2 text-[15px] text-ink-2">Đến trải nghiệm ghế massage, máy chạy bộ và thiết bị trước khi mua. Nhân viên tư vấn tận tình, hỗ trợ lái thử thiết bị.</p>
                    <x-ui.button href="/cua-hang" variant="primary" icon="heroicon-o-map-pin" class="mt-4">Tìm showroom gần bạn</x-ui.button>
                </div>
                <ul class="grid gap-3 sm:grid-cols-3">
                    @foreach ($stores['regions'] as $region)
                        <li>
                            <a href="/cua-hang#{{ $region['region']->value }}" class="group/region block h-full rounded-md border border-line bg-white p-4 transition-[border-color,box-shadow] hover:border-brand/40 hover:shadow-card">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="font-display text-lg font-bold text-ink group-hover/region:text-brand">{{ $region['region']->label() }}</span>
                                    <x-ui.icon name="o-arrow-right" class="size-4 text-brand transition-transform group-hover/region:translate-x-0.5" />
                                </span>
                                <span class="mt-2 block text-sm text-ink-2">
                                    @if ($region['showrooms'] > 0)
                                        <strong class="text-ink">{{ $region['showrooms'] }}</strong> showroom
                                    @endif
                                    @if ($region['showrooms'] > 0 && $region['dealers'] > 0) · @endif
                                    @if ($region['dealers'] > 0)
                                        <strong class="text-ink">{{ $region['dealers'] }}</strong> đại lý
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Latest posts --}}
    @if ($posts->isNotEmpty())
        <section class="site-container pt-8 lg:pt-12" aria-labelledby="posts-title">
            <x-ui.section-heading title="Tin tức & kinh nghiệm" href="/tin-tuc" class="mb-4 lg:mb-5 [&_h2]:font-display [&_h2]:font-bold [&_h2]:text-ink" id="posts-title" />
            <div class="no-scrollbar -mx-(--gutter) overflow-x-auto px-(--gutter) lg:mx-0 lg:overflow-visible lg:px-0">
                <ul class="grid snap-x snap-mandatory auto-cols-[78%] grid-flow-col gap-3 sm:auto-cols-[45%] lg:grid-flow-row lg:grid-cols-3 lg:gap-5">
                    @foreach ($posts as $post)
                        <li class="snap-start">
                            <article class="group/post relative flex h-full flex-col overflow-hidden rounded-md border border-line bg-white transition-shadow hover:shadow-card">
                                <div class="aspect-video overflow-hidden bg-lav">
                                    <x-img :src="$post->image_path" :alt="$post->title" width="480" height="270" sizes="(min-width: 1024px) 420px, 78vw" class="size-full object-cover transition-transform duration-300 group-hover/post:scale-[1.03]" />
                                </div>
                                <div class="flex flex-1 flex-col p-4">
                                    @if ($post->published_at)
                                        <time datetime="{{ $post->published_at->toDateString() }}" class="text-xs font-medium text-muted">{{ $post->published_at->format('d/m/Y') }}</time>
                                    @endif
                                    <h3 class="mt-1 font-sans text-base font-bold leading-snug text-ink">
                                        <a href="{{ $post->url }}" class="line-clamp-2 after:absolute after:inset-0 group-hover/post:text-brand">{{ $post->title }}</a>
                                    </h3>
                                    @if (filled($post->excerpt))
                                        <p class="mt-1.5 line-clamp-2 text-sm text-ink-2">{{ $post->excerpt }}</p>
                                    @endif
                                </div>
                            </article>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Callback lead --}}
    <section class="site-container pt-8 lg:pt-12" aria-labelledby="callback-title">
        <div class="on-dark grid gap-5 rounded-lg bg-brand p-5 sm:p-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-center lg:gap-10">
            <div>
                <h2 id="callback-title" class="font-display text-2xl font-bold text-white sm:text-[2rem]">Để lại số điện thoại, Toshiko gọi lại ngay</h2>
                <p class="mt-2 text-[15px] text-white/85">Chuyên viên tư vấn chọn mẫu phù hợp, báo giá và ưu đãi đang áp dụng. Hoàn toàn miễn phí.</p>
                @if ($site['hotline'])
                    <p class="mt-3 text-sm text-white/80">Hoặc gọi ngay <a href="{{ Storefront::tel($site['hotline']) }}" class="font-bold text-cta hover:underline">{{ $site['hotline'] }}</a></p>
                @endif
            </div>
            <x-lead.callback-form source="home" button="Gọi lại cho tôi" />
        </div>
    </section>

    {{-- SEO copy --}}
    @include('catalog.partials.listing.seo-content', [
        'title' => 'Về '.$site['name'],
        'html' => $seoContent ?: view('catalog.home.seo-default', ['site' => $site, 'groups' => $groups])->render(),
    ])
</x-layouts.app>
