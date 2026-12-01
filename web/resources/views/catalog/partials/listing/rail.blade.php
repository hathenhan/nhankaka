{{--
    Horizontal product rail: scrolls with snap points on phones; from lg a plain grid, or (scroll = true)
    one scrolling row of four cards with previous / next buttons.

    Variables: $products (iterable<Product> with card data), $mode ('sale'|'rental', optional),
               $eager (int, optional: leading cards loaded eagerly), $cols (4|5, optional), $scroll (bool, optional)
--}}
@php
    $mode ??= 'sale';
    $eager ??= 0;
    $cols ??= 4;
    $scroll ??= false;
@endphp

<div @if ($scroll) x-data="railScroller" @endif class="group/rail relative">
    <div x-ref="track" @class([
        'no-scrollbar -mx-(--gutter) overflow-x-auto px-(--gutter)',
        'lg:mx-0 lg:overflow-visible lg:px-0' => ! $scroll,
        'lg:mx-0 lg:snap-x lg:snap-mandatory lg:px-0 lg:scroll-smooth' => $scroll,
    ])>
        <ul @class([
            'grid snap-x snap-mandatory auto-cols-[46%] grid-flow-col gap-3 sm:auto-cols-[31%] lg:gap-5',
            'lg:auto-cols-[calc((100%-3*1.25rem)/4)]' => $scroll,
            'lg:grid-flow-row lg:auto-cols-auto' => ! $scroll,
            'lg:grid-cols-4' => ! $scroll && (int) $cols === 4,
            'lg:grid-cols-4 xl:grid-cols-5' => ! $scroll && (int) $cols === 5,
        ])>
            @foreach ($products as $product)
                <li class="snap-start">
                    <x-product.card
                        :product="$product"
                        :mode="$mode"
                        :loading="$loop->index < $eager ? 'eager' : 'lazy'"
                        :fetchpriority="$eager > 0 && $loop->first ? 'high' : null"
                        sizes="(min-width: 1280px) 304px, (min-width: 1024px) 23vw, (min-width: 640px) 31vw, 46vw"
                    />
                </li>
            @endforeach
        </ul>
    </div>

    @if ($scroll)
        <button type="button" x-on:click="scrollBy(-1)" x-show="canPrev" x-cloak class="absolute -left-4 top-[38%] z-10 hidden size-11 place-items-center rounded-full border border-line bg-white text-ink shadow-pop hover:text-brand lg:grid" aria-label="Xem sản phẩm trước">
            <x-ui.icon name="o-chevron-left" class="size-5" />
        </button>
        <button type="button" x-on:click="scrollBy(1)" x-show="canNext" x-cloak class="absolute -right-4 top-[38%] z-10 hidden size-11 place-items-center rounded-full border border-line bg-white text-ink shadow-pop hover:text-brand lg:grid" aria-label="Xem sản phẩm tiếp theo">
            <x-ui.icon name="o-chevron-right" class="size-5" />
        </button>
    @endif
</div>
