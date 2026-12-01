{{--
    Store locator (/cua-hang): every active store is rendered once, region / province filter and the
    "gần bạn" sort run in the browser. Data: App\Http\Controllers\Content\StoreController::index().
--}}
<x-layouts.app :seo="$seo">
    <div class="border-b border-line bg-white">
        <div class="site-container pb-5 pt-1 lg:pb-7">
            <x-ui.breadcrumb :items="$breadcrumb" />
            <h1 class="mt-2 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl lg:text-[2.75rem]">Hệ thống cửa hàng Toshiko</h1>
            <p class="mt-3 max-w-3xl text-[15px] leading-relaxed text-ink-2 sm:text-base">
                Toshiko có <strong class="text-ink">{{ $count }} điểm bán</strong> trên toàn quốc, trong đó {{ $showrooms }} showroom để bạn ngồi thử ghế massage, chạy thử máy chạy bộ và được kỹ thuật viên tư vấn trực tiếp.
            </p>
        </div>
    </div>

    <div class="site-container py-6 lg:py-8" x-data="storeLocator">
        <section id="gan-toi" class="scroll-mt-4 rounded-lg border border-line bg-white p-4 shadow-card sm:p-5" aria-label="Bộ lọc cửa hàng">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div class="min-w-0">
                    <p class="mb-2 text-sm font-semibold text-ink">Khu vực</p>
                    <div class="no-scrollbar -mx-1 flex gap-2 overflow-x-auto px-1 pb-1" role="group" aria-label="Khu vực">
                        <button type="button" x-on:click="setRegion('all')" x-bind:aria-pressed="region === 'all'" x-bind:class="region === 'all' ? 'border-brand bg-brand text-white' : 'border-line-2 bg-white text-ink hover:border-brand hover:text-brand'" class="inline-flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm font-semibold transition-colors">Tất cả ({{ $count }})</button>
                        @foreach ($regions as $key => $region)
                            <button type="button" x-on:click="setRegion('{{ $key }}')" x-bind:aria-pressed="region === '{{ $key }}'" x-bind:class="region === '{{ $key }}' ? 'border-brand bg-brand text-white' : 'border-line-2 bg-white text-ink hover:border-brand hover:text-brand'" class="inline-flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm font-semibold transition-colors">{{ $region['label'] }} ({{ $region['count'] }})</button>
                        @endforeach
                    </div>
                </div>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="sm:w-64">
                        <label for="store-province" class="mb-1.5 block text-sm font-semibold text-ink">Tỉnh / thành phố</label>
                        <select id="store-province" x-model="province" x-on:change="apply()" class="block min-h-12 w-full rounded-sm border border-line-2 bg-white px-3.5 text-[15px] text-ink hover:border-brand/60 focus-visible:border-brand">
                            <option value="">Tất cả tỉnh thành</option>
                            @foreach ($provinces as $code => $name)
                                <option value="{{ $code }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-ui.button type="button" variant="cta" size="md" class="font-bold" x-on:click="locate()" x-bind:disabled="locating" x-bind:aria-busy="locating">
                        <x-ui.icon name="o-map-pin" class="size-5" /> Showroom gần bạn
                    </x-ui.button>
                </div>
            </div>
            <p x-show="message !== ''" x-text="message" x-cloak role="status" class="mt-3 text-sm text-muted"></p>
        </section>

        <div class="mt-5 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-display text-xl font-bold text-ink"><span x-text="visible">{{ $count }}</span> cửa hàng</h2>
            <button type="button" x-show="nearMode" x-cloak x-on:click="resetOrder()" class="inline-flex min-h-11 items-center text-sm font-semibold text-brand hover:underline">Bỏ sắp xếp theo khoảng cách</button>
        </div>

        <ul data-store-list class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($stores as $store)
                @include('content.stores.partials.card', ['store' => $store, 'directions' => \App\Http\Controllers\Content\StoreController::directionsUrl($store)])
            @endforeach
        </ul>
        <p x-show="visible === 0" x-cloak class="mt-6 rounded-md border border-dashed border-line-2 bg-ground p-8 text-center text-muted">Chưa có cửa hàng ở khu vực này. Vui lòng gọi hotline để được hướng dẫn điểm gần nhất.</p>
    </div>
</x-layouts.app>
