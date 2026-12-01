{{--
    One order in a list (dashboard and order history): code, date, badges, total, link.
    Variables: $order (App\Models\Order; `items_count` when loaded with withCount)
--}}
@php
    use App\Enums\OrderStatus;
    use App\Enums\PaymentStatus;
    use App\Support\Money;

    $statusTone = match ($order->status) {
        OrderStatus::Pending => 'cta',
        OrderStatus::Completed => 'ok',
        OrderStatus::Cancelled => 'sale',
        OrderStatus::Refunded => 'neutral',
        default => 'brand',
    };
    $paymentTone = match ($order->payment_status) {
        PaymentStatus::Paid => 'ok',
        PaymentStatus::DepositPaid => 'brand',
        PaymentStatus::Failed => 'sale',
        default => 'neutral',
    };
@endphp
<li>
    <a href="{{ route('account.orders.show', $order->code) }}" class="block rounded-lg border border-line bg-white p-4 transition-shadow hover:shadow-card sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
            <div class="min-w-0">
                <p class="break-all font-display text-lg font-bold leading-tight text-ink">{{ $order->code }}</p>
                <p class="mt-1 text-[13px] text-muted">
                    {{ ($order->placed_at ?? $order->created_at)?->format('d/m/Y H:i') }}
                    @isset($order->items_count) · {{ $order->items_count }} sản phẩm @endisset
                </p>
            </div>
            <p class="font-display text-lg font-bold text-ink">{{ Money::format($order->grand_total) }}</p>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap gap-1.5">
                <x-ui.badge :tone="$statusTone">{{ $order->status->label() }}</x-ui.badge>
                <x-ui.badge :tone="$paymentTone">{{ $order->payment_status->label() }}</x-ui.badge>
            </div>
            <span class="inline-flex items-center gap-1 text-sm font-semibold text-brand">Xem chi tiết <x-ui.icon name="o-arrow-right" class="size-4" /></span>
        </div>
    </a>
</li>
