{{--
    Design-system styleguide (/__styleguide, local and testing only): every shared component in all
    its states, inside the real storefront layout. Data: App\View\Styleguide\StyleguideData.
--}}
@php
    use App\Support\Provinces;
    use App\Support\Seo\SeoData;

    $seo = SeoData::make('Styleguide – hệ thống giao diện')->noindex();
    $swatches = [
        ['brand', '#4C2A92', 'bg-brand', true], ['brand-dark', '#1E1140', 'bg-brand-dark', true], ['ink', '#2A1657', 'bg-ink', true],
        ['ink-2', '#3D3654', 'bg-ink-2', true], ['muted', '#5B5670', 'bg-muted', true], ['lav', '#F1ECFC', 'bg-lav', false],
        ['line', '#E3DCF3', 'bg-line', false], ['ground', '#F7F6FA', 'bg-ground', false], ['cta', '#FFC629', 'bg-cta', false],
        ['sale', '#C8102E', 'bg-sale', true], ['ok', '#1B6B3A', 'bg-ok', true], ['star', '#E8A100', 'bg-star', false],
    ];
    $faqs = [
        ['Toshiko giao hàng và lắp đặt trong bao lâu?', "Nội thành Hà Nội và TP. Hồ Chí Minh: trong 24 giờ.\nCác tỉnh thành khác: từ 2 đến 4 ngày làm việc."],
        ['Tôi có thể trả góp 0% bằng thẻ tín dụng không?', 'Có. Toshiko hỗ trợ trả góp 0% qua thẻ tín dụng của hơn 20 ngân hàng với kỳ hạn 3, 6, 9 và 12 tháng.'],
        ['Thuê xe nâng điện cần đặt cọc bao nhiêu?', 'Tiền cọc tuỳ theo dòng xe và được hoàn lại trong 3 ngày làm việc sau khi trả thiết bị.'],
    ];
    $section = 'border-t border-line py-10 sm:py-14';
    $caption = 'mb-3 mt-8 text-xs font-bold uppercase tracking-[0.12em] text-muted first:mt-0';
@endphp

