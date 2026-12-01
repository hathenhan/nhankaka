{{--
    Product description (trusted CMS HTML) collapsed after a fixed height; the whole HTML is in the
    page (indexable), the button only lifts the height limit. Needs $page and $product.
--}}
<section id="tinh-nang" class="scroll-mt-20" aria-labelledby="mo-ta-title" x-data="{ open: false, long: true }" x-init="long = $refs.body.scrollHeight > 760">
    <h2 id="mo-ta-title" class="text-2xl sm:text-[2rem]">Thông tin sản phẩm</h2>

    @if (filled($product->short_description))
        <p class="mt-4 text-[17px] leading-relaxed text-ink-2">{{ $product->short_description }}</p>
    @endif

    @if (filled($product->description))
        <div class="relative mt-5">
            <div x-ref="body" class="overflow-hidden" x-bind:class="open || !long ? '' : 'max-h-[720px]'" style="max-height: 720px" x-bind:style="open || !long ? 'max-height: none' : ''">
                <x-ui.prose :html="$product->description" />
            </div>
            <div x-show="!open && long" class="pointer-events-none absolute inset-x-0 bottom-0 h-40 bg-linear-to-b from-white/0 to-white" aria-hidden="true"></div>
        </div>
        <div class="mt-4 text-center" x-show="long">
            <button type="button" x-on:click="open = !open; if (!open) $el.closest('section').scrollIntoView({ block: 'start' })" class="inline-flex min-h-12 items-center gap-2 rounded-full border border-brand bg-white px-6 text-[15px] font-semibold text-brand transition-colors hover:bg-lav" x-bind:aria-expanded="open ? 'true' : 'false'">
                <span x-text="open ? 'Thu gọn' : 'Xem thêm thông tin'">Xem thêm thông tin</span>
                <x-ui.icon name="o-chevron-down" class="size-4 transition-transform" x-bind:class="open && 'rotate-180'" />
            </button>
        </div>
    @endif
</section>
