{{--
    Product gallery: main slide (first image eager + fetchpriority high), thumbnails, arrows,
    keyboard and swipe (kernel `gallery` component), an optional video slide that loads the player
    only after a click (facade), and "Xem tất cả hình ảnh (N)" opening the lightbox.
    Needs $page (ProductPageData) and $product.
--}}
@php
    $images = $page->images;
    $video = $page->videoEmbedUrl;
    $slideCount = count($images) + ($video ? 1 : 0);
    $videoIndex = count($images);
    $poster = $images[0]['path'] ?? null;
@endphp

<div
    x-data="gallery({ count: {{ $slideCount }} })"
    x-on:keydown="onKeydown($event)"
    x-on:gallery-go.window="go($event.detail.index)"
    class="relative"
    data-gallery
>
    <div x-data="{ playing: false }" x-effect="if (index !== {{ $video ? $videoIndex : -1 }}) playing = false" class="contents">
        <div
            class="group/gallery relative aspect-square overflow-hidden rounded-lg border border-line bg-white sm:aspect-[5/4] lg:aspect-[4/3]"
            role="region"
            aria-roledescription="carousel"
            aria-label="Hình ảnh {{ $product->name }}"
            tabindex="0"
            x-on:touchstart.passive="onTouchStart($event)"
            x-on:touchend.passive="onTouchEnd($event)"
        >
            @foreach ($images as $index => $image)
                <div
                    data-gallery-slide
                    @if ($index > 0) x-cloak @endif
                    x-show="is({{ $index }})"
                    class="absolute inset-0 grid place-items-center"
                    role="group"
                    aria-roledescription="slide"
                    aria-label="{{ $index + 1 }} / {{ $slideCount }}"
                >
                    <button type="button" class="size-full cursor-zoom-in" x-on:click="$dispatch('open-lightbox', { index: {{ $index }} })" aria-label="Phóng to ảnh {{ $index + 1 }}">
                        <x-img
                            :src="$image['path']"
                            :alt="$image['alt']"
                            width="800"
                            height="800"
                            sizes="(min-width: 1280px) 760px, (min-width: 1024px) 56vw, 100vw"
                            :loading="$index === 0 ? 'eager' : 'lazy'"
                            :fetchpriority="$index === 0 ? 'high' : null"
                            class="size-full object-contain p-2 sm:p-4"
                        />
                    </button>
                </div>
            @endforeach

            @if ($video)
                <div data-gallery-slide x-cloak x-show="is({{ $videoIndex }})" class="absolute inset-0 bg-brand-dark" role="group" aria-roledescription="slide" aria-label="Video {{ $product->name }}">
                    <template x-if="playing">
                        <iframe
                            src="{{ $video }}"
                            title="Video giới thiệu {{ $product->name }}"
                            class="size-full"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                            allowfullscreen
                            referrerpolicy="strict-origin-when-cross-origin"
                        ></iframe>
                    </template>
                    <button
                        type="button"
                        x-show="!playing"
                        x-on:click="playing = true"
                        class="group/play relative grid size-full place-items-center overflow-hidden"
                        aria-label="Phát video giới thiệu {{ $product->name }}"
                    >
                        <x-img :src="$poster" alt="" width="800" height="800" sizes="(min-width: 1024px) 760px, 100vw" class="absolute inset-0 size-full object-contain opacity-40" />
                        <span class="relative grid size-18 place-items-center rounded-full bg-sale text-white shadow-pop transition-transform group-hover/play:scale-105">
                            <x-ui.icon name="s-play" class="ml-1 size-8" />
                        </span>
                        <span class="absolute inset-x-0 bottom-5 text-center text-sm font-semibold text-white">Xem video giới thiệu sản phẩm</span>
                    </button>
                </div>
            @endif

            @if ($slideCount > 1)
                <button type="button" x-on:click="prev()" class="absolute left-3 top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white/95 text-ink shadow-card ring-1 ring-line transition hover:bg-white hover:text-brand lg:opacity-0 lg:group-hover/gallery:opacity-100 lg:focus-visible:opacity-100" aria-label="Ảnh trước">
                    <x-ui.icon name="o-arrow-left" class="size-5" />
                </button>
                <button type="button" x-on:click="next()" class="absolute right-3 top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white/95 text-ink shadow-card ring-1 ring-line transition hover:bg-white hover:text-brand lg:opacity-0 lg:group-hover/gallery:opacity-100 lg:focus-visible:opacity-100" aria-label="Ảnh tiếp theo">
                    <x-ui.icon name="o-arrow-right" class="size-5" />
                </button>
                <span class="pointer-events-none absolute bottom-3 right-3 rounded-full bg-brand-dark/75 px-2.5 py-1 text-xs font-semibold tabular-nums text-white" aria-hidden="true">
                    <span x-text="index + 1">1</span>/{{ $slideCount }}
                </span>
            @endif

        </div>

        @if ($slideCount > 1)
            <div class="no-scrollbar mt-3 flex gap-2 overflow-x-auto scroll-smooth pb-1" aria-label="Chọn ảnh">
                @foreach ($images as $index => $image)
                    <button
                        type="button"
                        data-gallery-thumb="{{ $index }}"
                        x-on:click="go({{ $index }})"
                        x-bind:aria-current="is({{ $index }}) ? 'true' : 'false'"
                        @if ($index === 0) aria-current="true" @endif
                        class="relative size-16 shrink-0 overflow-hidden rounded-sm border-2 border-line bg-white p-0.5 transition-colors hover:border-brand/60 aria-[current=true]:border-brand sm:size-[72px]"
                        aria-label="Xem ảnh {{ $index + 1 }}"
                    >
                        <x-img :src="$image['path']" alt="" width="120" height="120" sizes="72px" class="size-full rounded-xs object-contain" />
                    </button>
                @endforeach
                @if ($video)
                    <button
                        type="button"
                        data-gallery-thumb="{{ $videoIndex }}"
                        x-on:click="go({{ $videoIndex }})"
                        x-bind:aria-current="is({{ $videoIndex }}) ? 'true' : 'false'"
                        class="relative grid size-16 shrink-0 place-items-center overflow-hidden rounded-sm border-2 border-line bg-brand-dark text-white transition-colors hover:border-brand/60 aria-[current=true]:border-brand sm:size-[72px]"
                        aria-label="Xem video"
                    >
                        <x-ui.icon name="s-play-circle" class="size-7" />
                        <span class="absolute inset-x-0 bottom-0.5 text-center text-[10px] font-semibold">Video</span>
                    </button>
                @endif
            </div>
        @endif

        <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1">
            @if (count($images) > 1)
            <button type="button" x-on:click="$dispatch('open-lightbox', { index: index < {{ count($images) }} ? index : 0 })" class="inline-flex min-h-11 items-center gap-2 text-[15px] font-semibold text-brand hover:text-ink">
                <x-ui.icon name="o-photo" class="size-5" />
                Xem tất cả hình ảnh ({{ count($images) }})
            </button>
            @endif
            @if ($video)
                <button type="button" x-on:click="go({{ $videoIndex }}); playing = true" class="inline-flex min-h-11 items-center gap-2 text-[15px] font-semibold text-brand hover:text-ink">
                    <x-ui.icon name="o-play-circle" class="size-5" />
                    Xem video sản phẩm
                </button>
            @endif
        </div>
    </div>
</div>
