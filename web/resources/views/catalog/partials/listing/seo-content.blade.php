{{--
    Long CMS copy below a listing, collapsed behind "Xem thêm" (the whole text stays in the HTML).

    Variables: $html (string|null), $title (string|null)
--}}
@if (filled($html))
    <section class="site-container py-8 lg:py-12" aria-labelledby="seo-content-title">
        <div x-data="{ expanded: false }" class="relative rounded-lg border border-line bg-white p-5 sm:p-8">
            <h2 id="seo-content-title" class="sr-only">{{ $title ?? 'Thông tin thêm' }}</h2>
            <div class="max-h-[22rem] overflow-hidden" x-bind:style="expanded ? 'max-height:none' : ''" id="seo-content-body">
                <x-ui.prose :html="$html" />
            </div>
            <div x-show="!expanded" class="pointer-events-none absolute inset-x-5 bottom-20 h-24 bg-linear-to-t from-white to-white/0 sm:inset-x-8" aria-hidden="true"></div>
            <div class="mt-4 flex justify-center">
                <button type="button" x-on:click="expanded = !expanded" x-bind:aria-expanded="expanded" aria-controls="seo-content-body" class="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-brand/40 px-5 text-sm font-semibold text-brand hover:bg-lav">
                    <span x-text="expanded ? 'Thu gọn' : 'Xem thêm'">Xem thêm</span>
                    <x-ui.icon name="o-chevron-down" class="size-4 transition-transform" x-bind:class="expanded && 'rotate-180'" />
                </button>
            </div>
        </div>
    </section>
@endif
