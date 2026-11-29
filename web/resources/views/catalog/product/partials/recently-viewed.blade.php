{{--
    "Sản phẩm đã xem": filled from Shop.recentlyViewed in the browser (the HTML is the same for every
    visitor); hidden while the list is empty. Needs $product.
--}}
<section class="site-container mt-12 lg:mt-16" x-data="recentlyViewed(@js($product->getKey()))" x-show="items.length > 0" x-cloak aria-labelledby="da-xem-title">
    <div class="flex items-end justify-between gap-4">
        <h2 id="da-xem-title" class="text-2xl sm:text-[2rem]">Sản phẩm đã xem</h2>
        <button type="button" x-on:click="clear()" class="inline-flex min-h-11 items-center text-sm font-semibold text-muted hover:text-sale">Xoá lịch sử</button>
    </div>
    <ul class="no-scrollbar -mx-(--gutter) mt-5 flex snap-x gap-3 overflow-x-auto px-(--gutter) pb-2 lg:gap-4">
        <template x-for="item in items" :key="item.id">
            <li class="w-36 shrink-0 snap-start sm:w-44">
                <a :href="item.url" class="group/rv flex h-full flex-col overflow-hidden rounded-md border border-line bg-white transition-shadow hover:shadow-card">
                    <span class="block aspect-square bg-linear-to-b from-white to-lav p-2">
                        <img :src="item.image || '/images/placeholder.svg'" :alt="item.name" width="240" height="240" loading="lazy" decoding="async" class="size-full object-contain">
                    </span>
                    <span class="flex flex-1 flex-col gap-1 p-2.5">
                        <span class="line-clamp-2 text-[13px] font-semibold leading-snug text-ink group-hover/rv:text-brand" x-text="item.name"></span>
                        <span class="mt-auto text-sm font-bold text-sale" x-text="item.price_text"></span>
                    </span>
                </a>
            </li>
        </template>
    </ul>
</section>
