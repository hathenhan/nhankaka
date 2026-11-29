{{--
    Full-height menu drawer for phones and tablets: category groups as accordions, secondary links
    and the hotlines. Opened by any [data-drawer-open="menu"] control.

    @props
      site  array   App\View\Storefront::site()
      nav   array   App\View\Storefront::navigation()
--}}
@props(['site', 'nav'])

@php
    use App\Support\Navigation;
    use App\View\Storefront;

    $groups = $nav['groups'] ?? [];
    $salesTel = Storefront::tel($site['hotline_sales'] ?? null);
    $warrantyTel = Storefront::tel($site['hotline_warranty'] ?? null);
@endphp

<div
    id="mobile-menu"
    x-data="drawer('menu')"
    x-show="open"
    x-cloak
    x-on:keydown="onKeydown($event)"
    class="fixed inset-0 z-[55] lg:hidden"
    role="dialog"
    aria-modal="true"
    aria-label="Menu"
>
    <div class="absolute inset-0 bg-brand-dark/60" x-show="open" x-transition.opacity x-on:click="hide()" aria-hidden="true"></div>

    <div
        x-ref="panel"
        x-show="open"
        x-transition:enter="transition duration-200 ease-out"
        x-transition:enter-start="-translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition duration-150 ease-in"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="-translate-x-full"
        tabindex="-1"
        class="absolute inset-y-0 left-0 flex w-[min(23rem,90vw)] flex-col bg-white shadow-pop outline-none"
    >
        <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-2.5">
            <a href="/" class="inline-flex min-h-11 items-center" aria-label="{{ $site['name'] }} – Trang chủ">
                <x-brand.logo :site="$site" class="h-7 w-auto" />
            </a>
            <button type="button" x-on:click="hide()" class="-mr-1.5 grid size-11 place-items-center rounded-full text-ink hover:bg-lav" aria-label="Đóng menu">
                <x-heroicon-o-x-mark class="size-6" />
            </button>
        </div>

        <div class="flex-1 overflow-y-auto overscroll-contain">
            @foreach ($groups as $index => $group)
                <details class="group/acc border-b border-line" @if ($index === 0) open @endif>
                    <summary class="flex min-h-14 items-center gap-3 px-4 text-[15px] font-bold text-ink">
                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-lav text-brand">
                            {{ Storefront::icon($group['icon'], 'size-5') }}
                        </span>
                        <span class="flex-1">{{ $group['label'] }}</span>
                        <x-heroicon-o-chevron-down class="size-5 text-muted transition-transform group-open/acc:rotate-180" />
                    </summary>
                    <ul class="pb-2">
                        @foreach ($group['items'] as $item)
                            <li x-data="{ expanded: false }">
                                <div class="flex items-stretch">
                                    <a href="{{ $item['url'] }}" class="flex min-h-12 flex-1 items-center gap-3 py-1.5 pl-4 pr-2 text-[15px] font-semibold text-ink-2 active:bg-lav">
                                        <span class="grid size-9 shrink-0 place-items-center text-brand">
                                            {{ Storefront::icon($item['icon'], 'size-5') }}
                                        </span>
                                        {{ $item['name'] }}
                                    </a>
                                    @if (! empty($item['children']))
                                        <button
                                            type="button"
                                            x-on:click="expanded = !expanded"
                                            aria-expanded="false"
                                            x-bind:aria-expanded="expanded ? 'true' : 'false'"
                                            aria-label="Nhóm con của {{ $item['name'] }}"
                                            class="grid w-14 shrink-0 place-items-center border-l border-line text-muted active:bg-lav"
                                        >
                                            <x-heroicon-o-chevron-down class="size-5 transition-transform" x-bind:class="expanded ? 'rotate-180' : ''" />
                                        </button>
                                    @endif
                                </div>
                                @if (! empty($item['children']))
                                    <ul x-show="expanded" x-cloak class="bg-ground py-1">
                                        @foreach ($item['children'] as $child)
                                            <li>
                                                <a href="{{ $child['url'] }}" class="flex min-h-11 items-center pl-16 pr-4 text-sm font-medium text-ink-2 active:bg-lav">{{ $child['name'] }}</a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endforeach

            <ul class="px-1 py-2">
                @foreach (Navigation::secondaryLinks() as $link)
                    <li>
                        <a href="{{ $link['url'] }}" class="flex min-h-12 items-center gap-3 rounded-sm px-3 text-[15px] font-semibold text-ink-2 active:bg-lav">
                            <span class="grid size-9 shrink-0 place-items-center text-brand">
                                {{ Storefront::icon($link['icon'], 'size-5') }}
                            </span>
                            {{ $link['name'] }}
                        </a>
                    </li>
                @endforeach
                <li>
                    <a href="/tai-khoan" class="flex min-h-12 items-center gap-3 rounded-sm px-3 text-[15px] font-semibold text-ink-2 active:bg-lav">
                        <span class="grid size-9 shrink-0 place-items-center text-brand">
                            <x-heroicon-o-user-circle class="size-5" />
                        </span>
                        Tài khoản của tôi
                    </a>
                </li>
            </ul>
        </div>

        @if ($salesTel || $warrantyTel)
            <div class="grid grid-cols-2 gap-2 border-t border-line bg-ground p-3 pb-[calc(env(safe-area-inset-bottom,0px)+0.75rem)]">
                @if ($salesTel)
                    <a href="{{ $salesTel }}" class="flex min-h-12 flex-col items-center justify-center rounded-sm bg-cta px-2 text-center leading-tight text-ink">
                        <span class="text-[11px] font-semibold">Gọi mua hàng</span>
                        <span class="font-display text-[15px] font-bold">{{ $site['hotline_sales'] }}</span>
                    </a>
                @endif
                @if ($warrantyTel)
                    <a href="{{ $warrantyTel }}" class="flex min-h-12 flex-col items-center justify-center rounded-sm border border-line-2 bg-white px-2 text-center leading-tight text-ink">
                        <span class="text-[11px] font-semibold text-muted">Bảo hành</span>
                        <span class="font-display text-[15px] font-bold">{{ $site['hotline_warranty'] }}</span>
                    </a>
                @endif
            </div>
        @endif
    </div>
</div>
