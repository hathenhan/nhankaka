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

<article
    data-product-id="{{ $product->getKey() }}"
    {{ $attributes->class('group/card relative flex h-full flex-col overflow-hidden rounded-md border border-line bg-white transition-[border-color,box-shadow] duration-200 hover:border-line-2 hover:shadow-card has-[a:focus-visible]:border-brand') }}
>
    <div class="relative aspect-square overflow-hidden bg-linear-to-b from-white to-lav">
        <x-img
            :src="$product->primaryImagePath()"
            :alt="$product->name"
            width="480"
            height="480"
            :sizes="$sizes ?? '(min-width: 1280px) 304px, (min-width: 1024px) 23vw, (min-width: 768px) 31vw, 46vw'"
            :loading="$loading"
            :fetchpriority="$fetchpriority"
            class="size-full object-contain p-2 mix-blend-multiply transition-transform duration-300 group-hover/card:scale-[1.04] sm:p-3"
        />

        <div class="pointer-events-none absolute inset-x-2 top-2 flex items-start justify-between gap-1 sm:inset-x-3 sm:top-3">
            <div class="flex flex-col items-start gap-1">
                @if ($showDiscount)
                    <x-ui.badge tone="sale">-{{ $quote->discountPercent }}%</x-ui.badge>
                @endif
                @if ($product->is_demo)
                    <x-ui.badge tone="neutral" size="sm">Sản phẩm mẫu</x-ui.badge>
                @endif
                @if (! $rental && $quote->isFlashSale)
                    <x-ui.badge tone="cta" size="sm"><x-heroicon-s-bolt class="size-3" />Flash sale</x-ui.badge>
                @endif
            </div>
            <div class="flex flex-col items-end gap-1">
                @if ($product->is_hot_sale)
                    <x-ui.badge tone="brand">Hot Sale</x-ui.badge>
                @endif
                @if (! $rental && $product->installment_available)
                    {{-- Narrow phone cards keep one perk badge next to the discount. --}}
                    <x-ui.badge tone="brand" @class(['max-sm:hidden' => $product->is_hot_sale])>Trả góp 0%</x-ui.badge>
                @endif
                @if ($plan)
                    <x-ui.badge tone="cta">Cho thuê</x-ui.badge>
                @endif
            </div>
        </div>
    </div>

    <div class="flex flex-1 flex-col gap-2 p-3 sm:p-4">
        <{{ $tag }} class="font-sans text-sm font-semibold leading-snug tracking-normal text-ink sm:text-[15px]">
            <a href="{{ $url }}" class="line-clamp-2 outline-none after:absolute after:inset-0 after:content-[''] group-hover/card:text-brand">{{ $product->name }}</a>
        </{{ $tag }}>

        @if ($highlights !== [])
            <ul class="flex max-h-6 flex-wrap gap-1 overflow-hidden" aria-label="Điểm nổi bật">
                @foreach ($highlights as $highlight)
                    <li class="h-6 max-w-full truncate rounded-xs bg-lav px-2 text-[11px] font-medium leading-6 text-ink-2 sm:text-xs sm:leading-6">{{ $highlight }}</li>
                @endforeach
            </ul>
        @endif

        <div class="mt-auto pt-1">
            @if ($rental && $plan)
                <p class="leading-tight">
                    <span class="block text-xs font-medium text-muted">Thuê từ</span>
                    <span class="font-display text-lg font-bold tracking-tight text-sale sm:text-xl">{{ Money::format($plan->price_per_unit) }}</span><span class="text-sm font-medium text-ink-2">/{{ $plan->unit->unitLabel() }}</span>
                </p>
            @elseif ($rental)
                <p class="font-display text-lg font-bold leading-tight text-brand">Liên hệ báo giá thuê</p>
            @else
                <x-product.price :quote="$quote" />
            @endif
        </div>

        <div class="flex min-h-6 items-center justify-between gap-2 text-xs text-muted">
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
                <button
                    type="button"
                    data-compare-id="{{ $product->getKey() }}"
                    aria-pressed="false"
                    aria-label="So sánh {{ $product->name }}"
                    class="group/cmp relative z-10 -my-2.5 -mr-2 inline-flex min-h-11 shrink-0 items-center gap-1 rounded-sm px-2 text-xs font-semibold text-brand hover:bg-lav aria-pressed:text-ok"
                >
                    <x-heroicon-o-scale class="size-4 group-aria-pressed/cmp:hidden" />
                    <x-heroicon-o-check-circle class="hidden size-4 group-aria-pressed/cmp:block" />
                    <span>So sánh</span>
                </button>
            @endif
        </div>
    </div>
</article>
