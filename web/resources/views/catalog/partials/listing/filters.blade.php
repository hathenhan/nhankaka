{{--
    Filter sidebar (desktop) / drawer (below lg) of a listing. One GET form; resources/js/modules/catalog-browse.js
    rewrites the submission to the canonical comma form (?con-lan=4d,5d). Without JavaScript the form posts
    arrays (?con-lan[]=4d), which the server reads as well.

    Variables: $facets (FacetBuilder::build()), $filters (ListingFilters), $baseUrl, $total (int)
--}}
@php
    $hasFacets = $facets['groups'] !== [] || $facets['brands'] !== [] || $facets['prices'] !== [];
@endphp

@if ($hasFacets)
    <div
        x-data="filterDrawer({ name: 'filters', autoSubmit: true })"
        x-on:change="onChange($event)"
        x-on:keydown="open && onKeydown($event)"
        class="lg:sticky lg:top-4 lg:self-start"
    >
        <div x-show="open" x-cloak x-transition.opacity x-on:click="hide()" class="fixed inset-0 z-[55] bg-brand-dark/60 lg:hidden" aria-hidden="true"></div>

        <div
            id="listing-filters"
            x-ref="panel"
            tabindex="-1"
            x-bind:style="open ? 'display:flex' : ''"
            x-bind:role="open ? 'dialog' : null"
            x-bind:aria-modal="open ? 'true' : null"
            aria-label="Bộ lọc sản phẩm"
            class="outline-none max-lg:fixed max-lg:inset-y-0 max-lg:right-0 max-lg:z-[56] max-lg:hidden max-lg:w-[min(24rem,92vw)] max-lg:flex-col max-lg:bg-white max-lg:shadow-pop lg:rounded-md lg:border lg:border-line lg:bg-white"
        >
            <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-2.5 lg:py-3">
                <p class="flex items-center gap-2 font-display text-lg font-bold text-ink">
                    <x-ui.icon name="o-adjustments-horizontal" class="size-5 text-brand" />
                    Bộ lọc
                </p>
                <button type="button" x-on:click="hide()" class="-mr-1.5 grid size-11 place-items-center rounded-full text-ink hover:bg-lav lg:hidden" aria-label="Đóng bộ lọc">
                    <x-ui.icon name="o-x-mark" class="size-6" />
                </button>
                @if ($filters->isFiltered())
                    <a href="{{ $filters->isDefaultSort() ? $baseUrl : $baseUrl.'?sort='.$filters->sort }}#san-pham" class="hidden min-h-11 items-center text-sm font-semibold text-sale hover:underline lg:inline-flex">Xóa lọc</a>
                @endif
            </div>

            <form
                x-ref="form"
                method="get"
                action="{{ $baseUrl }}#san-pham"
                data-listing-filters
                class="flex-1 overflow-y-auto overscroll-contain"
            >
                @unless ($filters->isDefaultSort())
                    <div data-filter-ignore><input type="hidden" name="sort" value="{{ $filters->sort }}"></div>
                @endunless

                @if ($facets['prices'] !== [])
                    <fieldset class="border-b border-line px-4 py-4">
                        <legend class="float-left mb-2 w-full text-sm font-bold uppercase tracking-wide text-ink-2">Khoảng giá</legend>
                        <div class="clear-both grid gap-0.5">
                            @foreach ($facets['prices'] as $bucket)
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-sm px-2 text-[15px] text-ink hover:bg-lav has-checked:font-semibold has-checked:text-brand lg:min-h-9">
                                    <input type="radio" name="gia" value="{{ $bucket['key'] }}" @checked($bucket['selected']) class="size-4.5 shrink-0 accent-brand">
                                    <span class="flex-1">{{ $bucket['label'] }}</span>
                                    <span class="text-xs text-muted">{{ $bucket['count'] }}</span>
                                </label>
                            @endforeach
                            @if ($filters->price !== null)
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-sm px-2 text-[15px] text-muted hover:bg-lav lg:min-h-9">
                                    <input type="radio" name="gia" value="" class="size-4.5 shrink-0 accent-brand">
                                    <span>Mọi mức giá</span>
                                </label>
                            @endif
                        </div>
                    </fieldset>
                @endif

                @foreach ($facets['groups'] as $group)
                    <fieldset class="border-b border-line px-4 py-4">
                        <legend class="float-left mb-2 w-full text-sm font-bold uppercase tracking-wide text-ink-2">{{ $group['name'] }}</legend>
                        <div class="clear-both grid gap-0.5">
                            @foreach ($group['options'] as $option)
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-sm px-2 text-[15px] text-ink hover:bg-lav has-checked:font-semibold has-checked:text-brand lg:min-h-9">
                                    <input type="checkbox" name="{{ $group['code'] }}[]" value="{{ $option['slug'] }}" @checked($option['selected']) class="size-4.5 shrink-0 rounded-xs accent-brand">
                                    <span class="flex-1">{{ $option['name'] }}</span>
                                    <span class="text-xs text-muted">{{ $option['count'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach

                @if ($facets['brands'] !== [])
                    <fieldset class="border-b border-line px-4 py-4 last:border-b-0">
                        <legend class="float-left mb-2 w-full text-sm font-bold uppercase tracking-wide text-ink-2">Thương hiệu</legend>
                        <div class="clear-both grid gap-0.5">
                            @foreach ($facets['brands'] as $brand)
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-sm px-2 text-[15px] text-ink hover:bg-lav has-checked:font-semibold has-checked:text-brand lg:min-h-9">
                                    <input type="checkbox" name="thuong-hieu[]" value="{{ $brand['slug'] }}" @checked($brand['selected']) class="size-4.5 shrink-0 rounded-xs accent-brand">
                                    <span class="flex-1">{{ $brand['name'] }}</span>
                                    <span class="text-xs text-muted">{{ $brand['count'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <noscript>
                    <div class="p-4"><button type="submit" class="w-full rounded-sm bg-brand px-4 py-3 font-semibold text-white">Áp dụng bộ lọc</button></div>
                </noscript>
            </form>

            <div class="flex gap-3 border-t border-line bg-white p-4 pb-[calc(1rem+env(safe-area-inset-bottom,0px))] lg:hidden">
                <x-ui.button variant="outline" x-on:click="clear()" class="flex-1">Xóa lọc</x-ui.button>
                <x-ui.button variant="primary" x-on:click="submit()" class="flex-[2]">Xem kết quả</x-ui.button>
            </div>
        </div>
    </div>
@endif
