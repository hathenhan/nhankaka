{{--
    Price block: selling price in red, struck-through list price, optional discount badge.

    @props
      quote     App\Services\Catalog\PriceQuote|null   an already computed quote, or …
      product   App\Models\Product|null                … a product (quoted through App\Services\Catalog\Pricing;
                                                       load it with Product::withCardData() in listings)
      variant   App\Models\ProductVariant|null         variant to quote the product for
      size      sm | md | lg | xl                      sm/md for cards, lg/xl for the product page
      discount  bool                                   show the "-30%" badge next to the price (default false)
    A price-on-request product shows "Liên hệ báo giá".
--}}
@props(['quote' => null, 'product' => null, 'variant' => null, 'size' => 'md', 'discount' => false])

@php
    use App\Services\Catalog\PriceQuote;
    use App\Services\Catalog\Pricing;
    use App\Support\Money;

    if (! $quote instanceof PriceQuote && $product !== null) {
        $quote = app(Pricing::class)->quote($product, $variant);
    }

    $now = ['sm' => 'text-base', 'md' => 'text-lg sm:text-xl', 'lg' => 'text-2xl sm:text-[1.75rem]', 'xl' => 'text-[2rem] sm:text-[2.5rem]'][$size] ?? 'text-lg';
    $old = ['sm' => 'text-xs', 'md' => 'text-[13px]', 'lg' => 'text-base', 'xl' => 'text-lg'][$size] ?? 'text-[13px]';
    $onRequest = $quote === null || $quote->onRequest || $quote->price <= 0;
@endphp

<p {{ $attributes->class('flex flex-wrap items-baseline gap-x-2 gap-y-0.5 leading-tight') }}>
    @if ($onRequest)
        <span class="font-display font-bold text-brand {{ $now }}">Liên hệ báo giá</span>
    @else
        <span class="sr-only">Giá bán:</span>
        <span class="font-display font-bold tracking-tight text-sale {{ $now }}">{{ Money::format($quote->price) }}</span>
        @if ($quote->hasDiscount())
            <span class="sr-only">Giá niêm yết:</span>
            <del class="text-muted {{ $old }}">{{ Money::format($quote->listPrice) }}</del>
            @if ($discount && $quote->discountPercent)
                <x-ui.badge tone="sale" :size="in_array($size, ['lg', 'xl'], true) ? 'md' : 'sm'" class="self-center">-{{ $quote->discountPercent }}%</x-ui.badge>
            @endif
        @endif
    @endif
</p>
