{{--
    Callback mini form ("Yêu cầu tư vấn ngay"), hotline line and the showroom teaser.
    Needs $page and $product.
--}}
@php
    use App\View\Storefront;

    $site = Storefront::site();
    $hotline = $site['hotline_sales'] ?? null;
@endphp

<div class="mt-5 space-y-3">
    <div class="rounded-lg border border-line bg-white p-4 sm:p-5">
        <p class="flex items-center gap-2 font-semibold text-ink">
            <x-ui.icon name="o-chat-bubble-left-right" class="size-5 text-brand" />
            {{ $page->isOutOfStock() ? 'Nhận thông báo khi có hàng' : ($page->rentalFirst ? 'Cần tư vấn gói thuê phù hợp?' : 'Yêu cầu tư vấn ngay') }}
        </p>
        <p class="mb-3 mt-1 text-sm text-muted">Để lại số điện thoại, chuyên viên Toshiko gọi lại trong ít phút.</p>
        <x-lead.callback-form :product="$product" source="product-page" button="Gửi yêu cầu" />
    </div>

    @if ($hotline)
        <a href="{{ Storefront::tel($hotline) }}" class="group/hot flex items-center gap-3 rounded-lg bg-lav px-4 py-3 transition-colors hover:bg-line">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand text-white">
                <x-ui.icon name="s-phone" class="size-5" />
            </span>
            <span class="min-w-0 leading-tight">
                <span class="block text-[13px] text-muted">Gọi để có giá tốt hơn{{ filled($site['opening_hours'] ?? null) ? ' · '.$site['opening_hours'] : '' }}</span>
                <span class="block font-display text-xl font-bold text-brand group-hover/hot:text-ink">{{ $hotline }}</span>
            </span>
        </a>
    @endif

    <a href="/cua-hang" class="group/store flex items-center gap-3 rounded-lg border border-line bg-white px-4 py-3 transition-colors hover:border-brand">
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-lav text-brand">
            <x-ui.icon name="o-map-pin" class="size-5" />
        </span>
        <span class="min-w-0 flex-1 leading-tight">
            <span class="block font-semibold text-ink">{{ $page->rentalFirst || $product->rootCategory()?->nav_group === \App\Enums\NavGroup::Industrial ? 'Xem thiết bị tận nơi tại showroom' : 'Trải nghiệm thử tại showroom' }}</span>
            <span class="block text-[13px] text-brand">{{ $page->storeCount > 0 ? $page->storeCount.' showroom và đại lý trên toàn quốc' : 'Tìm showroom gần bạn' }}</span>
        </span>
        <x-ui.icon name="o-chevron-right" class="size-5 shrink-0 text-brand transition-transform group-hover/store:translate-x-0.5" />
    </a>
</div>
