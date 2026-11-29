{{--
    Product grid with pagination, or the empty state.

    Variables: $products (LengthAwarePaginator with card data), $mode, $eager (int), $cols (3|4),
               $filters (ListingFilters|null), $baseUrl, $emptyTitle (optional), $emptyText (optional)
--}}
@php
    $filtered = isset($filters) && $filters->isFiltered();
@endphp

@if ($products->total() > 0)
    <x-product.grid :products="$products" :mode="$mode" :cols="$cols ?? 3" :eager="$eager ?? 0" />

    @if ($products->hasPages())
        <div class="mt-8 flex flex-col items-center gap-2">
            {{ $products->onEachSide(1)->links() }}
            <p class="text-sm text-muted">
                Hiển thị {{ $products->firstItem() }}–{{ $products->lastItem() }} trên {{ number_format($products->total(), 0, ',', '.') }} sản phẩm
            </p>
        </div>
    @endif
@else
    <x-ui.empty-state :title="$emptyTitle ?? ($filtered ? 'Không có sản phẩm phù hợp bộ lọc' : 'Chưa có sản phẩm')" icon="heroicon-o-magnifying-glass">
        {{ $emptyText ?? ($filtered ? 'Thử bỏ bớt điều kiện lọc hoặc chọn khoảng giá rộng hơn. Bạn cũng có thể gọi hotline để được tư vấn mẫu phù hợp.' : 'Sản phẩm của danh mục này đang được cập nhật. Để lại số điện thoại, Toshiko sẽ tư vấn ngay cho bạn.') }}
        <x-slot:action>
            @if ($filtered)
                <x-ui.button :href="$filters->isDefaultSort() ? $baseUrl : $baseUrl.'?sort='.$filters->sort" variant="primary" icon="heroicon-o-arrow-path">Xóa bộ lọc</x-ui.button>
            @endif
            <x-ui.button variant="outline" data-modal-open="callback" data-source="listing-empty" icon="heroicon-o-phone">Nhờ tư vấn</x-ui.button>
        </x-slot:action>
    </x-ui.empty-state>
@endif
