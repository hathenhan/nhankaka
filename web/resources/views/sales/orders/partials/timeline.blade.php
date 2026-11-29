{{--
    Status timeline of an order. Variables: $order (Order with statusHistories).
    Only statuses and their times are shown: history notes are internal.
--}}
@php
    use App\Enums\OrderStatus;

    $steps = [
        [OrderStatus::Pending, 'Đã đặt hàng', 'heroicon-o-clipboard-document-check'],
        [OrderStatus::Confirmed, 'Đã xác nhận', 'heroicon-o-check-badge'],
        [OrderStatus::Processing, 'Chuẩn bị hàng', 'heroicon-o-cube'],
        [OrderStatus::Shipping, 'Đang giao', 'heroicon-o-truck'],
        [OrderStatus::Completed, 'Hoàn thành', 'heroicon-o-home'],
    ];

    $times = [OrderStatus::Pending->value => $order->placed_at];
    foreach ($order->statusHistories as $history) {
        $times[$history->to_status->value] ??= $history->created_at;
    }

    $isClosed = in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true);
    $reached = 0;
    foreach ($steps as $index => [$status]) {
        if ($isClosed ? isset($times[$status->value]) : $status === $order->status) {
            $reached = $index;
        }
    }
@endphp

<div class="mt-6 border-t border-line pt-5 text-left">
    @if ($isClosed)
        <x-ui.alert type="{{ $order->status === OrderStatus::Refunded ? 'info' : 'error' }}" title="{{ $order->status === OrderStatus::Refunded ? 'Đơn hàng đã được hoàn tiền' : 'Đơn hàng đã huỷ' }}">
            @if ($order->cancelled_at)
                Huỷ lúc {{ $order->cancelled_at->format('H:i d/m/Y') }}.
            @endif
            Nếu cần đặt lại hoặc có thắc mắc, vui lòng gọi hotline để được hỗ trợ.
        </x-ui.alert>
    @else
        <ol class="grid grid-cols-5 gap-1" aria-label="Tiến trình đơn hàng">
            @foreach ($steps as $index => [$status, $label, $icon])
                @php $done = $index <= $reached; @endphp
                <li class="relative flex flex-col items-center text-center" @if ($index === $reached) aria-current="step" @endif>
                    @if ($index > 0)
                        <span class="absolute right-1/2 top-5 -z-0 h-0.5 w-full {{ $done ? 'bg-brand' : 'bg-line-2' }}" aria-hidden="true"></span>
                    @endif
                    <span class="relative z-[1] grid size-10 place-items-center rounded-full border-2 {{ $done ? 'border-brand bg-brand text-white' : 'border-line-2 bg-white text-muted' }}">
                        {{ \App\View\Storefront::icon($icon, 'size-5') }}
                    </span>
                    <span class="mt-2 text-[12px] font-semibold leading-tight sm:text-sm {{ $done ? 'text-ink' : 'text-muted' }}">{{ $label }}</span>
                    @if ($done && isset($times[$status->value]))
                        <span class="mt-0.5 text-[11px] leading-tight text-muted sm:text-xs">{{ $times[$status->value]->format('H:i d/m') }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
