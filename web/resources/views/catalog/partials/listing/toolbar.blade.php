{{--
    Result count, sort order and (below lg) the button that opens the filter drawer.

    Variables: $products (LengthAwarePaginator), $filters (ListingFilters), $sorts (value => label), $baseUrl,
               $withFilterButton (bool), $extraQuery (array, optional: kept parameters such as q)
--}}
@php
    $extraQuery ??= [];
    $active = $filters->activeCount();
@endphp

<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
    <p class="text-[15px] text-muted" role="status">
        <strong class="font-semibold text-ink">{{ number_format($products->total(), 0, ',', '.') }}</strong> sản phẩm
    </p>

    <div class="flex w-full items-center gap-2 sm:w-auto">
        @if ($withFilterButton)
            <button type="button" data-drawer-open="filters" aria-controls="listing-filters" aria-haspopup="dialog" class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-sm border border-line-2 bg-white px-3.5 text-sm font-semibold text-ink hover:border-brand sm:flex-none lg:hidden">
                <x-ui.icon name="o-adjustments-horizontal" class="size-5 text-brand" />
                Bộ lọc
                @if ($active > 0)
                    <span class="grid min-w-5 place-items-center rounded-full bg-brand px-1.5 text-xs font-bold text-white">{{ $active }}</span>
                @endif
            </button>
        @endif

        <form method="get" action="{{ $baseUrl }}#san-pham" data-listing-sort class="flex flex-1 items-center gap-2 sm:flex-none">
            @foreach ([...$extraQuery, ...$filters->query(withSort: false)] as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <label for="listing-sort" class="hidden text-sm text-muted sm:inline">Sắp xếp</label>
            <div class="relative w-full sm:w-auto">
                <select id="listing-sort" name="sort" data-autosubmit class="min-h-11 w-full appearance-none rounded-sm border border-line-2 bg-white py-2 pl-3.5 pr-10 text-sm font-semibold text-ink hover:border-brand focus:border-brand focus:outline-none focus-visible:ring-2 focus-visible:ring-brand/30" aria-label="Sắp xếp sản phẩm">
                    @foreach ($sorts as $value => $label)
                        <option value="{{ $value }}" @selected($filters->sort === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <x-ui.icon name="o-chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
            </div>
            <noscript><button type="submit" class="min-h-11 rounded-sm bg-brand px-3 text-sm font-semibold text-white">Áp dụng</button></noscript>
        </form>
    </div>
</div>
