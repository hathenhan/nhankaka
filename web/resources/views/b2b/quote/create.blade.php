{{--
    Quote request landing page + form (/bao-gia). Cacheable: the prefill from ?product= / ?need= / ?category=
    runs in the browser (Alpine quoteForm, resources/js/modules/b2b.js); the server validates everything on POST.
    Data: App\Http\Controllers\B2b\QuoteController::create().
--}}
@php
    use App\Enums\QuoteNeed;

    $tel = \App\View\Storefront::tel($site['hotline'] ?? null);
    $rentNeeds = [QuoteNeed::Rent->value, QuoteNeed::BatteryRent->value];
    $formConfig = [
        'products' => $products->values()->all(),
        'rentNeeds' => $rentNeeds,
        'need' => old('need'),
        'productId' => old('product_id'),
        'hasOld' => old('need') !== null,
    ];
@endphp
<x-layouts.app :seo="$seo">
    <div class="on-dark bg-brand-dark text-white">
        <div class="site-container pb-8 pt-1 lg:pb-12">
            <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['Yêu cầu báo giá', null]]" class="[&_*]:text-white/70" />
            <div class="mt-3 grid gap-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:items-end">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-cta">Dành cho doanh nghiệp, kho xưởng, nhà hàng</p>
                    <h1 class="mt-2 text-white font-display text-[1.75rem] font-bold leading-tight sm:text-4xl lg:text-[2.75rem]">Yêu cầu báo giá xe nâng điện, pin xe nâng, máy làm đá</h1>
                    <p class="mt-3 max-w-2xl text-[15px] leading-relaxed text-white/80 sm:text-base">Mua mới hoặc thuê theo ngày, tuần, tháng. Điền nhu cầu, chuyên viên Toshiko gọi lại xác nhận trong 30 phút làm việc và gửi báo giá chi tiết trong ngày.</p>
                </div>
                <ul class="grid gap-2 text-sm sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                    @foreach ([['heroicon-o-clock', '30 phút', 'gọi lại trong giờ làm việc'], ['heroicon-o-document-check', 'Miễn phí', 'báo giá và tư vấn cấu hình'], ['heroicon-o-truck', 'Toàn quốc', 'giao, lắp và hướng dẫn vận hành']] as [$icon, $big, $small])
                        <li class="flex items-center gap-3 rounded-md bg-white/10 px-3.5 py-3 xl:block">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-cta text-ink xl:mb-2">{!! \App\View\Storefront::icon($icon, 'size-5') !!}</span>
                            <span><span class="block font-display text-lg font-bold leading-tight">{{ $big }}</span><span class="block text-white/75">{{ $small }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <div class="site-container grid gap-6 py-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-10 lg:py-10">
        <section aria-labelledby="quote-form-title" class="order-2 rounded-lg border border-line bg-white p-5 shadow-card sm:p-7 lg:order-1">
            <h2 id="quote-form-title" class="font-display text-2xl font-bold text-ink">Thông tin yêu cầu</h2>
            <p class="mt-1 text-[15px] text-muted">Các trường có dấu <span class="text-sale">*</span> là bắt buộc. Thông tin chỉ dùng để liên hệ báo giá.</p>

            @if ($errors->any())
                <x-ui.alert type="error" title="Vui lòng kiểm tra lại thông tin" class="mt-4">Một số trường chưa hợp lệ, được đánh dấu màu đỏ bên dưới.</x-ui.alert>
            @endif

            <form action="/bao-gia" method="post" novalidate class="mt-5 space-y-5" x-data="quoteForm({{ \Illuminate\Support\Js::from($formConfig) }})" @submit="submitting = true">
                @csrf
                <div class="hidden" aria-hidden="true">
                    <label for="quote-website">Website</label>
                    <input type="text" name="website" id="quote-website" tabindex="-1" autocomplete="off">
                </div>

                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-ink">Bạn cần gì? <span class="text-sale" aria-hidden="true">*</span></legend>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach ($needs as $need)
                            <label class="relative flex min-h-12 cursor-pointer items-center gap-2 rounded-sm border border-line-2 bg-white px-3 py-2 text-sm font-semibold text-ink transition-colors hover:border-brand/60 has-checked:border-brand has-checked:bg-lav has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand">
                                <input type="radio" name="need" value="{{ $need->value }}" x-model="need" class="size-4 shrink-0 accent-brand" @checked(old('need', 'buy') === $need->value)>
                                <span>{{ $need->label() }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('need')<p class="mt-1.5 text-sm text-sale" role="alert">{{ $message }}</p>@enderror
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem]">
                    <div class="relative" @keydown.escape="open = false" @click.outside="open = false">
                        <label for="quote-product-search" class="mb-1.5 block text-sm font-semibold text-ink">Sản phẩm quan tâm <span class="font-normal text-muted">(không bắt buộc)</span></label>
                        <input type="hidden" name="product_id" :value="productId">
                        <div class="relative">
                            <input
                                id="quote-product-search" type="text" role="combobox" autocomplete="off"
                                aria-expanded="false" :aria-expanded="open.toString()" aria-controls="quote-product-list" aria-autocomplete="list"
                                x-model="query" @focus="open = true" @input="open = true; productId = ''" @keydown.enter.prevent="pickFirst()"
                                placeholder="Gõ để tìm: xe nâng, pin 48V, máy làm đá…"
                                class="block min-h-12 w-full rounded-sm border border-line-2 bg-white py-2 pl-3.5 pr-11 text-[15px] text-ink transition-colors hover:border-brand/60 focus-visible:border-brand"
                            >
                            <button type="button" x-show="productId" x-cloak @click="clearProduct()" class="absolute right-1 top-1/2 grid size-10 -translate-y-1/2 place-items-center rounded-full text-muted hover:bg-lav hover:text-ink" aria-label="Bỏ chọn sản phẩm">
                                <x-heroicon-o-x-mark class="size-5" />
                            </button>
                        </div>
                        <ul id="quote-product-list" role="listbox" x-show="open" x-cloak class="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-md border border-line bg-white py-1 shadow-pop">
                            <template x-for="item in filtered" :key="item.id">
                                <li role="option" :aria-selected="(String(item.id) === String(productId)).toString()" @click="pick(item)" class="cursor-pointer px-3.5 py-2 text-sm hover:bg-lav">
                                    <span class="block font-semibold text-ink" x-text="item.name"></span>
                                    <span class="block text-xs text-muted" x-text="item.group + (item.price_on_request ? ' · Giá theo yêu cầu' : '')"></span>
                                </li>
                            </template>
                            <li x-show="filtered.length === 0" class="px-3.5 py-3 text-sm text-muted">Không thấy sản phẩm phù hợp. Cứ gửi yêu cầu, chúng tôi sẽ tư vấn model đúng nhu cầu.</li>
                        </ul>
                        @error('product_id')<p class="mt-1.5 text-sm text-sale" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <x-form.input name="quantity" type="number" label="Số lượng" required min="1" max="999" inputmode="numeric" :value="1" />
                </div>

                <div x-show="isRent" x-cloak>
                    <x-form.input name="rental_duration" label="Thời gian thuê dự kiến" maxlength="100" placeholder="Ví dụ: 6 tháng, 2 tuần, 10 ngày mùa cao điểm" hint="Cho biết khoảng thời gian bạn dự định thuê, báo giá sẽ theo gói ngày, tuần hoặc tháng phù hợp." />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input name="customer_name" label="Họ và tên" required autocomplete="name" maxlength="120" placeholder="Nguyễn Văn A" />
                    <x-form.input name="phone" type="tel" label="Số điện thoại" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="0981 580 000" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input name="email" type="email" label="Email (nhận bản sao báo giá)" autocomplete="email" maxlength="190" placeholder="ban@congty.vn" />
                    <x-form.select name="province_code" label="Tỉnh / Thành phố" placeholder="Chọn nơi giao lắp" :options="$provinces" autocomplete="address-level1" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input name="company_name" label="Tên công ty" autocomplete="organization" maxlength="190" placeholder="Công ty TNHH …" />
                    <x-form.input name="tax_code" label="Mã số thuế" inputmode="numeric" maxlength="20" placeholder="10 hoặc 13 chữ số" hint="Điền để xuất hóa đơn VAT và báo giá đúng pháp nhân." />
                </div>
                <x-form.textarea name="message" label="Nội dung cần tư vấn" :rows="4" maxlength="2000" placeholder="Tải trọng, chiều cao nâng, số ca làm việc, sản lượng đá/ngày, địa điểm giao lắp…" />

                <div class="flex flex-wrap items-center gap-x-5 gap-y-3 pt-1">
                    <x-ui.button type="submit" variant="cta" size="xl" class="w-full font-bold sm:w-auto" x-bind:aria-busy="submitting.toString()">Gửi yêu cầu báo giá</x-ui.button>
                    <p class="text-sm text-muted">Hoặc gọi ngay <a href="{{ $tel }}" class="font-bold text-brand">{{ $site['hotline'] }}</a></p>
                </div>
            </form>
        </section>

        <aside class="order-1 space-y-4 lg:order-2" aria-label="Thông tin về báo giá">
            <section class="rounded-lg border border-line bg-white p-5 sm:p-6">
                <h2 class="font-display text-xl font-bold text-ink">Dành cho ai?</h2>
                <ul class="mt-3 space-y-2.5 text-[15px] text-ink-2">
                    @foreach (['Kho vận, nhà máy, trung tâm phân phối cần xe nâng điện, stacker, reach truck', 'Đơn vị đang dùng xe nâng cần thay hoặc thuê thêm pin lithium, ắc quy, bộ sạc', 'Quán cà phê, nhà hàng, khách sạn, cơ sở chế biến cần máy làm đá viên, đá vảy', 'Doanh nghiệp muốn thuê ngắn hạn theo mùa vụ hoặc thuê dài hạn thay vì đầu tư'] as $line)
                        <li class="flex gap-2.5"><x-heroicon-s-check-circle class="mt-0.5 size-5 shrink-0 text-ok" /><span>{{ $line }}</span></li>
                    @endforeach
                </ul>
            </section>
            <section class="rounded-lg border border-line bg-lav p-5 sm:p-6">
                <h2 class="font-display text-xl font-bold text-ink">Báo giá của Toshiko gồm gì?</h2>
                <ol class="mt-3 space-y-3 text-[15px] text-ink-2">
                    @foreach ([['Cấu hình đề xuất', 'model, tải trọng, pin và phụ kiện đúng nhu cầu sử dụng'], ['Giá chi tiết', 'thiết bị, vận chuyển, lắp đặt, VAT; giá thuê theo ngày, tuần, tháng và tiền cọc'], ['Cam kết dịch vụ', 'thời hạn bảo hành, bảo trì, thay thế khi hỏng hóc và thời gian giao hàng']] as $i => [$head, $text])
                        <li class="flex gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand text-sm font-bold text-white">{{ $i + 1 }}</span><span><strong class="text-ink">{{ $head }}:</strong> {{ $text }}</span></li>
                    @endforeach
                </ol>
            </section>
            <section class="on-dark rounded-lg bg-brand p-5 text-white sm:p-6">
                <h2 class="font-display text-xl font-bold text-white">Cần báo giá gấp?</h2>
                <p class="mt-1.5 text-[15px] text-white/85">Gọi trực tiếp cho bộ phận bán hàng doanh nghiệp{{ filled($site['hours']) ? ', làm việc '.$site['hours'].' mỗi ngày' : '' }}.</p>
                <a href="{{ $tel }}" class="mt-3 inline-flex min-h-12 items-center gap-2 rounded-md bg-cta px-5 font-display text-xl font-bold text-ink hover:bg-cta-hover"><x-heroicon-o-phone class="size-6" />{{ $site['hotline'] }}</a>
                <p class="mt-3 text-sm text-white/80">Đang tìm pin cho xe nâng? <a href="/chon-pin-xe-nang" class="font-semibold text-cta underline underline-offset-2">Chọn pin theo điện áp và model xe</a>.</p>
            </section>
        </aside>
    </div>

    <section class="border-t border-line bg-ground py-8 lg:py-12" aria-labelledby="quote-faq">
        <div class="site-container max-w-4xl">
            <x-ui.section-heading id="quote-faq" title="Câu hỏi thường gặp về báo giá" />
            <x-ui.faq :items="$faqs" class="mt-5" />
        </div>
    </section>
</x-layouts.app>
