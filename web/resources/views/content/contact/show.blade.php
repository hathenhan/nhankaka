{{--
    Contact page (/lien-he). ?sent=1 shows a static thank-you (the page stays cacheable).
    Data: App\Http\Controllers\Content\ContactController::show().
--}}
@php
    $tel = fn (?string $n) => preg_replace('/\D+/', '', (string) $n);
@endphp
<x-layouts.app :seo="$seo">
    <div class="border-b border-line bg-white">
        <div class="site-container pb-5 pt-1 lg:pb-7">
            <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['Liên hệ', null]]" />
            <h1 class="mt-2 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl lg:text-[2.75rem]">Liên hệ Toshiko</h1>
            <p class="mt-3 max-w-3xl text-[15px] leading-relaxed text-ink-2 sm:text-base">Gọi hotline hoặc gửi yêu cầu, chuyên viên sẽ tư vấn sản phẩm, báo giá và lịch giao lắp cho bạn trong thời gian sớm nhất.</p>
        </div>
    </div>

    <div class="site-container grid gap-6 py-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-10 lg:py-10">
        <section aria-labelledby="company-title" class="space-y-4">
            <h2 id="company-title" class="font-display text-2xl font-bold text-ink">Thông tin liên hệ</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
                @if (filled($company['hotline_sales']))
                    <a href="tel:{{ $tel($company['hotline_sales']) }}" class="flex items-center gap-4 rounded-md border border-line bg-white p-4 transition-shadow hover:shadow-pop">
                        <span class="grid size-12 shrink-0 place-items-center rounded-full bg-brand text-white"><x-ui.icon name="o-phone" class="size-6" /></span>
                        <span><span class="block text-sm text-muted">Hotline tư vấn bán hàng</span><span class="block font-display text-xl font-bold text-ink">{{ $company['hotline_sales'] }}</span></span>
                    </a>
                @endif
                @if (filled($company['hotline_warranty']))
                    <a href="tel:{{ $tel($company['hotline_warranty']) }}" class="flex items-center gap-4 rounded-md border border-line bg-white p-4 transition-shadow hover:shadow-pop">
                        <span class="grid size-12 shrink-0 place-items-center rounded-full bg-lav text-brand"><x-ui.icon name="o-wrench-screwdriver" class="size-6" /></span>
                        <span><span class="block text-sm text-muted">Hotline bảo hành</span><span class="block font-display text-xl font-bold text-ink">{{ $company['hotline_warranty'] }}</span></span>
                    </a>
                @endif
            </div>

            <dl class="space-y-3 rounded-md border border-line bg-white p-4 text-[15px] sm:p-5">
                @if (filled($company['name']))
                    <div><dt class="text-sm text-muted">Đơn vị</dt><dd class="font-semibold text-ink">{{ $company['name'] }}</dd></div>
                @endif
                @if (filled($company['address']))
                    <div><dt class="text-sm text-muted">Địa chỉ trụ sở</dt><dd class="font-semibold text-ink">{{ $company['address'] }}</dd></div>
                @endif
                @if (filled($company['hours']))
                    <div><dt class="text-sm text-muted">Giờ làm việc</dt><dd class="font-semibold text-ink">{{ $company['hours'] }} (cả tuần)</dd></div>
                @endif
                @if (filled($company['email']))
                    <div><dt class="text-sm text-muted">Email</dt><dd><a href="mailto:{{ $company['email'] }}" class="font-semibold text-brand hover:underline">{{ $company['email'] }}</a></dd></div>
                @endif
                @if (filled($company['tax_code']))
                    <div><dt class="text-sm text-muted">Mã số thuế</dt><dd class="font-semibold text-ink">{{ $company['tax_code'] }}</dd></div>
                @endif
            </dl>

            <div class="flex flex-wrap gap-2">
                @foreach ([['Zalo', $company['zalo_url']], ['Messenger', $company['messenger_url']], ['Facebook', $company['facebook_url']]] as [$label, $link])
                    @if (filled($link))
                        <a href="{{ $link }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-full border border-line-2 bg-white px-4 text-sm font-semibold text-ink hover:border-brand hover:text-brand">{{ $label }}</a>
                    @endif
                @endforeach
                <a href="/cua-hang" class="inline-flex min-h-11 items-center rounded-full border border-brand bg-lav px-4 text-sm font-semibold text-brand hover:bg-brand hover:text-white">Tìm showroom gần bạn</a>
            </div>
        </section>

        <section aria-labelledby="form-title" class="rounded-lg border border-line bg-white p-5 shadow-card sm:p-7">
            @if ($sent)
                <div class="flex flex-col items-center py-8 text-center" role="status">
                    <span class="grid size-16 place-items-center rounded-full bg-ok-soft text-ok"><x-ui.icon name="o-check-circle" class="size-9" /></span>
                    <h2 id="form-title" class="mt-4 font-display text-2xl font-bold text-ink">Cảm ơn bạn đã liên hệ Toshiko</h2>
                    <p class="mt-2 max-w-md text-[15px] leading-relaxed text-ink-2">Yêu cầu của bạn đã được ghi nhận. Chuyên viên sẽ gọi lại trong thời gian sớm nhất, trong giờ làm việc {{ $company['hours'] }}.</p>
                    <div class="mt-5 flex flex-wrap justify-center gap-3">
                        <x-ui.button href="/" variant="outline">Về trang chủ</x-ui.button>
                        <x-ui.button href="/lien-he" variant="ghost">Gửi yêu cầu khác</x-ui.button>
                    </div>
                </div>
            @else
                <h2 id="form-title" class="font-display text-2xl font-bold text-ink">Gửi yêu cầu tư vấn</h2>
                <p class="mt-1 text-[15px] text-muted">Các trường có dấu <span class="text-sale">*</span> là bắt buộc.</p>

                <form action="/lien-he" method="post" novalidate class="mt-5 space-y-4">
                    @csrf
                    <div class="hidden" aria-hidden="true">
                        <label for="contact-website">Website</label>
                        <input type="text" name="website" id="contact-website" tabindex="-1" autocomplete="off">
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.input name="name" label="Họ và tên" required autocomplete="name" maxlength="120" placeholder="Nguyễn Văn A" />
                        <x-form.input name="phone" type="tel" label="Số điện thoại" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="0981 580 000" />
                    </div>
                    <x-form.input name="email" type="email" label="Email (không bắt buộc)" autocomplete="email" maxlength="190" placeholder="ban@example.com" />
                    <x-form.textarea name="message" label="Nội dung cần tư vấn" required :rows="5" maxlength="2000" placeholder="Bạn quan tâm sản phẩm nào, cần mua hay thuê, khu vực giao lắp?" />
                    <x-ui.button type="submit" variant="cta" size="lg" class="w-full font-bold sm:w-auto">Gửi yêu cầu</x-ui.button>
                </form>
            @endif
        </section>
    </div>
</x-layouts.app>
