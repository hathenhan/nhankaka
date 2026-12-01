{{--
    Cart page (/gio-hang): never cached, noindex. Data: Sales\CartController::show().
    Variables: $seo, $lines (array<string, CartLine>), $totals (CartTotals), $coupon (Coupon|null), $notices (list<string>)

    The part inside [data-cart-content] is re-rendered by the server after every change
    (partials/content) and swapped in by the `cartPage` Alpine component (resources/js/modules/sales.js).
--}}
@php
    $flashNotices = array_merge((array) session('cart_notices', []), $notices);
@endphp

<x-layouts.app :seo="$seo" :bottom-bar="false" :floating="false">
    <div class="site-container pb-12 pt-1 lg:pb-16" x-data="cartPage()">
        <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['Giỏ hàng', null]]" />

        <div class="mt-2 flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
            <h1 class="font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl">Giỏ hàng của bạn</h1>
            <a href="/" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-brand hover:text-ink">
                <x-ui.icon name="o-arrow-left" class="size-4" />
                Tiếp tục xem sản phẩm
            </a>
        </div>

        @if (session('cart_error'))
            <x-ui.alert type="error" class="mt-4">{{ session('cart_error') }}</x-ui.alert>
        @endif

        @if ($errors->any())
            <x-ui.alert type="error" class="mt-4">{{ $errors->first() }}</x-ui.alert>
        @endif

        @if (session('cart_status'))
            <x-ui.alert type="success" class="mt-4" dismissible>{{ session('cart_status') }}</x-ui.alert>
        @endif

        <div class="mt-5" data-cart-content x-ref="content" x-bind:aria-busy="busy">
            @include('sales.cart.partials.content', ['notices' => $flashNotices])
        </div>
    </div>
</x-layouts.app>
