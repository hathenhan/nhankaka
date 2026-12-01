{{--
    Comparison table (/so-sanh), never cached, noindex. Data: CompareController::show().
    Variables: $products (≤ 3, card data + specs + brand), $root (Category|null), $rows (spec rows), $max
--}}
@php
    use App\Services\Catalog\Pricing;
    use App\Support\Money;

    $pricing = app(Pricing::class);
    $quotes = $products->mapWithKeys(fn ($product) => [$product->id => $pricing->quote($product)]);
    $empty = max(0, $max - $products->count());
    $columns = $products->count() + $empty;

    $facts = [
        'Thương hiệu' => fn ($p) => $p->brand?->name,
        'Giá niêm yết' => fn ($p) => $quotes[$p->id]->listPrice ? Money::format($quotes[$p->id]->listPrice) : null,
        'Tiết kiệm' => fn ($p) => $quotes[$p->id]->hasDiscount() ? Money::format($quotes[$p->id]->saving()).' (-'.$quotes[$p->id]->discountPercent.'%)' : null,
        'Bảo hành' => fn ($p) => $p->warranty_text,
        'Tình trạng' => fn ($p) => $p->stock_status?->label(),
        'Trả góp 0%' => fn ($p) => $p->installment_available ? 'Có' : 'Không',
        'Cho thuê' => fn ($p) => $p->is_rentable && $p->minRentalPlan ? 'Từ '.Money::format($p->minRentalPlan->price_per_unit).'/'.$p->minRentalPlan->unit->unitLabel() : null,
        'Đánh giá' => fn ($p) => $p->rating_count > 0 ? number_format($p->rating_avg, 1, ',', '.').'/5 ('.$p->rating_count.' đánh giá)' : null,
        'Đã bán' => fn ($p) => $p->sold_count > 0 ? number_format($p->sold_count, 0, ',', '.') : null,
    ];

    $factRows = [];
    foreach ($facts as $label => $resolve) {
        $values = $products->map(fn ($p) => $resolve($p))->all();
        if (collect($values)->filter(fn ($v) => filled($v))->isNotEmpty()) {
            $factRows[] = ['label' => $label, 'values' => $values, 'same' => count($values) > 1 && count(array_unique(array_map('strval', $values))) === 1];
        }
    }

    $cell = 'border-b border-line px-3 py-3 align-top text-sm text-ink sm:px-4';
    $labelCell = 'sticky left-0 z-[1] border-b border-r border-line bg-ground px-3 py-3 text-left align-top text-[13px] font-semibold text-ink-2 sm:px-4 sm:text-sm';
@endphp

