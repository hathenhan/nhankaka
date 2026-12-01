{{--
    Product card for listings, rails and search results.

    @props
      product        App\Models\Product   loaded with Product::withCardData() (the card reads nothing else)
      mode           sale | rental        rental: "Thuê từ X/tháng" from the cheapest plan, links to the rental page
      heading        h2 | h3 | h4 | p     tag of the product name (default h3)
      loading        lazy | eager         image loading (default lazy)
      fetchpriority  high|null            set "high" on the one card image that is the LCP element
      sizes          string|null          `sizes` of the image; the default fits <x-product.grid>
      compare        bool                 show the compare button (default true)

    The whole card is clickable through one real link (the product name). Badges: discount percent,
    "Sản phẩm mẫu" (is_demo), "Hot Sale", "Trả góp 0%", "Cho thuê". Rating only with reviews, else the sold count when there is one.
    The compare button carries data-compare-id; window.Shop handles the click.
    Styling: the `p-card*` classes in resources/css/app.css (one short class per element, so a
    listing of 60 cards does not repeat the long utility lists 60 times).
--}}
@props([
    'product',
    'mode' => 'sale',
    'heading' => 'h3',
    'loading' => 'lazy',
    'fetchpriority' => null,
    'sizes' => null,
    'compare' => true,
])

@php
    use App\Services\Catalog\Pricing;
    use App\Support\Money;

    $rental = $mode === 'rental';
    $plan = null;

    if ($product->is_rentable) {
        // Explicit load, never a lazy one: a no-op after Product::withCardData().
        $product->loadMissing('minRentalPlan');
        $plan = $product->minRentalPlan;
    }

    $url = $rental ? ($product->rental_url ?? $product->url) : $product->url;
    $quote = app(Pricing::class)->quote($product);
    $highlights = array_slice(array_values(array_filter((array) $product->highlights, static fn ($item): bool => is_string($item) && trim($item) !== '')), 0, 3);
    $tag = in_array($heading, ['h2', 'h3', 'h4', 'p'], true) ? $heading : 'h3';
    $showDiscount = ! $rental && $quote->hasDiscount() && (int) $quote->discountPercent >= 1;
    // 356 → "356", 1240 → "1,2k", 25300 → "25k"
    $sold = $product->sold_count >= 10000
        ? number_format(intdiv($product->sold_count, 1000), 0, ',', '.').'k'
        : ($product->sold_count >= 1000 ? number_format(floor($product->sold_count / 100) / 10, 1, ',', '.').'k' : (string) $product->sold_count);
@endphp

{{-- Kept compact on purpose: a listing prints this markup dozens of times. --}}
<article data-product-id="{{ $product->getKey() }}" {{ $attributes->class('p-card group/card') }}>
<div class="p-card-media">
<x-img :src="$product->primaryImagePath()" :alt="$product->name" width="480" height="480" :sizes="$sizes ?? '(min-width: 1280px) 304px, (min-width: 1024px) 23vw, (min-width: 768px) 31vw, 46vw'" :loading="$loading" :fetchpriority="$fetchpriority" class="p-card-img" />
<div class="p-card-badges">
<div class="flex flex-col items-start gap-1">
@if ($showDiscount)<x-ui.badge tone="sale">-{{ $quote->discountPercent }}%</x-ui.badge>@endif
@if ($product->is_demo)<x-ui.badge tone="neutral" size="sm">Sản phẩm mẫu</x-ui.badge>@endif
@if (! $rental && $quote->isFlashSale)<x-ui.badge tone="cta" size="sm"><x-ui.icon name="s-bolt" class="size-3" />Flash sale</x-ui.badge>@endif
</div>
<div class="flex flex-col items-end gap-1">
@if ($product->is_hot_sale)<x-ui.badge tone="brand">Hot Sale</x-ui.badge>@endif
{{-- Narrow phone cards keep one perk badge next to the discount. --}}
@if (! $rental && $product->installment_available)<x-ui.badge tone="brand" @class(['max-sm:hidden' => $product->is_hot_sale])>Trả góp 0%</x-ui.badge>@endif
@if ($plan)<x-ui.badge tone="cta">Cho thuê</x-ui.badge>@endif
</div>
</div>
</div>
<div class="p-card-body">
<{{ $tag }} class="p-card-title"><a href="{{ $url }}" class="p-card-link">{{ $product->name }}</a></{{ $tag }}>
@if ($highlights !== [])
<ul class="p-card-chips" aria-label="Điểm nổi bật">@foreach ($highlights as $highlight)<li>{{ $highlight }}</li>@endforeach</ul>
@endif
<div class="mt-auto pt-1">
@if ($rental && $plan)
<p class="leading-tight"><span class="block text-xs font-medium text-muted">Thuê từ</span> <span class="font-display text-lg font-bold tracking-tight text-sale sm:text-xl">{{ Money::format($plan->price_per_unit) }}</span><span class="text-sm font-medium text-ink-2">/{{ $plan->unit->unitLabel() }}</span></p>
@elseif ($rental)
<p class="font-display text-lg font-bold leading-tight text-brand">Liên hệ báo giá thuê</p>
@else
<x-product.price :quote="$quote" />
@endif
</div>
<div class="p-card-meta">
@if ($product->rating_count > 0)
<x-ui.rating :value="$product->rating_avg" :count="$product->rating_count" size="sm" />
@elseif ($product->sold_count > 0)
<span class="whitespace-nowrap">Đã bán {{ $sold }}</span>
@elseif ($rental && $plan && $plan->min_duration > 1)
<span class="whitespace-nowrap">Tối thiểu {{ $plan->min_duration }} {{ $plan->unit->unitLabel() }}</span>
@else
<span></span>
@endif
@if ($compare)
<button type="button" data-compare-id="{{ $product->getKey() }}" aria-pressed="false" aria-label="So sánh {{ $product->name }}" class="p-card-cmp group/cmp"><x-ui.icon name="o-scale" class="size-4 group-aria-pressed/cmp:hidden" /><x-ui.icon name="o-check-circle" class="hidden size-4 group-aria-pressed/cmp:block" /><span>So sánh</span></button>
@endif
</div>
</div>
</article>
