{{--
    Full-screen image viewer opened by the gallery ("Xem tất cả hình ảnh", click on a slide):
    large image, arrows, keyboard, swipe and a thumbnail strip. Images load only once it opens.
    Needs $page and $product.
--}}
<div
    x-data="productLightbox({ count: {{ count($page->images) }} })"
    x-on:open-lightbox.window="show($event.detail.index)"
    x-on:keydown="onKeydown($event)"
    x-show="open"
    x-cloak
    x-transition.opacity
    class="fixed inset-0 z-[65] flex flex-col bg-brand-dark/95 text-white on-dark"
    role="dialog"
    aria-modal="true"
    aria-label="Hình ảnh {{ $product->name }}"
>
    <div class="flex items-center justify-between gap-4 px-4 py-3">
        <p class="min-w-0 truncate text-sm font-semibold"><span x-text="index + 1"></span>/{{ count($page->images) }} · {{ $product->name }}</p>
        <button type="button" x-ref="close" x-on:click="close()" class="grid size-11 shrink-0 place-items-center rounded-full bg-white/10 hover:bg-white/20" aria-label="Đóng">
            <x-ui.icon name="o-x-mark" class="size-6" />
        </button>
    </div>

    <div class="relative min-h-0 flex-1" x-on:touchstart.passive="onTouchStart($event)" x-on:touchend.passive="onTouchEnd($event)">
        <template x-if="open">
            <div class="absolute inset-0">
                @foreach ($page->images as $index => $image)
                    <div x-show="index === {{ $index }}" class="absolute inset-0 grid place-items-center p-2 sm:p-6">
                        <x-img :src="$image['path']" :alt="$image['alt']" width="1320" height="1320" sizes="100vw" class="max-h-full w-auto max-w-full object-contain" />
                    </div>
                @endforeach
            </div>
        </template>
        @if (count($page->images) > 1)
            <button type="button" x-on:click="prev()" class="absolute left-2 top-1/2 grid size-12 -translate-y-1/2 place-items-center rounded-full bg-white/10 hover:bg-white/20 sm:left-6" aria-label="Ảnh trước">
                <x-ui.icon name="o-arrow-left" class="size-6" />
            </button>
            <button type="button" x-on:click="next()" class="absolute right-2 top-1/2 grid size-12 -translate-y-1/2 place-items-center rounded-full bg-white/10 hover:bg-white/20 sm:right-6" aria-label="Ảnh tiếp theo">
                <x-ui.icon name="o-arrow-right" class="size-6" />
            </button>
        @endif
    </div>

    @if (count($page->images) > 1)
        <template x-if="open">
            <div class="no-scrollbar flex justify-start gap-2 overflow-x-auto px-4 py-3 sm:justify-center">
                @foreach ($page->images as $index => $image)
                    <button type="button" x-on:click="index = {{ $index }}" x-bind:aria-current="index === {{ $index }} ? 'true' : 'false'" class="size-14 shrink-0 overflow-hidden rounded-xs border-2 border-transparent bg-white opacity-60 transition hover:opacity-100 aria-[current=true]:border-cta aria-[current=true]:opacity-100" aria-label="Ảnh {{ $index + 1 }}">
                        <x-img :src="$image['path']" alt="" width="120" height="120" sizes="56px" class="size-full object-contain" />
                    </button>
                @endforeach
            </div>
        </template>
    @endif
</div>