<x-layouts.app :seo="$seo">
    <div class="site-container pb-10 pt-1 lg:pb-14">
        <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['So sánh sản phẩm', null]]" />

        <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl">So sánh sản phẩm</h1>
                <p class="mt-1 text-[15px] text-muted">
                    @if ($root)
                        {{ $root->name }} · {{ $products->count() }}/{{ $max }} sản phẩm
                    @else
                        So sánh tối đa {{ $max }} sản phẩm cùng danh mục
                    @endif
                </p>
            </div>
            @if ($products->isNotEmpty())
                <form method="post" action="/so-sanh/xoa-tat-ca">
                    @csrf
                    <x-ui.button type="submit" variant="ghost" size="sm" icon="heroicon-o-trash">Xóa tất cả</x-ui.button>
                </form>
            @endif
        </div>

        @if (session('error'))
            <x-ui.alert type="warning" class="mt-4">{{ session('error') }}</x-ui.alert>
        @elseif (session('status'))
            <x-ui.alert type="success" class="mt-4">{{ session('status') }}</x-ui.alert>
        @endif

        @if ($products->isEmpty())
            <x-ui.empty-state title="Chưa có sản phẩm nào để so sánh" icon="heroicon-o-scale" class="mt-6">
                Bấm nút “So sánh” trên thẻ sản phẩm để thêm tối đa {{ $max }} sản phẩm cùng danh mục, rồi quay lại đây để xem bảng so sánh chi tiết.
                <x-slot:action>
                    <x-ui.button href="/" variant="primary" icon="heroicon-o-home">Về trang chủ</x-ui.button>
                </x-slot:action>
            </x-ui.empty-state>
        @else
            <div x-data="{ diff: false }" class="mt-5">
                <label class="mb-3 inline-flex min-h-11 cursor-pointer items-center gap-2.5 text-[15px] font-medium text-ink">
                    <input type="checkbox" x-model="diff" class="size-4.5 rounded-xs accent-brand">
                    Chỉ hiện điểm khác nhau
                </label>

                <div class="overflow-x-auto rounded-md border border-line bg-white">
                    <table class="w-full min-w-[40rem] table-fixed border-collapse">
                        <caption class="sr-only">Bảng so sánh {{ $products->pluck('name')->implode(', ') }}</caption>
                        <colgroup>
                            <col class="w-28 sm:w-52">
                            @for ($i = 0; $i < $columns; $i++)
                                <col>
                            @endfor
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col" class="{{ $labelCell }} align-middle">
                                    <span class="sr-only">Tiêu chí</span>
                                    <x-ui.icon name="o-scale" class="mx-auto size-8 text-brand sm:mx-0" />
                                </th>
                                @foreach ($products as $product)
                                    @php $quote = $quotes[$product->id]; @endphp
                                    <th scope="col" class="relative border-b border-line px-3 pb-4 pt-3 text-left align-top font-normal sm:px-4">
                                        <form method="post" action="/so-sanh/xoa" class="absolute right-1.5 top-1.5 z-[2]">
                                            @csrf
                                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                                            <button type="submit" class="grid size-11 place-items-center rounded-full text-muted hover:bg-sale-soft hover:text-sale" aria-label="Bỏ {{ $product->name }} khỏi so sánh">
                                                <x-ui.icon name="o-x-mark" class="size-5" />
                                            </button>
                                        </form>
                                        <a href="{{ $product->url }}" class="block">
                                            <span class="mx-auto block aspect-square max-w-40 overflow-hidden rounded-sm bg-linear-to-b from-white to-lav">
                                                <x-img :src="$product->primaryImagePath()" :alt="$product->name" width="240" height="240" sizes="160px" :loading="$loop->index < 3 ? 'eager' : 'lazy'" class="size-full object-contain p-2" />
                                            </span>
                                            <span class="mt-3 line-clamp-2 block text-[15px] font-semibold leading-snug text-ink hover:text-brand">{{ $product->name }}</span>
                                        </a>
                                        <x-product.price :quote="$quote" size="sm" class="mt-2" />
                                        <div class="mt-3 flex flex-col gap-2">
                                            @if ($quote->onRequest || $quote->price <= 0 || ! $product->allows_sale)
                                                <x-ui.button :href="'/bao-gia?product='.$product->slug" variant="cta" size="sm" block>Yêu cầu báo giá</x-ui.button>
                                            @elseif ($product->stock_status?->value !== 'out_of_stock')
                                                <form method="post" action="/gio-hang/them">
                                                    @csrf
                                                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                                                    <input type="hidden" name="quantity" value="1">
                                                    <x-ui.button type="submit" variant="cta" size="sm" block icon="heroicon-o-shopping-cart">Thêm vào giỏ</x-ui.button>
                                                </form>
                                            @endif
                                            <x-ui.button :href="$product->url" variant="outline" size="sm" block>Xem chi tiết</x-ui.button>
                                        </div>
                                    </th>
                                @endforeach
                                @for ($i = 0; $i < $empty; $i++)
                                    <td class="border-b border-line p-3 align-middle sm:p-4">
                                        <a href="{{ $root?->url ?? '/' }}" class="flex aspect-square max-w-40 flex-col items-center justify-center gap-2 rounded-sm border-2 border-dashed border-line-2 p-3 text-center text-sm font-semibold text-brand hover:border-brand hover:bg-lav sm:mx-auto">
                                            <x-ui.icon name="o-plus-circle" class="size-8" />
                                            Thêm sản phẩm
                                        </a>
                                    </td>
                                @endfor
                            </tr>
                        </thead>
                        <tbody>
                            <tr><th colspan="{{ $columns + 1 }}" scope="colgroup" class="bg-lav px-3 py-2.5 text-left text-xs font-bold uppercase tracking-[0.12em] text-brand sm:px-4">Thông tin chung</th></tr>
                            @foreach ($factRows as $row)
                                <tr @if ($row['same']) x-show="!diff" @endif @class(['text-muted' => $row['same']])>
                                    <th scope="row" class="{{ $labelCell }}">{{ $row['label'] }}</th>
                                    @foreach ($row['values'] as $value)
                                        <td @class([$cell, 'opacity-60' => $row['same']])>{{ filled($value) ? $value : '—' }}</td>
                                    @endforeach
                                    @for ($i = 0; $i < $empty; $i++)
                                        <td class="{{ $cell }}"></td>
                                    @endfor
                                </tr>
                            @endforeach

                            @if ($rows !== [])
                                <tr><th colspan="{{ $columns + 1 }}" scope="colgroup" class="bg-lav px-3 py-2.5 text-left text-xs font-bold uppercase tracking-[0.12em] text-brand sm:px-4">Thông số kỹ thuật</th></tr>
                                @foreach ($rows as $row)
                                    <tr @if ($row['same']) x-show="!diff" @endif>
                                        <th scope="row" class="{{ $labelCell }}">{{ $row['label'] }}</th>
                                        @foreach ($row['values'] as $value)
                                            <td @class([$cell, 'whitespace-pre-line break-words', 'opacity-60' => $row['same']])>{{ filled($value) ? $value : '—' }}</td>
                                        @endforeach
                                        @for ($i = 0; $i < $empty; $i++)
                                            <td class="{{ $cell }}"></td>
                                        @endfor
                                    </tr>
                                @endforeach
                            @endif
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-sm text-muted">Các dòng có giá trị giống nhau được làm mờ. Thông số theo công bố của nhà sản xuất, có thể thay đổi theo lô hàng.</p>
            </div>
        @endif
    </div>
</x-layouts.app>
