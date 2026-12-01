{{--
    Sale buy box: price (Pricing quote), flash-sale strip, promotions, variants, quantity, "Mua ngay"
    (plain form post to /gio-hang/them with buy_now=1, works without JavaScript), "Thêm vào giỏ"
    (AJAX), instalment and rental links, stock status. Price-on-request and out-of-stock products get
    "Yêu cầu báo giá" / the callback form instead of the purchase buttons.
    Needs $page and $product.
--}}
@php
    use App\Enums\StockStatus;
    use App\Support\Money;

    $quote = $page->quote;
    $onRequest = $quote->onRequest || $quote->price <= 0 || ! $product->allows_sale;
    $flash = $quote->isFlashSale ? $product->activeFlashSaleItem : null;
    $promotions = array_values(array_filter((array) $product->promotions, static fn ($item): bool => is_string($item) && trim($item) !== ''));
    $minPlan = $product->is_rentable ? $product->minRentalPlan : null;
    $industrial = $product->rootCategory()?->nav_group === \App\Enums\NavGroup::Industrial;
    $quoteUrl = '/bao-gia?'.http_build_query(['product' => $product->slug]);

    $variantData = $page->variants->map(fn ($variant) => [
        'id' => $variant->getKey(),
        'name' => $variant->name,
        'price' => $page->variantQuotes[$variant->getKey()]->price,
        'priceText' => Money::format($page->variantQuotes[$variant->getKey()]->price),
        'listText' => $page->variantQuotes[$variant->getKey()]->listPrice ? Money::format($page->variantQuotes[$variant->getKey()]->listPrice) : '',
        'discount' => (int) $page->variantQuotes[$variant->getKey()]->discountPercent,
    ])->values()->all();

    $stock = match ($product->stock_status) {
        StockStatus::InStock => ['Còn hàng', 'text-ok', 'bg-ok'],
        StockStatus::OutOfStock => ['Tạm hết hàng', 'text-sale', 'bg-sale'],
        StockStatus::Preorder => ['Hàng đặt trước – giao trong 7–10 ngày', 'text-ink-2', 'bg-star'],
        StockStatus::Contact => ['Liên hệ để kiểm tra hàng', 'text-ink-2', 'bg-star'],
    };
    $lowStock = $product->stock_status === StockStatus::InStock && $product->stock_qty !== null && $product->stock_qty > 0 && $product->stock_qty <= 5;
    $maxQty = $product->stock_qty !== null && $product->stock_qty > 0 ? min(20, $product->stock_qty) : 20;
@endphp

<div
    x-data="buyBox(@js([
        'productId' => $product->getKey(),
        'variantId' => $page->variant?->getKey(),
        'variants' => $variantData,
        'price' => $quote->price,
        'listText' => $quote->listPrice ? Money::format($quote->listPrice) : '',
        'discount' => (int) $quote->discountPercent,
        'item' => $page->tracking,
    ]))"
    class="mt-5"
