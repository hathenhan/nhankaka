{{--
    Order lookup (/tra-cuu-don-hang), also shown instead of an order page the visitor may not open.
    Never cached, noindex. Data: Sales\OrderController::lookupForm().
    Variables: $seo, $intro (string|null), $paymentResult (array{status, message}|null flashed by the gateway return)
--}}
<x-layouts.app :seo="$seo">
    <div class="site-container pb-12 pt-1 lg:pb-16">
        <x-ui.breadcrumb :items="[['Trang chủ', '/'], ['Tra cứu đơn hàng', null]]" />

        <div class="mx-auto mt-4 max-w-xl">
            <div class="rounded-lg border border-line bg-white p-6 sm:p-8">
                <span class="grid size-14 place-items-center rounded-full bg-lav text-brand">
                    <x-ui.icon name="o-magnifying-glass" class="size-7" />
                </span>
                <h1 class="mt-4 font-display text-[1.75rem] font-bold leading-tight text-ink sm:text-4xl">Tra cứu đơn hàng</h1>
                <p class="mt-2 text-[15px] leading-relaxed text-ink-2">
                    {{ $intro ?? 'Nhập mã đơn hàng (trong email hoặc tin nhắn xác nhận) và số điện thoại đặt hàng để xem tình trạng đơn.' }}
                </p>

                @if (is_array($paymentResult) && filled($paymentResult['message'] ?? null))
                    <x-ui.alert type="warning" class="mt-4">{{ $paymentResult['message'] }}</x-ui.alert>
                @endif

                @error('lookup')
                    <x-ui.alert type="error" class="mt-4">{{ $message }}</x-ui.alert>
                @enderror

                <form method="post" action="{{ route('orders.find') }}" class="mt-5 space-y-4" x-data="{ sending: false }" x-on:submit="sending = true">
                    @csrf
                    <div class="hidden" aria-hidden="true">
                        <label for="lookup-website">Website</label>
                        <input id="lookup-website" type="text" name="website" value="" tabindex="-1" autocomplete="off">
                    </div>
                    <x-form.input name="code" label="Mã đơn hàng" required maxlength="30" autocomplete="off" autocapitalize="characters" placeholder="Ví dụ: DH251129-4F7K2" class="uppercase placeholder:normal-case" />
                    <x-form.input name="phone" label="Số điện thoại đặt hàng" type="tel" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="09xx xxx xxx" />
                    <x-ui.button type="submit" variant="cta" size="lg" block icon="heroicon-o-magnifying-glass" x-bind:aria-busy="sending">Tra cứu</x-ui.button>
                </form>
            </div>

            <p class="mt-4 text-center text-sm text-muted">
                Đã có tài khoản? <a href="/tai-khoan/don-hang" class="font-semibold text-brand underline-offset-2 hover:underline">Xem đơn hàng trong tài khoản</a>
            </p>
        </div>
    </div>
</x-layouts.app>
