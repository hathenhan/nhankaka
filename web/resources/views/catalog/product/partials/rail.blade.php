{{--
    Horizontal product rail: scroll-snap row of <x-product.card> on phones, 4 per view from lg, with
    arrow buttons. Needs $id, $title, $subtitle, $products (withCardData relations loaded), $mode.
--}}
<div x-data="{ atStart: true, atEnd: false, sync() { const el = this.$refs.track; this.atStart = el.scrollLeft < 8; this.atEnd = el.scrollLeft + el.clientWidth >= el.scrollWidth - 8 } }" x-init="sync()">
    <div class="flex items-end justify-between gap-4">
        <div>
            <h2 id="{{ $id }}-title" class="text-2xl sm:text-[2rem]">{{ $title }}</h2>
            @if ($subtitle)
                <p class="mt-1.5 text-[15px] text-muted">{{ $subtitle }}</p>
            @endif
        </div>
        @if ($products->count() > 2)
            <div class="hidden shrink-0 gap-2 sm:flex">
                <button type="button" x-on:click="$refs.track.scrollBy({ left: -$refs.track.clientWidth * 0.9, behavior: 'smooth' })" x-bind:disabled="atStart" class="grid size-11 place-items-center rounded-full border border-line-2 bg-white text-ink transition hover:border-brand hover:text-brand disabled:opacity-40" aria-label="Xem sản phẩm trước">
                    <x-ui.icon name="o-arrow-left" class="size-5" />
                </button>
                <button type="button" x-on:click="$refs.track.scrollBy({ left: $refs.track.clientWidth * 0.9, behavior: 'smooth' })" x-bind:disabled="atEnd" class="grid size-11 place-items-center rounded-full border border-line-2 bg-white text-ink transition hover:border-brand hover:text-brand disabled:opacity-40" aria-label="Xem sản phẩm tiếp theo">
                    <x-ui.icon name="o-arrow-right" class="size-5" />
                </button>
            </div>
        @endif
    </div>

    <ul x-ref="track" x-on:scroll.debounce.100ms="sync()" class="no-scrollbar -mx-(--gutter) mt-5 flex snap-x snap-mandatory scroll-px-(--gutter) gap-3 overflow-x-auto px-(--gutter) pb-2 lg:gap-5">
        @foreach ($products as $item)
            <li class="w-[calc((100%-0.75rem)/2.15)] shrink-0 snap-start md:w-[calc((100%-1.5rem)/3.2)] lg:w-[calc((100%-3.75rem)/4)]">
                <x-product.card :product="$item" :mode="$mode" sizes="(min-width: 1024px) 304px, (min-width: 768px) 31vw, 46vw" />
            </li>
        @endforeach
    </ul>
</div>
