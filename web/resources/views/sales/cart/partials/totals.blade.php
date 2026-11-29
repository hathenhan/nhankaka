{{--
    The amounts of a cart (docs/ARCHITECTURE.md §6) as a definition list. Used by the cart summary
    and the checkout summary.
    Variables: $totals (CartTotals); $payNow (bool, default true: show the "Cần thanh toán ngay" block when it differs from the total)
--}}
@php
    use App\Support\Money;

    $payNow = $payNow ?? true;
@endphp

<dl class="mt-4 space-y-2.5 border-t border-line pt-4 text-[15px] text-ink-2">
    @if ($totals->hasSale())
        <div class="flex justify-between gap-4">
            <dt>Tạm tính sản phẩm</dt>
            <dd class="shrink-0 whitespace-nowrap font-semibold text-ink">{{ Money::format($totals->subtotal) }}</dd>
        </div>
    @endif

    @if ($totals->hasRental())
        <div class="flex justify-between gap-4">
            <dt>Phí thuê <span class="text-[13px] text-muted">(cả thời gian thuê)</span></dt>
            <dd class="shrink-0 whitespace-nowrap font-semibold text-ink">{{ Money::format($totals->rentalTotal) }}</dd>
        </div>
    @endif

    @if ($totals->discountTotal > 0)
        <div class="flex justify-between gap-4 text-ok">
            <dt>Giảm giá @if ($totals->couponCode)<span class="text-[13px]">({{ $totals->couponCode }})</span>@endif</dt>
            <dd class="font-semibold">−{{ Money::format($totals->discountTotal) }}</dd>
        </div>
    @endif

    <div class="flex justify-between gap-4">
        <dt>Phí vận chuyển</dt>
        <dd class="text-right font-semibold text-ink">
            @if ($totals->shippingFee > 0)
                {{ Money::format($totals->shippingFee) }}
            @elseif ($totals->deliveryQuotedLater && ! $totals->hasSale())
                Báo sau
            @else
                <span class="text-ok">Miễn phí</span>
            @endif
        </dd>
    </div>
    @if ($totals->deliveryQuotedLater)
        <p class="-mt-1 text-[13px] leading-snug text-muted">Phí giao nhận thiết bị thuê được báo khi Toshiko xác nhận đơn.</p>
    @endif

    <div class="flex items-baseline justify-between gap-4 border-t border-line pt-3">
        <dt class="font-semibold text-ink">Tổng cộng</dt>
        <dd class="shrink-0 whitespace-nowrap font-display text-2xl font-bold tracking-tight text-sale">{{ Money::format($totals->grandTotal) }}</dd>
    </div>
    <p class="-mt-1.5 text-right text-[13px] text-muted">Đã bao gồm VAT</p>

    @if ($totals->depositTotal > 0)
        <div class="flex justify-between gap-4">
            <dt>Tiền cọc thuê <span class="text-[13px] text-muted">(hoàn lại khi trả thiết bị)</span></dt>
            <dd class="shrink-0 whitespace-nowrap font-semibold text-ink">{{ Money::format($totals->depositTotal) }}</dd>
        </div>
    @endif
</dl>

@if ($payNow && $totals->hasRental())
    <div class="mt-4 rounded-md bg-lav px-4 py-3.5">
        <div class="flex items-baseline justify-between gap-4">
            <p class="min-w-0 text-[15px] font-semibold text-ink">Cần thanh toán để xác nhận đơn</p>
            <p class="shrink-0 whitespace-nowrap font-display text-xl font-bold tracking-tight text-ink">{{ Money::format($totals->payNowFull) }}</p>
        </div>
        <p class="mt-1.5 text-[13px] leading-relaxed text-ink-2">
            Gồm {{ collect([
                $totals->hasSale() ? 'tiền hàng' : null,
                $totals->firstPeriod < $totals->rentalTotal ? 'phí thuê tháng đầu' : 'phí thuê',
                $totals->depositTotal > 0 ? 'tiền cọc' : null,
            ])->filter()->join(', ', ' và ') }}.
            @if ($totals->payLater() > 0 && $totals->firstPeriod < $totals->rentalTotal)
                Các tháng thuê tiếp theo ({{ Money::format($totals->rentalTotal - $totals->firstPeriod) }}) thanh toán theo hợp đồng thuê.
            @endif
            Nếu chọn thanh toán khi nhận, bạn trả khoản này lúc nhận thiết bị.
        </p>
    </div>
@endif
