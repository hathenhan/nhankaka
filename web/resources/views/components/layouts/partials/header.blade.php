{{--
    Storefront header: logo, search with suggestions, call pill, warranty hotline, cart, and the
    category row with the mega menu (desktop). Phones get the MENU button that opens the drawer.

    @props
      site    array   App\View\Storefront::site()
      nav     array   App\View\Storefront::navigation()
--}}
@props(['site', 'nav'])

@php
    use App\Support\Navigation;
    use App\View\Storefront;

    $groups = $nav['groups'] ?? [];
    $categories = Navigation::categoriesOf($groups);
    $secondary = Navigation::secondaryLinks();
    $path = '/'.trim(request()->path(), '/');
    $isActive = static fn (string $url): bool => $url === '/' ? $path === '/' : ($path === $url || str_starts_with($path, $url.'/'));
    $salesTel = Storefront::tel($site['hotline_sales'] ?? null);
    $warrantyTel = Storefront::tel($site['hotline_warranty'] ?? null);

    // Mega panel (12-column grid): [column span, columns of the item list] per group, for 1, 2 or 3 groups.
    $megaLayout = [
        1 => [['col-span-12', 'grid-cols-4']],
        2 => [['col-span-7', 'grid-cols-2'], ['col-span-5', 'grid-cols-2']],
        3 => [['col-span-6', 'grid-cols-2'], ['col-span-3', ''], ['col-span-3', '']],
    ][min(3, max(1, count($groups)))];
    // Quick links of the category row: 3 from `lg`, 4 from `xl`, 5 from `2xl`.
    $quickVisibility = ['', '', '', 'max-xl:hidden', 'max-2xl:hidden'];
@endphp