<x-layouts.app :seo="$seo">
    <div class="site-container">
        <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['Hệ thống giao diện', '/__styleguide'], ['Styleguide', null]]" />

        <header class="pb-10 pt-4">
            <x-ui.section-heading
                level="1"
                eyebrow="Design system"
                title="Styleguide Toshiko"
                subtitle="Mọi thành phần giao diện dùng chung của cửa hàng, ở đủ các trạng thái. Trang chỉ có ở môi trường local và testing."
            />
        </header>

        {{-- Tokens --}}
        <section class="{{ $section }}" aria-labelledby="sg-tokens">
            <x-ui.section-heading id="sg-tokens" title="Màu sắc và chữ" subtitle="Token trong resources/css/app.css" />
            <ul class="mt-6 grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                @foreach ($swatches as [$name, $hex, $class, $dark])
                    <li class="overflow-hidden rounded-md border border-line">
                        <div class="{{ $class }} flex h-16 items-end p-2 text-xs font-semibold {{ $dark ? 'text-white' : 'text-ink' }}">Aa</div>
                        <p class="px-2 py-1.5 text-xs leading-tight"><strong class="block text-ink">{{ $name }}</strong><span class="text-muted">{{ $hex }}</span></p>
                    </li>
                @endforeach
            </ul>
            <div class="mt-8 grid gap-8 lg:grid-cols-2">
                <div>
                    <p class="{{ $caption }}">font-display · Bricolage Grotesque</p>
                    <p class="font-display text-4xl font-bold leading-tight text-ink">Ghế massage trị liệu 4D</p>
                    <p class="mt-2 font-display text-2xl font-bold text-ink">Xe nâng điện ngồi lái 2 tấn</p>
                    <p class="mt-2 font-display text-xl font-semibold text-ink">Thuê máy làm đá theo tháng</p>
                </div>
                <div>
                    <p class="{{ $caption }}">font-sans · Be Vietnam Pro</p>
                    <p class="text-base">Miễn phí giao hàng và lắp đặt toàn quốc, bảo hành tại nhà, đổi trả trong 15 ngày. <strong class="font-semibold text-ink">Trả góp 0%</strong> qua thẻ tín dụng.</p>
                    <p class="mt-2 text-sm text-muted">Chữ phụ 14px màu muted: Đã bán 1.240 · 61 đánh giá · Bảo hành 6 năm.</p>
                    <p class="mt-2 text-[15px] font-medium">400 Thường · <span class="font-medium">500 Vừa</span> · <span class="font-semibold">600 Đậm vừa</span> · <span class="font-bold">700 Đậm</span></p>
                </div>
            </div>
        </section>

        {{-- Buttons --}}
        <section class="{{ $section }}" aria-labelledby="sg-buttons">
            <x-ui.section-heading id="sg-buttons" title="Nút bấm" subtitle="x-ui.button: 5 kiểu, 4 cỡ, trạng thái tải và vô hiệu" />
            <p class="{{ $caption }} !mt-6">Kiểu (size md)</p>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button variant="cta">Mua ngay</x-ui.button>
                <x-ui.button variant="primary">Thêm vào giỏ hàng</x-ui.button>
                <x-ui.button variant="outline">So sánh</x-ui.button>
                <x-ui.button variant="ghost">Xem chi tiết</x-ui.button>
                <x-ui.button variant="danger">Giữ suất ngay</x-ui.button>
            </div>
            <p class="{{ $caption }}">Cỡ sm · md · lg · xl</p>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button variant="cta" size="sm">Cỡ sm</x-ui.button>
                <x-ui.button variant="cta" size="md">Cỡ md</x-ui.button>
                <x-ui.button variant="cta" size="lg">Cỡ lg</x-ui.button>
                <x-ui.button variant="cta" size="xl" icon="heroicon-o-shopping-cart">Mua ngay – giao tận nhà</x-ui.button>
            </div>
            <p class="{{ $caption }}">Liên kết, biểu tượng, đang tải, vô hiệu</p>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button href="/bao-gia" variant="primary" icon="heroicon-o-document-text">Yêu cầu báo giá</x-ui.button>
                <x-ui.button href="tel:0981580000" variant="outline" icon="heroicon-o-phone">Gọi 0981 580 000</x-ui.button>
                <x-ui.button variant="cta" loading>Đang xử lý</x-ui.button>
                <x-ui.button variant="primary" loading>Đang xử lý</x-ui.button>
                <x-ui.button variant="primary" disabled>Hết hàng</x-ui.button>
                <x-ui.button variant="outline" disabled>Không khả dụng</x-ui.button>
            </div>
            <div class="mt-4 max-w-md">
                <x-ui.button variant="cta" size="xl" block>Đặt mua ngay</x-ui.button>
            </div>
        </section>

        {{-- Badges, rating, alerts --}}
        <section class="{{ $section }}" aria-labelledby="sg-small">
            <x-ui.section-heading id="sg-small" title="Nhãn, đánh giá, thông báo" href="/tin-tuc" link-label="Xem tất cả" />
            <p class="{{ $caption }} !mt-6">x-ui.badge</p>
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.badge tone="sale">-30%</x-ui.badge>
                <x-ui.badge tone="brand">Trả góp 0%</x-ui.badge>
                <x-ui.badge tone="brand">Hot Sale</x-ui.badge>
                <x-ui.badge tone="cta">Cho thuê</x-ui.badge>
                <x-ui.badge tone="ok">Còn hàng</x-ui.badge>
                <x-ui.badge tone="lav">Miễn phí lắp đặt</x-ui.badge>
                <x-ui.badge tone="neutral">Đặt trước</x-ui.badge>
                <x-ui.badge tone="dark" size="sm">Mới</x-ui.badge>
            </div>
            <p class="{{ $caption }}">x-ui.rating</p>
            <div class="flex flex-wrap items-center gap-6">
                <x-ui.rating :value="4.8" :count="61" size="sm" />
                <x-ui.rating :value="4.5" :count="1240" />
                <x-ui.rating :value="4.3" :count="54" stars size="lg" />
                <x-ui.rating :value="5" stars />
            </div>
            <p class="{{ $caption }}">x-ui.alert</p>
            <div class="grid gap-3 lg:grid-cols-2">
                <x-ui.alert type="info" title="Miễn phí vận chuyển">Đơn hàng ghế massage, máy chạy bộ và xe đạp tập được giao và lắp đặt miễn phí toàn quốc.</x-ui.alert>
                <x-ui.alert type="success" title="Đặt hàng thành công">Mã đơn hàng DH261129-4F7K2. Toshiko sẽ gọi xác nhận trong ít phút.</x-ui.alert>
                <x-ui.alert type="warning" title="Sắp hết suất ưu đãi" dismissible>Chỉ còn 5/10 suất flash sale cho sản phẩm này.</x-ui.alert>
                <x-ui.alert type="error" title="Thanh toán chưa thành công">Giao dịch bị ngân hàng từ chối. Bạn vui lòng thử lại hoặc chọn phương thức khác.</x-ui.alert>
            </div>
        </section>

        {{-- Product cards --}}
        <section class="{{ $section }}" aria-labelledby="sg-cards">
            <x-ui.section-heading id="sg-cards" title="Thẻ sản phẩm" subtitle="x-product.card ở chế độ bán: giảm giá, flash sale, trả góp, hot sale, cho thuê, liên hệ báo giá, thiếu ảnh" />
            <x-product.grid :products="$products" class="mt-6" />

            @if ($rentals->isNotEmpty())
                <x-ui.section-heading level="3" title="Chế độ cho thuê" subtitle="mode rental: giá thuê từ gói rẻ nhất, liên kết đến trang thuê" class="mt-10" />
                <x-product.grid :products="$rentals" mode="rental" class="mt-5" />
            @endif

            <p class="{{ $caption }}">x-product.price (sm · md · lg · xl)</p>
            <div class="flex flex-col gap-3">
                @foreach ($products->take(2) as $product)
                    <div class="flex flex-wrap items-baseline gap-x-8 gap-y-2">
                        <x-product.price :product="$product" size="sm" />
                        <x-product.price :product="$product" size="md" />
                        <x-product.price :product="$product" size="lg" discount />
                        <x-product.price :product="$product" size="xl" discount />
                    </div>
                @endforeach
                <x-product.price :quote="\App\Services\Catalog\PriceQuote::onRequest()" size="lg" />
            </div>
        </section>

        {{-- Forms --}}
        <section class="{{ $section }}" aria-labelledby="sg-forms">
            <x-ui.section-heading id="sg-forms" title="Biểu mẫu" subtitle="x-form.*: nhãn, dấu bắt buộc, gợi ý, lỗi, giá trị cũ" />
            <form action="/__styleguide" method="get" class="mt-6 grid gap-x-6 gap-y-5 md:grid-cols-2" novalidate>
                <x-form.input name="sg_name" label="Họ và tên" required autocomplete="name" placeholder="Nguyễn Văn A" />
                <x-form.input name="sg_phone" label="Số điện thoại" type="tel" required inputmode="tel" autocomplete="tel" placeholder="0981 580 000" hint="Toshiko chỉ gọi để xác nhận đơn hàng." />
                <x-form.input name="sg_email" label="Email" type="email" value="khach-hang@" autocomplete="email" error="Email không đúng định dạng." />
                <x-form.input name="sg_disabled" label="Mã đơn hàng" value="DH261129-4F7K2" disabled />
                <x-form.select name="sg_province" label="Tỉnh / thành phố" required placeholder="Chọn tỉnh / thành phố" :options="Provinces::groupedOptions()" value="ha-noi" autocomplete="address-level1" />
                <x-form.select name="sg_need" label="Nhu cầu" placeholder="Chọn nhu cầu" :options="['buy' => 'Mua thiết bị', 'rent' => 'Thuê thiết bị', 'maintenance' => 'Bảo trì']" error="Vui lòng chọn nhu cầu." />
                <x-form.textarea name="sg_note" label="Ghi chú đơn hàng" wrapper-class="md:col-span-2" placeholder="Thời gian nhận hàng, yêu cầu lắp đặt…" hint="Tối đa 500 ký tự." maxlength="500" />
                <fieldset class="md:col-span-2">
                    <legend class="mb-1 text-sm font-semibold text-ink">Tuỳ chọn</legend>
                    <div class="grid gap-x-6 sm:grid-cols-2">
                        <x-form.checkbox name="sg_vat" label="Xuất hoá đơn công ty" checked hint="Thông tin xuất hoá đơn được nhập ở bước sau." />
                        <x-form.checkbox name="sg_agree" error="Bạn cần đồng ý với điều khoản mua hàng.">
                            Tôi đồng ý với <a href="/chinh-sach-bao-mat" class="font-semibold text-brand underline">chính sách bảo mật</a>
                        </x-form.checkbox>
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="mb-1 text-sm font-semibold text-ink">Hình thức nhận hàng</legend>
                    <x-form.radio name="sg_ship" value="home" label="Giao tận nhà" checked />
                    <x-form.radio name="sg_ship" value="store" label="Nhận tại showroom" hint="Hơn 200 showroom trên toàn quốc." />
                </fieldset>
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-ink">Phương thức thanh toán (radio dạng thẻ)</legend>
                    <div class="grid gap-2.5">
                        <x-form.radio card name="sg_pay" value="cod" label="Thanh toán khi nhận hàng" hint="Kiểm tra hàng rồi mới thanh toán." checked />
                        <x-form.radio card name="sg_pay" value="vnpay" label="VNPay" hint="Thẻ ATM, thẻ quốc tế, quét mã QR." />
                    </div>
                </fieldset>
                <div class="flex flex-wrap items-center gap-4 md:col-span-2">
                    <div>
                        <p class="mb-1.5 text-sm font-semibold text-ink">Số lượng</p>
                        <x-form.qty name="sg_qty" :value="2" :max="5" />
                    </div>
                    <x-ui.button type="submit" variant="cta" size="lg" class="mt-6">Gửi biểu mẫu</x-ui.button>
                </div>
            </form>
        </section>

        {{-- Lead forms and modal --}}
        <section class="{{ $section }}" aria-labelledby="sg-lead">
            <x-ui.section-heading id="sg-lead" title="Form gọi lại và hộp thoại" subtitle="x-lead.callback-form (Alpine leadForm) và x-ui.modal" />
            <div class="mt-6 grid gap-6 lg:grid-cols-2">
                <div class="rounded-lg border border-sale/30 bg-sale-soft/50 p-5">
                    <p class="flex items-center gap-2 font-display text-lg font-bold text-sale"><x-ui.icon name="o-clock" class="size-5" />Để lại SĐT giữ suất ưu đãi</p>
                    <p class="mb-3 mt-1 text-sm text-ink-2">Giữ giá flash sale trước, mua sau. Tư vấn viên gọi lại xác nhận.</p>
                    <x-lead.callback-form source="styleguide-inline" :product="$products->first()" tone="danger" button="Giữ suất ngay" />
                </div>
                <div class="rounded-lg bg-lav p-5">
                    <p class="font-display text-lg font-bold text-ink">Cần tư vấn thuê thiết bị?</p>
                    <p class="mb-3 mt-1 text-sm text-ink-2">Bố cục dọc, có họ tên và nội dung.</p>
                    <x-lead.callback-form source="styleguide-stacked" layout="stacked" label="Số điện thoại" with-name with-message />
                </div>
            </div>
            <div class="mt-6 flex flex-wrap gap-3">
                <x-ui.button variant="primary" data-modal-open="callback" data-source="styleguide">Mở hộp thoại gọi lại</x-ui.button>
                <x-ui.button variant="outline" data-modal-open="sg-demo">Mở hộp thoại có chân</x-ui.button>
                <x-ui.button variant="ghost" x-data="{}" x-on:click="Shop.toast('Đã thêm sản phẩm vào giỏ hàng.')">Toast thành công</x-ui.button>
                <x-ui.button variant="ghost" x-data="{}" x-on:click="Shop.toast('Không kết nối được máy chủ.', 'error')">Toast lỗi</x-ui.button>
                <x-ui.button variant="ghost" x-data="{}" x-on:click="Shop.toast('Sản phẩm đã có trong danh sách so sánh.', 'info')">Toast thông tin</x-ui.button>
            </div>
        </section>

        {{-- Navigation helpers --}}
        <section class="{{ $section }}" aria-labelledby="sg-nav">
            <x-ui.section-heading id="sg-nav" title="Điều hướng" subtitle="x-ui.breadcrumb, x-ui.pagination, x-ui.section-heading" />
            <p class="{{ $caption }} !mt-6">Breadcrumb</p>
            <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['Ghế massage', '/ghe-massage'], ['Ghế massage cao cấp', '/ghe-massage/ghe-massage-cao-cap'], ['Ghế massage trị liệu 4D Toshiko T90', null]]" />
            <p class="{{ $caption }}">Phân trang (trang 5 / 20)</p>
            <x-ui.pagination :paginator="$paginator" class="justify-start" />
            <p class="{{ $caption }}">Tiêu đề khu vực căn giữa</p>
            <x-ui.section-heading align="center" eyebrow="Dịch vụ cho thuê" title="Thuê xe nâng điện, máy làm đá, pin xe nâng" subtitle="Giao lắp tận nơi, bảo trì trọn gói trong suốt thời gian thuê." level="3" />
        </section>

        {{-- Interactive widgets --}}
        <section class="{{ $section }}" aria-labelledby="sg-widgets">
            <x-ui.section-heading id="sg-widgets" title="Thành phần tương tác" subtitle="Alpine: gallery, countdown" />
            <div class="mt-6 grid gap-8 lg:grid-cols-2">
                <div x-data="gallery({ count: 4 })" x-on:keydown="onKeydown($event)" tabindex="0" class="rounded-lg outline-offset-4" role="region" aria-roledescription="Thư viện ảnh" aria-label="Hình ảnh sản phẩm">
                    <div class="relative aspect-[4/3] overflow-hidden rounded-lg border border-line bg-linear-to-b from-white to-lav" x-on:touchstart.passive="onTouchStart($event)" x-on:touchend.passive="onTouchEnd($event)">
                        @foreach (['chair', 'treadmill', 'forklift', 'ice-machine'] as $index => $picture)
                            <div data-gallery-slide x-show="is({{ $index }})" @if ($index > 0) x-cloak @endif class="absolute inset-0">
                                <x-img :src="'/images/styleguide/'.$picture.'.svg'" alt="Ảnh minh hoạ {{ $index + 1 }}" width="640" height="480" :loading="$index === 0 ? 'eager' : 'lazy'" class="size-full object-contain p-4" />
                            </div>
                        @endforeach
                        <button type="button" x-on:click="prev()" class="absolute left-3 top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white text-ink shadow-card hover:bg-lav" aria-label="Ảnh trước"><x-ui.icon name="o-arrow-left" class="size-5" /></button>
                        <button type="button" x-on:click="next()" class="absolute right-3 top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white text-ink shadow-card hover:bg-lav" aria-label="Ảnh sau"><x-ui.icon name="o-arrow-right" class="size-5" /></button>
                    </div>
                    <div class="no-scrollbar mt-3 flex gap-2 overflow-x-auto p-1">
                        @foreach (['chair', 'treadmill', 'forklift', 'ice-machine'] as $index => $picture)
                            <button type="button" data-gallery-thumb="{{ $index }}" x-on:click="go({{ $index }})" x-bind:aria-current="is({{ $index }}) ? 'true' : 'false'" class="size-16 shrink-0 overflow-hidden rounded-sm border border-line bg-white p-1 aria-[current=true]:border-brand aria-[current=true]:ring-2 aria-[current=true]:ring-brand/30" aria-label="Xem ảnh {{ $index + 1 }}">
                                <x-img :src="'/images/styleguide/'.$picture.'.svg'" alt="" width="64" height="64" class="size-full object-contain" />
                            </button>
                        @endforeach
                    </div>
                </div>
                <div class="space-y-6">
                    <div x-data="countdown(@js(now()->addHours(5)->addMinutes(20)->toIso8601String()))" class="flex flex-wrap items-center gap-3 rounded-md bg-sale px-4 py-3 text-white">
                        <span class="flex items-center gap-1.5 font-display text-lg font-bold"><x-ui.icon name="s-bolt" class="size-5 text-cta" />FLASH SALE</span>
                        <span class="text-sm">Kết thúc sau</span>
                        <span class="flex items-center gap-1 font-display text-lg font-bold" role="timer" aria-live="off">
                            <span class="min-w-9 rounded-xs bg-white px-1.5 py-0.5 text-center text-sale" x-text="hours">05</span>:
                            <span class="min-w-9 rounded-xs bg-white px-1.5 py-0.5 text-center text-sale" x-text="minutes">20</span>:
                            <span class="min-w-9 rounded-xs bg-white px-1.5 py-0.5 text-center text-sale" x-text="seconds">00</span>
                        </span>
                        <x-ui.badge tone="cta" class="ml-auto">Còn 5/10 suất</x-ui.badge>
                    </div>
                    <x-ui.empty-state title="Chưa có sản phẩm phù hợp" icon="heroicon-o-magnifying-glass">
                        Bạn hãy thử bỏ bớt bộ lọc hoặc tìm với từ khoá khác.
                        <x-slot:action>
                            <x-ui.button href="/" variant="primary">Xem tất cả sản phẩm</x-ui.button>
                            <x-ui.button variant="outline" data-modal-open="callback">Nhờ tư vấn</x-ui.button>
                        </x-slot:action>
                    </x-ui.empty-state>
                </div>
            </div>
        </section>

        {{-- FAQ and prose --}}
        <section class="{{ $section }}" aria-labelledby="sg-content">
            <x-ui.section-heading id="sg-content" title="Nội dung" subtitle="x-ui.faq và x-ui.prose (HTML từ trang quản trị)" />
            <div class="mt-6 grid gap-8 lg:grid-cols-2">
                <x-ui.faq :items="$faqs" />
                <x-ui.prose>
                    <h2>Ghế massage Toshiko có gì nổi bật?</h2>
                    <p>Ghế massage Toshiko ứng dụng <strong>con lăn 4D</strong> mô phỏng bàn tay chuyên viên trị liệu, kết hợp <a href="/ghe-massage">nhiệt hồng ngoại</a> và túi khí toàn thân.</p>
                    <ul>
                        <li>Bảo hành động cơ tới 20 năm, bảo trì trọn đời tại nhà.</li>
                        <li>Miễn phí giao hàng và lắp đặt toàn quốc.</li>
                    </ul>
                    <h3>Bảng so sánh nhanh</h3>
                    <table>
                        <thead><tr><th>Dòng máy</th><th>Con lăn</th><th>Bảo hành</th><th>Giá từ</th></tr></thead>
                        <tbody>
                            <tr><td>Toshiko T90</td><td>4D</td><td>6 năm</td><td>27.990.000đ</td></tr>
                            <tr><td>Toshiko T21 New</td><td>3D</td><td>5 năm</td><td>16.900.000đ</td></tr>
                        </tbody>
                    </table>
                    <blockquote><p>Mẹo: nên dùng ghế 15–20 phút mỗi lần, 1–2 lần mỗi ngày.</p></blockquote>
                    <ol>
                        <li>Chọn sản phẩm và đặt hàng trực tuyến.</li>
                        <li>Nhận cuộc gọi xác nhận trong 15 phút.</li>
                    </ol>
                </x-ui.prose>
            </div>
        </section>
    </div>

    @push('modals')
        <x-ui.modal name="sg-demo" title="Xác nhận huỷ đơn hàng" size="sm">
            <p class="text-[15px]">Bạn có chắc muốn huỷ đơn hàng <strong class="text-ink">DH261129-4F7K2</strong>? Thao tác này không thể hoàn tác.</p>
            <x-slot:footer>
                <x-ui.button variant="outline" data-modal-close>Giữ đơn hàng</x-ui.button>
                <x-ui.button variant="danger" data-modal-close>Huỷ đơn</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endpush
</x-layouts.app>
