{{--
    Store page (/cua-hang/{slug}). Data: App\Http\Controllers\Content\StoreController::show().
--}}
@php
    $tel = preg_replace('/[^\d+]/', '', (string) $store->phone);
@endphp
<x-layouts.app :seo="$seo">
    <div class="border-b border-line bg-white">
        <div class="site-container pb-5 pt-1 lg:pb-7">
            <x-ui.breadcrumb :items="$breadcrumb" />
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h1 class="font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl lg:text-[2.5rem]">{{ $store->name }}</h1>
                <x-ui.badge :tone="$store->type->value === 'showroom' ? 'brand' : 'lav'">{{ $store->type->label() }}</x-ui.badge>
            </div>
        </div>
    </div>

    <div class="site-container grid gap-6 py-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-10 lg:py-10">
        <section aria-labelledby="store-info" class="space-y-4">
            <h2 id="store-info" class="sr-only">Thông tin cửa hàng</h2>
            <dl class="space-y-4 rounded-lg border border-line bg-white p-5 shadow-card">
                <div class="flex gap-3">
                    <x-ui.icon name="o-map-pin" class="mt-0.5 size-6 shrink-0 text-brand" />
                    <div><dt class="text-sm text-muted">Địa chỉ</dt><dd class="font-semibold text-ink">{{ $store->address }}</dd></div>
                </div>
                @if (filled($store->phone))
                    <div class="flex gap-3">
                        <x-ui.icon name="o-phone" class="mt-0.5 size-6 shrink-0 text-brand" />
                        <div><dt class="text-sm text-muted">Điện thoại</dt><dd><a href="tel:{{ $tel }}" class="font-display text-lg font-bold text-ink hover:text-brand">{{ \App\Support\Vn::formatPhone($store->phone) }}</a></dd></div>
                    </div>
                @endif
                @if (filled($store->opening_hours))
                    <div class="flex gap-3">
                        <x-ui.icon name="o-clock" class="mt-0.5 size-6 shrink-0 text-brand" />
                        <div><dt class="text-sm text-muted">Giờ mở cửa</dt><dd class="font-semibold text-ink">{{ $store->opening_hours }}</dd></div>
                    </div>
                @endif
                <div class="flex flex-wrap gap-2 pt-1">
                    @if (filled($store->phone))
                        <x-ui.button :href="'tel:'.$tel" variant="primary" size="md"><x-ui.icon name="o-phone" class="size-5" /> Gọi ngay</x-ui.button>
                    @endif
                    <x-ui.button :href="$directionsUrl" variant="outline" size="md" target="_blank" rel="noopener noreferrer"><x-ui.icon name="o-arrow-top-right-on-square" class="size-5" /> Chỉ đường</x-ui.button>
                </div>
            </dl>

            @if (filled($store->description))
                <p class="text-[15px] leading-relaxed text-ink-2">{{ $store->description }}</p>
            @endif

            <div class="rounded-lg border border-line bg-lav/60 p-5">
                <h2 class="font-display text-lg font-bold text-ink">Đặt lịch trải nghiệm</h2>
                <p class="mt-1 text-sm text-ink-2">Để lại số điện thoại, nhân viên sẽ gọi xác nhận lịch ngồi thử sản phẩm.</p>
                <x-lead.callback-form source="store" layout="stacked" class="mt-3" button="Đặt lịch cho tôi" tone="cta" />
            </div>
        </section>

        <section aria-labelledby="store-map" class="space-y-4">
            <h2 id="store-map" class="sr-only">Bản đồ</h2>
            @if (filled($store->image_path))
                <x-img :src="$store->image_path" :alt="'Cửa hàng '.$store->name" :width="800" :height="450" loading="eager" fetchpriority="high" sizes="(min-width: 1024px) 700px, 100vw" class="aspect-video w-full rounded-lg object-cover" />
            @endif
            <div x-data="mapFacade(@js($embedUrl))" class="relative aspect-[16/10] overflow-hidden rounded-lg border border-line bg-lav">
                <template x-if="loaded">
                    <iframe x-bind:src="src" title="Bản đồ {{ $store->name }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen class="absolute inset-0 size-full border-0"></iframe>
                </template>
                <div x-show="!loaded" class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-[radial-gradient(circle_at_30%_30%,#fff,transparent_60%)] p-6 text-center">
                    <span class="grid size-14 place-items-center rounded-full bg-brand text-white"><x-ui.icon name="o-map-pin" class="size-7" /></span>
                    <p class="max-w-sm text-sm text-ink-2">Bản đồ chỉ được tải khi bạn bấm xem, để trang mở nhanh và không gửi dữ liệu cho bên thứ ba khi chưa cần.</p>
                    <x-ui.button type="button" variant="primary" size="md" x-on:click="load()">Xem bản đồ</x-ui.button>
                </div>
            </div>
        </section>
    </div>

    @if ($nearby->isNotEmpty())
        <section class="border-t border-line bg-white py-8 lg:py-10" aria-labelledby="nearby-title">
            <div class="site-container">
                <x-ui.section-heading id="nearby-title" :title="$province ? 'Cửa hàng khác tại '.$province : 'Cửa hàng gần đây'" href="/cua-hang" link-label="Tất cả cửa hàng" />
                <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($nearby as $item)
                        @include('content.stores.partials.card', ['store' => $item, 'directions' => \App\Http\Controllers\Content\StoreController::directionsUrl($item)])
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @if ($products->isNotEmpty())
        <section class="site-container py-8 lg:py-12" aria-labelledby="store-products">
            <x-ui.section-heading id="store-products" title="Sản phẩm được quan tâm nhiều" subtitle="Những mẫu bán chạy tại Toshiko, bạn có thể xem trực tiếp tại showroom" />
            <div class="mt-4">
                @include('catalog.partials.listing.rail', ['products' => $products, 'mode' => 'sale'])
            </div>
        </section>
    @endif
</x-layouts.app>
