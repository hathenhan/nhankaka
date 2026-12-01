{{--
    Title block of the buy column: h1, highlight chips, rating summary (only with approved reviews),
    SKU and the compare button. Needs $page and $product.
--}}
@php
    $chips = array_slice(array_values(array_filter((array) $product->highlights, static fn ($item): bool => is_string($item) && trim($item) !== '')), 0, 6);
@endphp

<div>
    @if ($product->brand)
        <p class="mb-1.5 text-xs font-bold uppercase tracking-[0.14em] text-brand">{{ $product->brand->name }}</p>
    @endif

    @if ($product->is_demo)
        <p class="mb-2">
            <x-ui.badge tone="neutral" title="Thông số và giá minh họa, cập nhật trước khi mở bán">Sản phẩm mẫu – thông số minh họa</x-ui.badge>
        </p>
    @endif

    <h1 class="text-[1.625rem] leading-tight sm:text-3xl lg:text-[2rem]">{{ $page->heading }}</h1>

    @if ($chips !== [])
        <ul class="mt-3 flex flex-wrap gap-2" aria-label="Điểm nổi bật">
            @foreach ($chips as $chip)
                <li class="rounded-xs bg-lav px-2.5 py-1 text-[13px] font-medium text-ink-2">{{ $chip }}</li>
            @endforeach
        </ul>
    @endif

    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
        @if ($page->hasReviews())
            <a href="#danh-gia" class="inline-flex min-h-11 items-center gap-1.5 hover:underline">
                <x-ui.rating :value="$product->rating_avg" stars size="sm" />
                <span class="text-muted">{{ number_format($page->reviewTotal, 0, ',', '.') }} đánh giá</span>
            </a>
        @endif
        @if ($product->sold_count > 0)
            <span class="text-muted">Đã bán {{ number_format($product->sold_count, 0, ',', '.') }}</span>
        @endif
        @if ($product->sku)
            <span class="text-muted">Mã: <span class="font-medium text-ink-2">{{ $product->sku }}</span></span>
        @endif
        <button
            type="button"
            data-compare-id="{{ $product->getKey() }}"
            aria-pressed="false"
            class="group/cmp inline-flex min-h-11 items-center gap-1 font-semibold text-brand hover:text-ink"
        >
            <x-ui.icon name="o-plus" class="size-4 group-aria-pressed/cmp:hidden" />
            <x-ui.icon name="o-check" class="hidden size-4 group-aria-pressed/cmp:block" />
            <span class="group-aria-pressed/cmp:hidden">So sánh</span>
            <span class="hidden group-aria-pressed/cmp:inline">Đã thêm so sánh</span>
        </button>
    </div>
</div>
