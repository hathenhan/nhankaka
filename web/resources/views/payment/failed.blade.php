{{--
    A payment could not be started (gateway down or refusing, method switched off, nothing left to
    pay). Returned by PaymentManager::start() as view `payment.failed`.

    Variables: $order (Order), $message (string, Vietnamese), $payment (Payment|null).
--}}
@php
    use App\Support\Seo\SeoData;
    use App\View\Storefront;

    $seo = SeoData::make()->title('Chưa khởi tạo được thanh toán')->noindex();
    $site = Storefront::site();
    $salesTel = Storefront::tel($site['hotline_sales'] ?? null);
@endphp

<x-layouts.minimal :seo="$seo" :back-url="$order->signedUrl()" back-label="Quay lại đơn hàng">
    <div class="site-container py-10 sm:py-16">
        <div class="mx-auto max-w-2xl rounded-lg border border-line bg-white p-6 text-center sm:p-10">
            <span class="mx-auto grid size-16 place-items-center rounded-full bg-sale-soft text-sale">
                <x-ui.icon name="o-exclamation-triangle" class="size-8" />
            </span>
            <h1 class="mt-5 text-2xl sm:text-3xl">Chưa khởi tạo được thanh toán</h1>
            <p class="mt-3 text-base text-ink-2" role="alert">{{ $message }}</p>
            <p class="mt-2 text-sm text-muted">
                Đơn hàng <strong class="font-semibold text-ink-2">{{ $order->code }}</strong> của bạn vẫn được giữ.
                Bạn chưa bị trừ tiền cho lần thanh toán này.
            </p>

            <div class="mt-7 flex flex-wrap justify-center gap-3">
                <x-ui.button :href="$order->signedUrl()" variant="cta" size="lg" icon="heroicon-o-arrow-path">Chọn phương thức khác</x-ui.button>
                @if ($salesTel)
                    <x-ui.button :href="$salesTel" variant="outline" size="lg" icon="heroicon-o-phone">Gọi {{ $site['hotline_sales'] }}</x-ui.button>
                @endif
            </div>
        </div>
    </div>
</x-layouts.minimal>
