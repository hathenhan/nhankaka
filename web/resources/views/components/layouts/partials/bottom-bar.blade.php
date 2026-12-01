{{--
    Fixed bottom bar for phones and tablets: Trang chủ, Danh mục, Gọi mua, Giỏ hàng, Tài khoản.
    The cart badge is filled by window.Shop (nothing visitor-specific in the HTML).

    @props
      site  array   App\View\Storefront::site()
--}}
@props(['site'])

@php
    $path = '/'.trim(request()->path(), '/');
    $salesTel = \App\View\Storefront::tel($site['hotline_sales'] ?? null);
    $item = 'flex h-full w-full flex-col items-center justify-center gap-0.5 text-[11px] font-semibold leading-none';
    $tone = static fn (bool $active): string => $active ? 'text-brand' : 'text-muted';
@endphp

<nav aria-label="Truy cập nhanh" class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white pb-safe shadow-[0_-6px_20px_-12px_rgb(30_17_64/0.25)] print:hidden lg:hidden">
    <ul class="grid h-[60px] grid-cols-5">
        <li>
            <a href="/" class="{{ $item }} {{ $tone($path === '/') }}" @if ($path === '/') aria-current="page" @endif>
                <x-ui.icon name="o-home" class="size-6" />
                Trang chủ
            </a>
        </li>
        <li>
            <button type="button" data-drawer-open="menu" aria-haspopup="dialog" aria-controls="mobile-menu" class="{{ $item }} {{ $tone(false) }}">
                <x-ui.icon name="o-squares-2x2" class="size-6" />
                Danh mục
            </button>
        </li>
        <li>
            <a href="{{ $salesTel ?? '/lien-he' }}" class="{{ $item }} text-ink">
                <span class="-mt-6 grid size-12 place-items-center rounded-full bg-cta shadow-float ring-4 ring-white">
                    <x-ui.icon name="s-phone" class="size-5" />
                </span>
                <span class="mt-0.5">Gọi mua</span>
            </a>
        </li>
        <li>
            <a href="/gio-hang" class="{{ $item }} {{ $tone($path === '/gio-hang') }}" @if ($path === '/gio-hang') aria-current="page" @endif>
                <span class="relative">
                    <x-ui.icon name="o-shopping-cart" class="size-6" />
                    <span data-cart-count hidden class="absolute -right-2.5 -top-1.5 grid h-[18px] min-w-[18px] place-items-center rounded-full bg-sale px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white"></span>
                </span>
                Giỏ hàng
            </a>
        </li>
        <li>
            <a href="/tai-khoan" class="{{ $item }} {{ $tone(str_starts_with($path, '/tai-khoan')) }}" @if (str_starts_with($path, '/tai-khoan')) aria-current="page" @endif>
                <x-ui.icon name="o-user" class="size-6" />
                Tài khoản
            </a>
        </li>
    </ul>
</nav>
