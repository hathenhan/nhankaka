{{--
    Instruction page shown after choosing "Chuyển khoản ngân hàng" (PaymentManager::start()).

    Variables: $order (Order), $payment (Payment), $transfer (TransferInstructions).
--}}
@php
    use App\Support\Money;
    use App\Support\Seo\SeoData;

    $seo = SeoData::make()->title('Chuyển khoản cho đơn hàng '.$order->code)->noindex();
@endphp

<x-layouts.minimal :seo="$seo" :back-url="$order->signedUrl()" back-label="Quay lại đơn hàng">
    <div class="site-container py-8 sm:py-12">
        <div class="mx-auto max-w-3xl">
            <p class="text-sm font-semibold text-brand">Đơn hàng {{ $order->code }}</p>
            <h1 class="mt-1 text-[1.75rem] leading-tight sm:text-4xl">Chuyển khoản để hoàn tất đơn hàng</h1>
            <p class="mt-3 text-base text-ink-2">
                @if ($transfer->amount > 0)
                    Vui lòng chuyển <strong class="font-semibold text-ink">{{ Money::format($transfer->amount) }}</strong>
                    ({{ mb_strtolower($payment->purpose->label()) }}) theo thông tin bên dưới.
                @else
                    Đơn hàng không còn khoản nào cần thanh toán.
                @endif
                Đơn hàng được xác nhận ngay khi Toshiko nhận được tiền, thường trong vài phút.
            </p>

            <div class="mt-6">
                @include('payment.partials.bank-transfer', ['order' => $order, 'transfer' => $transfer])
            </div>

            <div class="mt-6 flex flex-wrap gap-3">
                <x-ui.button :href="$order->signedUrl()" variant="cta" size="lg" icon="heroicon-o-clipboard-document-check">Xem đơn hàng</x-ui.button>
                <x-ui.button href="/" variant="outline" size="lg">Tiếp tục mua sắm</x-ui.button>
            </div>
        </div>
    </div>
</x-layouts.minimal>
