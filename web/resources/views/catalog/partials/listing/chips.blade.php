{{--
    Active filters as removable chips, plus "Xóa tất cả".

    Variables: $facets, $filters (ListingFilters), $baseUrl
--}}
@php
    use App\Services\Catalog\ListingFilters;

    $chips = [];

    foreach ($facets['groups'] as $group) {
        foreach ($group['options'] as $option) {
            if ($option['selected']) {
                $chips[] = [$group['name'].': '.$option['name'], $filters->url($baseUrl, [$group['code'], $option['slug']])];
            }
        }
    }

    if ($filters->priceKey !== null) {
        $bucket = collect($facets['prices'])->firstWhere('key', $filters->priceKey);
        $label = $bucket['label'] ?? \App\Services\Catalog\FacetBuilder::label($filters->price[0], $filters->price[1]);
        $chips[] = ['Giá: '.$label, $filters->url($baseUrl, [ListingFilters::PRICE_KEY, null])];
    }

    $brandNames = collect($facets['brands'])->pluck('name', 'slug');

    foreach ($filters->brands as $slug) {
        $chips[] = ['Thương hiệu: '.($brandNames[$slug] ?? ucfirst($slug)), $filters->url($baseUrl, [ListingFilters::BRAND_KEY, $slug])];
    }

    $clearUrl = $filters->isDefaultSort() ? $baseUrl : $baseUrl.'?sort='.$filters->sort;
@endphp

@if ($chips !== [])
    <div class="flex flex-wrap items-center gap-2" aria-label="Bộ lọc đang chọn">
        @foreach ($chips as [$label, $url])
            <a href="{{ $url }}#san-pham" class="group/chip inline-flex min-h-9 items-center gap-1.5 rounded-full border border-brand/30 bg-lav py-1 pl-3 pr-2 text-sm font-medium text-ink hover:border-brand" aria-label="Bỏ lọc {{ $label }}">
                {{ $label }}
                <x-ui.icon name="o-x-mark" class="size-4 text-muted group-hover/chip:text-sale" />
            </a>
        @endforeach
        <a href="{{ $clearUrl }}#san-pham" class="inline-flex min-h-9 items-center px-2 text-sm font-semibold text-sale hover:underline">Xóa tất cả</a>
    </div>
@endif