>
    {{-- Price --}}
    <div @class([
        'rounded-lg border p-4 sm:p-5',
        'border-sale/20 bg-sale-soft/60' => ! $onRequest,
        'border-line bg-lav/60' => $onRequest,
    ])>
        @if ($onRequest)
            <p class="font-display text-[1.75rem] font-bold leading-tight text-brand sm:text-[2rem]">Liên hệ báo giá</p>
            <p class="mt-1.5 text-[15px] text-ink-2">
                {{ $industrial ? 'Giá phụ thuộc cấu hình, số lượng và thời gian giao. Gửi yêu cầu để nhận báo giá chi tiết trong giờ làm việc.' : 'Để lại thông tin, Toshiko gửi báo giá tốt nhất cho bạn ngay trong ngày.' }}
            </p>
        @else
            <p class="flex flex-wrap items-baseline gap-x-3 gap-y-1 leading-tight">
                <span class="sr-only">Giá bán:</span>
                <span @class(['font-display font-bold tracking-tight text-sale', 'text-[2rem] sm:text-[2.5rem]' => $quote->price < 100_000_000, 'text-[1.75rem] sm:text-[2rem]' => $quote->price >= 100_000_000]) x-text="priceText">{{ Money::format($quote->price) }}</span>
                <span class="contents" @if (! $quote->hasDiscount()) x-cloak @endif x-show="listText !== ''">
                    <span class="sr-only">Giá niêm yết:</span>
                    <del class="text-lg text-muted" x-text="listText">{{ $quote->listPrice ? Money::format($quote->listPrice) : '' }}</del>
                    <x-ui.badge tone="sale" class="self-center"><span x-text="'-' + discount + '%'">-{{ (int) $quote->discountPercent }}%</span></x-ui.badge>
                </span>
            </p>
            @if ($quote->hasDiscount() && $page->variants->isEmpty())
                <p class="mt-1 text-sm font-medium text-ok" x-show="listText !== ''">Tiết kiệm {{ Money::format($quote->saving()) }}</p>
            @endif

            @if ($flash && $quote->flashEndsAt)
                <div class="mt-4 overflow-hidden rounded-md bg-sale text-white on-dark" x-data="countdown(@js($quote->flashEndsAt->toIso8601String()))" x-show="!expired">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 px-3 py-2.5 sm:px-4">
                        <p class="flex items-center gap-1.5 font-display text-base font-bold uppercase tracking-wide">
                            <x-ui.icon name="s-bolt" class="size-5 text-cta" />
                            Flash sale
                        </p>
                        <p class="flex items-center gap-1.5 text-[13px]" aria-label="Thời gian còn lại">
                            <span class="opacity-90">Kết thúc sau</span>
                            <span x-show="days > 0" x-cloak class="rounded-xs bg-white px-1.5 py-0.5 font-bold tabular-nums text-sale"><span x-text="days"></span> ngày</span>
                            <span class="rounded-xs bg-white px-1.5 py-0.5 font-bold tabular-nums text-sale" x-text="hours">00</span>:
                            <span class="rounded-xs bg-white px-1.5 py-0.5 font-bold tabular-nums text-sale" x-text="minutes">00</span>:
                            <span class="rounded-xs bg-white px-1.5 py-0.5 font-bold tabular-nums text-sale" x-text="seconds">00</span>
                        </p>
                    </div>
                    @if ($quote->flashRemaining !== null && $flash->quantity_limit)
                        @php($soldPercent = (int) round(min(100, max(0, $flash->sold_count / max(1, $flash->quantity_limit) * 100))))
                        <div class="flex items-center gap-3 bg-black/15 px-3 py-2 text-[13px] sm:px-4">
                            <span class="relative h-2 flex-1 overflow-hidden rounded-full bg-white/25">
                                <span class="absolute inset-y-0 left-0 rounded-full bg-cta" style="width: {{ max(6, $soldPercent) }}%"></span>
                            </span>
                            <span class="shrink-0 font-semibold">Còn {{ $quote->flashRemaining }}/{{ $flash->quantity_limit }} suất</span>
                        </div>
                    @endif
                </div>
            @endif
        @endif
    </div>

    {{-- Promotions --}}
    @if ($promotions !== [])
        <div class="mt-4 rounded-lg border border-cta/50 bg-[#FFF8E1] p-4 sm:p-5">
            <p class="flex items-center gap-2 font-semibold text-ink">
                <x-ui.icon name="o-gift" class="size-5 text-sale" />
                Khuyến mãi
            </p>
            <ol class="mt-2 space-y-1.5 text-[15px] text-ink-2">
                @foreach ($promotions as $index => $promotion)
                    <li class="flex gap-2.5">
                        <span class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-sale text-[11px] font-bold text-white">{{ $index + 1 }}</span>
                        <span>{{ $promotion }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    @if ($page->canBuy())
    <form id="buy-form" action="/gio-hang/them" method="post" class="mt-5" x-on:submit="onBuyNow($event)">
        @csrf
        <input type="hidden" name="product_id" value="{{ $product->getKey() }}">
        <input type="hidden" name="mode" value="sale">
        <input type="hidden" name="buy_now" value="1">
    @else
    <div class="mt-5">
    @endif

        {{-- Variants --}}
        @if ($page->variants->isNotEmpty())
            <fieldset class="mb-5">
                <legend class="mb-2 text-sm font-semibold text-ink">Phiên bản: <span class="font-normal text-ink-2" x-text="variantName">{{ $page->variant?->name }}</span></legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    @foreach ($page->variants as $variant)
                        @php($variantQuote = $page->variantQuotes[$variant->getKey()])
                        <label class="relative flex min-h-14 cursor-pointer flex-col justify-center rounded-sm border border-line-2 bg-white px-3 py-2 transition-colors hover:border-brand has-[:checked]:border-brand has-[:checked]:bg-lav has-[:checked]:ring-1 has-[:checked]:ring-brand has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-brand">
                            <input
                                type="radio"
                                name="variant_id"
                                value="{{ $variant->getKey() }}"
                                class="sr-only"
                                x-model.number="variantId"
                                @checked($page->variant?->is($variant))
                            >
                            <span class="text-sm font-semibold leading-snug text-ink">{{ $variant->name }}</span>
                            @unless ($variantQuote->onRequest)
                                <span class="text-[13px] font-semibold text-sale">{{ Money::format($variantQuote->price) }}</span>
                            @endunless
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endif

        @if (! $onRequest)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                @if ($page->canBuy())
                    <span class="text-sm font-semibold text-ink">Số lượng</span>
                    <x-form.qty name="quantity" :value="1" :min="1" :max="$maxQty" x-on:qty-change="quantity = $event.detail.value" />
                @endif
                <p class="flex items-center gap-2 text-sm font-medium {{ $stock[1] }}">
                    <span class="size-2 rounded-full {{ $stock[2] }}" aria-hidden="true"></span>
                    {{ $lowStock ? 'Chỉ còn '.$product->stock_qty.' sản phẩm' : $stock[0] }}
                </p>
            </div>
        @endif

        <div id="buy-cta" class="mt-4 grid gap-3 sm:grid-cols-2">
            @if ($page->canBuy())
                <x-ui.button type="submit" variant="cta" size="xl" class="flex-col gap-0! font-bold" x-bind:aria-busy="buying">
                    <span class="block text-[17px] uppercase tracking-wide">Mua ngay</span>
                    <span class="block text-xs font-medium normal-case">Giao hàng tận nơi</span>
                </x-ui.button>
                <x-ui.button type="button" variant="outline" size="xl" icon="heroicon-o-shopping-cart" class="border-brand text-brand!" x-on:click="addToCart()" x-bind:aria-busy="adding">
                    Thêm vào giỏ
                </x-ui.button>
            @elseif ($page->isOutOfStock() && ! $onRequest)
                <x-ui.button type="button" variant="outline" size="xl" disabled class="sm:col-span-2">Tạm hết hàng</x-ui.button>
                <p class="text-sm text-ink-2 sm:col-span-2">Sản phẩm đang tạm hết. Để lại số điện thoại bên dưới, Toshiko báo ngay khi có hàng.</p>
            @elseif ($quote->onRequest || $quote->price <= 0)
                <x-ui.button :href="$quoteUrl" variant="cta" size="xl" icon="heroicon-o-document-text" class="font-bold">Yêu cầu báo giá</x-ui.button>
                <x-ui.button type="button" variant="outline" size="xl" icon="heroicon-o-phone" data-modal-open="callback" data-product-id="{{ $product->getKey() }}" data-source="product-page">Gọi lại cho tôi</x-ui.button>
            @else
                <x-ui.button type="button" variant="cta" size="xl" icon="heroicon-o-phone" class="font-bold sm:col-span-2" data-modal-open="callback" data-product-id="{{ $product->getKey() }}" data-source="product-page">Liên hệ tư vấn</x-ui.button>
            @endif
        </div>
    @if ($page->canBuy())
    </form>
    @else
    </div>
    @endif

    @if ($page->installment || $minPlan || ($industrial && ! $onRequest))
        <div class="mt-3 grid gap-3 {{ ($page->installment && $minPlan) ? 'sm:grid-cols-2' : '' }}">
            @if ($page->installment)
                <a href="/tra-gop/{{ $product->slug }}" class="group/link flex min-h-14 items-center justify-between gap-3 rounded-md border border-brand bg-white px-4 py-2.5 transition-colors hover:bg-lav">
                    <span class="leading-tight">
                        <span class="block font-bold text-brand">Trả góp {{ $page->installment['zero_interest'] ? '0%' : 'qua công ty tài chính' }}</span>
                        <span class="block text-[13px] text-ink-2">Chỉ từ <strong class="font-semibold text-ink">{{ Money::format($page->installment['monthly']) }}</strong>/tháng · {{ $page->installment['tenor'] }} tháng</span>
                    </span>
                    <x-ui.icon name="o-chevron-right" class="size-5 shrink-0 text-brand transition-transform group-hover/link:translate-x-0.5" />
                </a>
            @endif
            @if ($minPlan && $product->rental_url)
                <a href="{{ $product->rental_url }}" class="group/link flex min-h-14 items-center justify-between gap-3 rounded-md border border-line-2 bg-lav/60 px-4 py-2.5 transition-colors hover:border-brand hover:bg-lav">
                    <span class="leading-tight">
                        <span class="block font-bold text-ink">Thuê từ {{ Money::format($minPlan->price_per_unit) }}/{{ $minPlan->unit->unitLabel() }}</span>
                        <span class="block text-[13px] text-ink-2">Không cần mua – thuê ngắn hoặc dài hạn</span>
                    </span>
                    <x-ui.icon name="o-chevron-right" class="size-5 shrink-0 text-brand transition-transform group-hover/link:translate-x-0.5" />
                </a>
            @endif
            @if ($industrial && ! $onRequest)
                <a href="{{ $quoteUrl.'&need=buy' }}" class="inline-flex min-h-11 items-center gap-2 text-[15px] font-semibold text-brand hover:text-ink {{ ($page->installment && $minPlan) ? 'sm:col-span-2' : '' }}">
                    <x-ui.icon name="o-document-text" class="size-5" />
                    Mua số lượng lớn? Nhận báo giá doanh nghiệp
                </a>
            @endif
        </div>
    @endif
</div>