<header class="relative z-40 border-b border-line bg-white">
    <div class="site-container grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 gap-y-2.5 pb-3 pt-2.5 lg:grid-cols-[auto_minmax(0,1fr)_auto] lg:gap-x-8 lg:py-4">
        <a href="/" class="col-start-1 row-start-1 inline-flex min-h-11 items-center rounded-xs" aria-label="{{ $site['name'] }} – Trang chủ">
            <x-brand.logo :site="$site" class="h-7 w-auto sm:h-8" />
        </a>

        <form
            action="/search"
            method="get"
            role="search"
            x-data="searchSuggest({ id: 'site-search' })"
            x-on:click.outside="close()"
            x-on:keydown="onKeydown($event)"
            class="relative col-span-2 row-start-2 lg:col-span-1 lg:col-start-2 lg:row-start-1"
        >
            <label for="site-search" class="sr-only">Tìm kiếm sản phẩm</label>
            <x-heroicon-o-magnifying-glass class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-muted" />
            <input
                type="search"
                name="q"
                id="site-search"
                x-model="query"
                x-on:input="onInput()"
                x-on:focus="onFocus()"
                autocomplete="off"
                enterkeyhint="search"
                role="combobox"
                aria-autocomplete="list"
                aria-controls="site-search-list"
                aria-expanded="false"
                x-bind:aria-expanded="open ? 'true' : 'false'"
                x-bind:aria-activedescendant="active >= 0 ? optionId(active) : null"
                placeholder="Tìm ghế massage, máy chạy bộ, xe nâng điện…"
                class="h-12 w-full rounded-md border border-line bg-ground pl-12 pr-4 text-[15px] text-ink transition-colors placeholder:text-muted hover:border-line-2 focus-visible:border-brand focus-visible:bg-white [&::-webkit-search-cancel-button]:appearance-none"
            >

            <div
                id="site-search-list"
                role="listbox"
                aria-label="Gợi ý tìm kiếm"
                x-show="open"
                x-cloak
                x-transition.opacity.duration.150ms
                class="absolute inset-x-0 top-full z-50 mt-2 max-h-[70vh] overflow-y-auto overscroll-contain rounded-md border border-line bg-white py-2 shadow-pop"
            >
                <template x-for="(item, index) in items" x-bind:key="index">
                    <a
                        role="option"
                        x-bind:id="optionId(index)"
                        x-bind:href="item.url"
                        x-bind:aria-selected="active === index ? 'true' : 'false'"
                        x-bind:class="active === index ? 'bg-lav' : 'hover:bg-lav/60'"
                        class="flex min-h-11 items-center gap-3 px-4 py-2"
                    >
                        <template x-if="item.image">
                            <img x-bind:src="item.image" alt="" width="44" height="44" loading="lazy" class="size-11 shrink-0 rounded-xs bg-lav object-contain">
                        </template>
                        <template x-if="!item.image">
                            <span class="grid size-11 shrink-0 place-items-center rounded-xs bg-lav text-brand">
                                <x-heroicon-o-squares-2x2 class="size-5" />
                            </span>
                        </template>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[15px] font-medium text-ink" x-text="item.name"></span>
                            <span class="block text-sm font-semibold text-sale" x-show="item.price_text" x-text="item.price_text"></span>
                        </span>
                    </a>
                </template>
                <p x-show="searched && items.length === 0" class="px-4 py-3 text-sm text-muted">Chưa có gợi ý phù hợp. Nhấn Enter để tìm tất cả sản phẩm.</p>
                <a x-bind:href="searchUrl" class="mt-1 flex min-h-11 items-center gap-2 border-t border-line px-4 pt-2 text-sm font-semibold text-brand hover:text-ink">
                    <x-heroicon-o-magnifying-glass class="size-4" />
                    <span>Xem tất cả kết quả cho “<span x-text="query.trim()"></span>”</span>
                </a>
            </div>
        </form>

        <div class="col-start-2 row-start-1 flex items-center justify-end gap-2 lg:col-start-3 lg:gap-5">
            @if ($salesTel)
                <a href="{{ $salesTel }}" class="hidden min-h-12 items-center gap-3 rounded-md bg-cta px-4 text-ink transition-colors hover:bg-cta-hover lg:inline-flex">
                    <x-heroicon-o-phone class="size-5 shrink-0" />
                    <span class="leading-none">
                        <span class="block text-xs font-semibold">Gọi mua hàng</span>
                        <span class="mt-1 block whitespace-nowrap font-display text-lg font-bold tracking-tight">{{ $site['hotline_sales'] }}</span>
                    </span>
                </a>
            @endif
            @if ($warrantyTel)
                <a href="{{ $warrantyTel }}" class="hidden min-h-12 flex-col justify-center rounded-xs leading-none text-ink hover:text-brand xl:flex">
                    <span class="block text-xs font-medium text-muted">Bảo hành</span>
                    <span class="mt-1 block whitespace-nowrap font-display text-[17px] font-bold tracking-tight">{{ $site['hotline_warranty'] }}</span>
                </a>
            @endif
            <a href="/gio-hang" class="relative grid size-12 place-items-center rounded-md border border-line text-brand transition-colors hover:border-brand hover:bg-lav max-lg:border-transparent">
                <x-heroicon-o-shopping-cart class="size-6" />
                <span class="sr-only">Giỏ hàng</span>
                <span data-cart-count hidden class="absolute -right-1 -top-1 grid h-5 min-w-5 place-items-center rounded-full bg-sale px-1 text-[11px] font-bold leading-none text-white ring-2 ring-white"></span>
            </a>
            <button type="button" data-drawer-open="menu" aria-haspopup="dialog" aria-controls="mobile-menu" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-line-2 bg-lav px-4 text-sm font-bold tracking-wide text-ink lg:hidden">
                <x-heroicon-o-bars-3 class="size-5" />
                MENU
            </button>
        </div>
    </div>

    <nav aria-label="Danh mục sản phẩm" class="hidden lg:block">
        <div class="site-container flex min-h-13 items-stretch gap-1">
            @if ($groups !== [])
                <div
                    x-data="megaMenu"
                    x-on:keydown="onKeydown($event)"
                    x-on:focusout="onFocusout($event)"
                    x-on:click.outside="close()"
                    class="flex items-stretch"
                >
                    <button
                        type="button"
                        x-ref="trigger"
                        x-on:click="toggle()"
                        x-on:pointerenter="enter($event)"
                        x-on:pointerleave="leave($event)"
                        aria-expanded="false"
                        x-bind:aria-expanded="open ? 'true' : 'false'"
                        aria-controls="mega-menu"
                        class="-ml-1 mb-2.5 mr-3 inline-flex items-center gap-2 self-center rounded-sm bg-brand px-4 py-2.5 text-[15px] font-semibold text-white transition-colors hover:bg-brand-hover"
                    >
                        <x-heroicon-o-squares-2x2 class="size-5" />
                        Danh mục sản phẩm
                        <x-heroicon-o-chevron-down class="size-4 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
                    </button>

                    <div
                        id="mega-menu"
                        x-show="open"
                        x-cloak
                        x-transition.opacity.duration.150ms
                        x-on:pointerenter="enter($event)"
                        x-on:pointerleave="leave($event)"
                        class="absolute inset-x-0 top-full z-40 max-h-[calc(100dvh-11rem)] overflow-y-auto overscroll-contain border-t border-line bg-white shadow-pop"
                    >
                        <div class="site-container grid grid-cols-12 gap-x-8 gap-y-6 py-7">
                            @foreach ($groups as $index => $group)
                                @php
                                    $isRental = $group['key'] === Navigation::GROUP_RENTAL;
                                    [$span, $listColumns] = $megaLayout[min($index, count($megaLayout) - 1)];
                                @endphp
                                <section class="{{ $span }} {{ $isRental ? 'self-start rounded-md bg-lav p-5' : '' }}" aria-labelledby="mega-{{ $group['key'] }}">
                                    <p id="mega-{{ $group['key'] }}" class="flex items-center gap-2.5 text-xs font-bold uppercase tracking-[0.12em] text-brand">
                                        <span class="grid size-8 place-items-center rounded-full {{ $isRental ? 'bg-white' : 'bg-lav' }}">
                                            {{ Storefront::icon($group['icon'], 'size-4') }}
                                        </span>
                                        {{ $group['label'] }}
                                    </p>
                                    <ul class="mt-4 grid gap-x-6 gap-y-1 {{ count($group['items']) > 3 ? $listColumns : '' }}">
                                        @foreach ($group['items'] as $item)
                                            <li class="py-1.5">
                                                <a href="{{ $item['url'] }}" class="group/item flex min-h-10 items-center gap-3 rounded-sm text-[15px] font-semibold text-ink hover:text-brand">
                                                    <span class="grid size-10 shrink-0 place-items-center rounded-sm border border-line {{ $isRental ? 'bg-white' : 'bg-ground' }} text-brand transition-colors group-hover/item:border-brand group-hover/item:bg-white">
                                                        {{ Storefront::icon($item['icon'], 'size-5') }}
                                                    </span>
                                                    {{ $item['name'] }}
                                                </a>
                                                @if (! empty($item['children']))
                                                    <ul class="ml-[3.25rem] mt-0.5 flex flex-col">
                                                        @foreach ($item['children'] as $child)
                                                            <li>
                                                                <a href="{{ $child['url'] }}" class="inline-flex min-h-8 items-center text-sm text-ink-2 hover:text-brand hover:underline">{{ $child['name'] }}</a>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if ($isRental)
                                        <a href="/bao-gia" class="mt-4 inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-brand hover:text-ink">
                                            Nhận báo giá thuê cho doanh nghiệp
                                            <x-heroicon-o-arrow-right class="size-4" />
                                        </a>
                                    @endif
                                </section>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            <ul class="flex items-stretch gap-1">
                @foreach (array_slice($categories, 0, 5) as $index => $category)
                    <li class="flex {{ $quickVisibility[$index] }}">
                        <a
                            href="{{ $category['url'] }}"
                            @if ($isActive($category['url'])) aria-current="page" @endif
                            class="relative inline-flex items-center whitespace-nowrap px-3 pb-2.5 text-[15px] font-semibold text-ink transition-colors after:absolute after:inset-x-3 after:bottom-0 after:h-[3px] after:rounded-t-full after:bg-transparent after:content-[''] hover:text-brand aria-[current=page]:text-brand aria-[current=page]:after:bg-brand"
                        >{{ $category['name'] }}</a>
                    </li>
                @endforeach
            </ul>

            <ul class="ml-auto flex items-stretch gap-1">
                @foreach ($secondary as $index => $link)
                    <li class="flex {{ in_array($link['url'], ['/tin-tuc', '/tra-cuu-don-hang'], true) ? 'max-xl:hidden' : '' }}">
                        <a
                            href="{{ $link['url'] }}"
                            @if ($isActive($link['url'])) aria-current="page" @endif
                            class="inline-flex items-center gap-1.5 whitespace-nowrap px-2.5 pb-2.5 text-sm font-semibold text-ink-2 transition-colors hover:text-brand aria-[current=page]:text-brand"
                        >
                            @if ($index === 0)
                                {{ Storefront::icon($link['icon'], 'size-4.5 text-brand') }}
                            @endif
                            {{ $link['name'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </nav>
</header>
