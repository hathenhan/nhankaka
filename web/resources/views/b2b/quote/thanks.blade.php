{{--
    Thank-you page after a quote request (/bao-gia/cam-on/{code}). noindex, never cached.
    Data: App\Http\Controllers\B2b\QuoteController::thanks().
--}}
@php $tel = \App\View\Storefront::tel($site['hotline'] ?? null); @endphp
<x-layouts.app :seo="$seo">
    <div class="site-container max-w-3xl py-8 lg:py-12" x-data="quoteThanks({{ \Illuminate\Support\Js::from(['code' => $quote->code, 'need' => $quote->need->value]) }})">
        <div class="rounded-lg border border-line bg-white p-6 text-center shadow-card sm:p-10" role="status">
            <span class="mx-auto grid size-16 place-items-center rounded-full bg-ok-soft text-ok"><x-ui.icon name="o-check-circle" class="size-9" /></span>
            <h1 class="mt-4 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl">Toshiko đã nhận yêu cầu báo giá</h1>
            <p class="mx-auto mt-2 max-w-xl text-[15px] leading-relaxed text-ink-2 sm:text-base">Cảm ơn bạn. Chuyên viên sẽ liên hệ theo số điện thoại bạn đã để lại trong giờ làm việc{{ filled($site['hours']) ? ' ('.$site['hours'].')' : '' }}.</p>

            <div class="mx-auto mt-6 inline-block rounded-md border border-dashed border-brand bg-lav px-6 py-4">
                <p class="text-sm text-muted">Mã yêu cầu của bạn</p>
                <p class="font-display text-2xl font-bold tracking-wide text-brand sm:text-3xl" data-quote-code>{{ $quote->code }}</p>
            </div>
            <dl class="mx-auto mt-5 grid max-w-md gap-1 text-left text-[15px] sm:grid-cols-[auto_1fr] sm:gap-x-4">
                <dt class="text-muted">Nhu cầu</dt><dd class="font-semibold text-ink">{{ $quote->need->label() }}</dd>
                @if ($quote->product)
                    <dt class="text-muted">Sản phẩm</dt><dd class="font-semibold text-ink">{{ $quote->product->name }}</dd>
                @endif
                <dt class="text-muted">Số lượng</dt><dd class="font-semibold text-ink">{{ $quote->quantity }}</dd>
            </dl>
        </div>

        <section class="mt-6 rounded-lg border border-line bg-white p-5 sm:p-7" aria-labelledby="next-steps">
            <h2 id="next-steps" class="font-display text-xl font-bold text-ink">Các bước tiếp theo</h2>
            <ol class="mt-4 space-y-4">
                @foreach ([['Xác nhận nhu cầu', 'Trong giờ làm việc, chuyên viên gọi để xác nhận tải trọng, thời gian sử dụng và địa điểm giao lắp.'], ['Gửi báo giá chi tiết', 'Báo giá có cấu hình đề xuất, giá thiết bị hoặc giá thuê, tiền cọc, vận chuyển và thuế VAT, gửi sau khi xác nhận nhu cầu.'], ['Ký hợp đồng, giao lắp', 'Sau khi bạn đồng ý, Toshiko ký hợp đồng, giao thiết bị, lắp đặt và hướng dẫn vận hành tận nơi.']] as $i => [$head, $text])
                    <li class="flex gap-3.5"><span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand text-sm font-bold text-white">{{ $i + 1 }}</span><span class="text-[15px] text-ink-2"><strong class="block text-ink">{{ $head }}</strong>{{ $text }}</span></li>
                @endforeach
            </ol>
        </section>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
            @if ($tel)
                <x-ui.button :href="$tel" variant="cta" size="lg" class="font-bold" icon="heroicon-o-phone">Gọi hotline {{ $site['hotline'] }}</x-ui.button>
            @endif
            <x-ui.button href="/" variant="outline" size="lg">Về trang chủ</x-ui.button>
            <x-ui.button href="/chon-pin-xe-nang" variant="ghost" size="lg">Chọn pin xe nâng</x-ui.button>
        </div>
    </div>
</x-layouts.app>
