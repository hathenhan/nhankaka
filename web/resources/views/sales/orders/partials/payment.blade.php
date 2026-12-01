{{--
    Payment state of an order and the right next step. Included by orders/show with its variables:
    $order, $closed, $dueNow, $outstanding, $gateways, $methodLabel, $methodIsOnline, $card.

    Paying (again) always goes through POST /don-hang/{code}/thanh-toan (payment.start): the amount is
    decided by the payment module from the order, never by this page.
--}}
@php
    use App\Enums\PaymentOption;
    use App\Enums\PaymentStatus;
    use App\Support\Money;

    $method = (string) $order->payment_method;
    $isDeposit = $order->payment_option === PaymentOption::Deposit;
    $failed = $order->payment_status === PaymentStatus::Failed
        || ($methodIsOnline && $order->payments->isNotEmpty() && $order->paid_total <= 0);
    $otherGateways = array_diff_key($gateways, [$method => true]);
@endphp

@if (! $closed)
    <section class="{{ $card }}" aria-labelledby="order-payment">
        <h2 id="order-payment" class="font-display text-xl font-bold text-ink">Thanh toán</h2>

        @if ($dueNow <= 0)
            {{-- Nothing to pay to confirm the order. --}}
            <div class="mt-3 flex items-start gap-3 rounded-md bg-ok-soft px-4 py-3.5 text-[15px] text-ink">
                <x-ui.icon name="o-check-circle" class="mt-0.5 size-6 shrink-0 text-ok" />
                <p>
                    @if ($order->paid_total <= 0)
                        Đơn hàng không có khoản nào cần thanh toán trước.
                    @elseif ($outstanding > 0)
                        Toshiko đã nhận <strong class="font-semibold">{{ Money::format($order->paid_total) }}</strong>{{ $isDeposit ? ' tiền đặt cọc' : '' }}.
                        Phần còn lại <strong class="font-semibold">{{ Money::format($outstanding) }}</strong> thanh toán khi nhận hàng.
                    @else
                        Toshiko đã nhận đủ <strong class="font-semibold">{{ Money::format($order->paid_total) }}</strong>. Cảm ơn bạn!
                    @endif
                </p>
            </div>
            @if ($order->paid_total > 0 && $order->payableTotal() < $order->grand_total + $order->deposit_total)
                <p class="mt-3 text-sm leading-relaxed text-ink-2">Các kỳ thuê tiếp theo được thanh toán theo hợp đồng thuê.</p>
            @endif
        @elseif ($method === 'bank_transfer' && isset($gateways['bank_transfer']))
            <p class="mt-2 text-[15px] leading-relaxed text-ink-2">
                Vui lòng chuyển khoản <strong class="font-semibold text-ink">{{ Money::format($dueNow) }}</strong>{{ $isDeposit ? ' tiền đặt cọc' : '' }} theo thông tin bên dưới.
                Đơn hàng được xác nhận ngay khi Toshiko nhận được tiền, thường trong vài phút.
            </p>
            <div class="mt-4">
                @include('payment.partials.bank-transfer', ['order' => $order, 'amount' => $dueNow, 'heading' => ''])
            </div>
        @elseif ($method === 'cod')
            <div class="mt-3 flex items-start gap-3 rounded-md bg-lav px-4 py-3.5 text-[15px] text-ink">
                <x-ui.icon name="o-banknotes" class="mt-0.5 size-6 shrink-0 text-brand" />
                <p>
                    Bạn thanh toán <strong class="font-semibold">{{ Money::format($dueNow) }}</strong> cho nhân viên giao hàng khi nhận hàng, bằng tiền mặt hoặc chuyển khoản.
                    Bạn được kiểm tra hàng trước khi thanh toán.
                </p>
            </div>
        @elseif ($methodIsOnline)
            <x-ui.alert :type="$failed ? 'warning' : 'info'" class="mt-3">
                @if ($failed)
                    Đơn hàng chưa được thanh toán qua {{ $methodLabel }}. Bạn chưa bị trừ tiền; hãy thanh toán lại để Toshiko xác nhận đơn.
                @else
                    Đơn hàng đang chờ thanh toán <strong class="font-semibold">{{ Money::format($dueNow) }}</strong> qua {{ $methodLabel }}.
                @endif
            </x-ui.alert>
        @else
            <p class="mt-2 text-[15px] leading-relaxed text-ink-2">
                Phương thức đã chọn: <strong class="font-semibold text-ink">{{ $methodLabel }}</strong>. Nhân viên Toshiko sẽ liên hệ để hướng dẫn thanh toán {{ Money::format($dueNow) }}.
            </p>
        @endif

        @if ($dueNow > 0 && $gateways !== [])
            @if ($methodIsOnline && isset($gateways[$method]))
                {{-- Unpaid online method: pay again right away, or switch. --}}
                <form method="post" action="{{ route('payment.start', ['order' => $order->code]) }}" class="mt-4" x-data="{ sending: false }" x-on:submit="sending = true">
                    @csrf
                    @include('payment.partials.methods', ['name' => 'gateway', 'gateways' => $gateways, 'selected' => $method, 'legend' => 'Chọn phương thức thanh toán'])
                    <x-ui.button type="submit" variant="cta" size="lg" class="mt-4 w-full sm:w-auto" icon="heroicon-o-arrow-path" x-bind:aria-busy="sending">
                        {{ $failed ? 'Thanh toán lại' : 'Thanh toán ngay' }} {{ Money::format($dueNow) }}
                    </x-ui.button>
                </form>
            @elseif ($otherGateways !== [])
                <details class="group mt-4 rounded-md border border-line">
                    <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-4 text-[15px] font-semibold text-brand marker:hidden [&::-webkit-details-marker]:hidden">
                        Đổi phương thức thanh toán
                        <x-ui.icon name="o-chevron-down" class="size-5 transition-transform group-open:rotate-180" />
                    </summary>
                    <form method="post" action="{{ route('payment.start', ['order' => $order->code]) }}" class="border-t border-line p-4" x-data="{ sending: false }" x-on:submit="sending = true">
                        @csrf
                        @include('payment.partials.methods', ['name' => 'gateway', 'gateways' => $otherGateways, 'legend' => 'Thanh toán '.Money::format($dueNow).' bằng'])
                        <x-ui.button type="submit" variant="primary" size="lg" class="mt-4 w-full sm:w-auto" x-bind:aria-busy="sending">Tiếp tục</x-ui.button>
                    </form>
                </details>
            @endif
        @endif
    </section>
@endif
