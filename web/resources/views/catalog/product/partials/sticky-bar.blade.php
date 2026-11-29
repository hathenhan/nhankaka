{{--
    Mobile sticky buy bar: appears once the main CTA (#buy-cta) has been scrolled past (not before it is reached), sits above the
    layout's bottom navigation, shows the price and the main action. Needs $page and $product.
--}}
@php
    use App\Support\Money;

    $quote = $page->quote;
    $onRequest = $quote->onRequest || $quote->price <= 0 || ! $product->allows_sale;
@endphp

<div
    x-data="{ past: false, check() { const cta = document.getElementById('buy-cta'); this.past = cta ? cta.getBoundingClientRect().bottom < 0 : false } }"
    x-init="check()"
    x-on:scroll.window.throttle.150ms="check()"
    x-on:resize.window.throttle.300ms="check()"
    class="contents"
>
<div
    x-data="stickyBar('#buy-cta')"
    x-show="visible && past"
    x-cloak
    x-transition:enter="transition duration-200 ease-out"
    x-transition:enter-start="translate-y-full opacity-0"
    x-transition:enter-end="translate-y-0 opacity-100"
    class="fixed inset-x-0 bottom-[calc(var(--bottom-bar-h)+env(safe-area-inset-bottom,0px))] z-30 border-t border-line bg-white/95 px-4 py-2.5 shadow-[0_-8px_24px_-16px_rgb(30_17_64/0.35)] backdrop-blur lg:hidden print:hidden"
>
    <div class="mx-auto flex max-w-xl items-center gap-3">
        <div class="min-w-0 flex-1 leading-tight">
            <p class="truncate text-[13px] font-medium text-ink-2">{{ $product->name }}</p>
            @if ($page->rentalFirst && $product->minRentalPlan)
                <p class="font-display text-lg font-bold text-sale">Từ {{ Money::format($product->minRentalPlan->price_per_unit) }}<span class="text-sm font-medium text-ink-2">/{{ $product->minRentalPlan->unit->unitLabel() }}</span></p>
            @elseif ($onRequest)
                <p class="font-display text-lg font-bold text-brand">Liên hệ báo giá</p>
            @else
                <p class="font-display text-lg font-bold text-sale" data-sticky-price>{{ Money::format($quote->price) }}</p>
            @endif
        </div>
        @if ($page->rentalFirst)
            <x-ui.button type="submit" form="rental-form" variant="cta" size="md" class="shrink-0 font-bold">Đặt thuê ngay</x-ui.button>
        @elseif ($page->canBuy())
            <x-ui.button type="submit" form="buy-form" variant="cta" size="md" class="shrink-0 font-bold">Mua ngay</x-ui.button>
        @elseif ($quote->onRequest || $quote->price <= 0)
            <x-ui.button :href="'/bao-gia?'.http_build_query(['product' => $product->slug])" variant="cta" size="md" class="shrink-0 font-bold">Yêu cầu báo giá</x-ui.button>
        @else
            <x-ui.button type="button" variant="cta" size="md" class="shrink-0 font-bold" data-modal-open="callback" data-product-id="{{ $product->getKey() }}" data-source="product-page">Gọi lại cho tôi</x-ui.button>
        @endif
    </div>
</div>
</div>
