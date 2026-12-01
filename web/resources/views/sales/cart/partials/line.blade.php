{{--
    One cart line. Variables: $line (App\Services\Sales\CartLine)
    The steppers call the `cartPage` component: update(id) reads the line's inputs.
--}}
@php
    use App\Support\Money;

    $rental = $line->rental;
    $plan = $line->plan;
@endphp

<li class="relative p-4 transition-opacity sm:p-5" data-line="{{ $line->id }}" x-bind:class="pending === '{{ $line->id }}' && 'opacity-60'">
    <div class="flex gap-4">
        <a href="{{ $line->url() }}" class="block size-20 shrink-0 overflow-hidden rounded-md border border-line bg-white sm:size-24" tabindex="-1" aria-hidden="true">
            <x-img :src="$line->imagePath()" alt="" width="96" height="96" sizes="96px" class="size-full object-contain" />
        </a>

        <div class="min-w-0 flex-1">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    @if ($line->isRental())
                        <x-ui.badge tone="brand" size="sm" class="mb-1.5">Thuê thiết bị</x-ui.badge>
                    @elseif ($line->isFlashSale)
                        <x-ui.badge tone="sale" size="sm" class="mb-1.5">Flash sale</x-ui.badge>
                    @endif
                    <h3 class="text-[15px] font-semibold leading-snug text-ink sm:text-base">
                        <a href="{{ $line->url() }}" class="hover:text-brand">{{ $line->name() }}</a>
                    </h3>
                    @if ($line->variantName())
                        <p class="mt-0.5 text-[13px] text-muted">Phiên bản: {{ $line->variantName() }}</p>
                    @endif
                </div>

                <form method="post" action="{{ route('cart.remove', ['line' => $line->id]) }}" x-on:submit.prevent="remove('{{ $line->id }}')" class="-mr-2 -mt-2 shrink-0">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="grid size-11 place-items-center rounded-full text-muted hover:bg-sale-soft hover:text-sale" aria-label="Xoá {{ $line->name() }} khỏi giỏ hàng">
                        <x-ui.icon name="o-trash" class="size-5" />
                    </button>
                </form>
            </div>

            @if ($rental)
                <dl class="mt-2 space-y-0.5 text-[13px] text-ink-2">
                    <div class="flex flex-wrap gap-x-1.5"><dt class="shrink-0 text-muted">Gói thuê:</dt><dd class="font-medium">{{ $plan?->name }} · {{ Money::format($line->unitPrice) }}/{{ $rental->unit->unitLabel() }}</dd></div>
                    <div class="flex flex-wrap gap-x-1.5"><dt class="shrink-0 text-muted">Thời gian:</dt><dd class="font-medium">{{ $line->periodLabel() }}</dd></div>
                    <div class="flex flex-wrap gap-x-1.5"><dt class="shrink-0 text-muted">Tiền cọc:</dt><dd class="font-medium">{{ $line->deposit() > 0 ? Money::format($line->deposit()).' (hoàn lại)' : 'Không cần cọc' }}</dd></div>
                    <div class="flex flex-wrap gap-x-1.5"><dt class="shrink-0 text-muted">Phí giao nhận:</dt><dd class="font-medium">{{ $line->deliveryFee() === null ? 'Báo sau' : ($line->deliveryFee() > 0 ? Money::format($line->deliveryFee()) : 'Miễn phí') }}</dd></div>
                </dl>
            @endif

            <div class="mt-3 flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <p class="mb-1 text-xs font-medium text-muted">Số lượng</p>
                        <x-form.qty
                            name="quantity"
                            :value="$line->quantity"
                            :min="1"
                            :max="$line->maxQuantity"
                            label="Số lượng {{ $line->name() }}"
                            class="h-11!"
                            data-qty
                            x-on:qty-change="update('{{ $line->id }}')"
                        />
                    </div>
                    @if ($rental)
                        <div>
                            <p class="mb-1 text-xs font-medium text-muted">Số {{ $rental->unit->unitLabel() }} thuê</p>
                            <x-form.qty
                                name="rental_duration"
                                :value="$rental->duration"
                                :min="max(1, (int) $plan?->min_duration)"
                                :max="$plan?->max_duration ?? 120"
                                label="Thời gian thuê {{ $line->name() }} ({{ $rental->unit->unitLabel() }})"
                                class="h-11!"
                                data-duration
                                x-on:qty-change="update('{{ $line->id }}')"
                            />
                        </div>
                    @endif
                </div>

                <div class="text-right">
                    @if (! $rental)
                        <p class="text-[13px] text-muted">
                            {{ Money::format($line->unitPrice) }}
                            @if ($line->listPrice)
                                <s class="ml-1 text-muted/80">{{ Money::format($line->listPrice) }}</s>
                            @endif
                        </p>
                    @else
                        <p class="text-[13px] text-muted">Phí thuê {{ $line->durationLabel() }}</p>
                    @endif
                    <p class="font-display text-lg font-bold tracking-tight text-ink">{{ Money::format($line->lineTotal) }}</p>
                </div>
            </div>
        </div>
    </div>
</li>
