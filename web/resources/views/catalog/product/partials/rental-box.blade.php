{{--
    Rental-first buy box: rental summary, plan cards, calculator (duration, quantity, start date) whose
    amounts follow App\Services\Rental\RentalCalculator exactly (the server recomputes them when the
    line is added), "Đặt thuê ngay" (POST /gio-hang/them mode=rental, buy_now=1), long-term quote link
    and the link back to the purchase page. Needs $page and $product.
--}}
@php
    use App\Services\Rental\RentalCalculator;
    use App\Support\Money;

    $plans = $product->activeRentalPlans;
    $plan = $plans->first();
    $start = now()->addDay()->startOfDay();
    $initial = app(RentalCalculator::class)->quote($plan, max(1, (int) $plan->min_duration), 1, $start);
    $planData = $plans->map(static fn ($item) => [
        'id' => $item->getKey(),
        'name' => $item->name,
        'unit' => $item->unit->value,
        'unitLabel' => $item->unit->unitLabel(),
        'price' => (int) $item->price_per_unit,
        'min' => max(1, (int) $item->min_duration),
        'max' => $item->max_duration,
        'deposit' => (int) $item->deposit_amount,
        'delivery' => $item->delivery_fee,
    ])->values()->all();
    $salePrice = $product->allows_sale && ! $page->quote->onRequest && $page->quote->price > 0 ? $page->quote->price : null;
@endphp

<div
    x-data="rentalCalc(@js([
        'plans' => $planData,
        'planId' => $plan->getKey(),
        'start' => $start->toDateString(),
        'item' => $page->tracking,
    ]))"
    class="mt-5"
>
    <div class="rounded-lg border border-line bg-lav/60 p-4 sm:p-5">
        <p class="text-sm font-semibold text-muted">Giá thuê chỉ từ</p>
        <p class="mt-0.5 leading-tight">
            <span class="font-display text-[2rem] font-bold tracking-tight text-sale sm:text-[2.5rem]">{{ Money::format($product->minRentalPlan->price_per_unit) }}</span><span class="text-lg font-semibold text-ink-2">/{{ $product->minRentalPlan->unit->unitLabel() }}</span>
        </p>
        @if (filled($product->rental_summary))
            <p class="mt-2 text-[15px] text-ink-2">{{ $product->rental_summary }}</p>
        @endif
    </div>

    <form id="rental-form" action="/gio-hang/them" method="post" class="mt-5" x-on:submit="onSubmit($event)">
        @csrf
        <input type="hidden" name="product_id" value="{{ $product->getKey() }}">
        <input type="hidden" name="mode" value="rental">
        <input type="hidden" name="buy_now" value="1">

        <fieldset>
            <legend class="mb-2 text-sm font-semibold text-ink">Chọn gói thuê</legend>
            <div class="grid gap-2">
                @foreach ($plans as $item)
                    <label class="relative flex cursor-pointer items-start gap-3 rounded-md border border-line-2 bg-white p-3.5 transition-colors hover:border-brand has-[:checked]:border-brand has-[:checked]:bg-lav/50 has-[:checked]:ring-1 has-[:checked]:ring-brand has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-brand">
                        <input type="radio" name="rental_plan_id" value="{{ $item->getKey() }}" x-model.number="planId" @checked($loop->first) class="mt-1 size-4 shrink-0 accent-brand">
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-baseline justify-between gap-x-3">
                                <span class="font-semibold text-ink">{{ $item->name }}</span>
                                <span class="font-display text-lg font-bold text-sale">{{ Money::format($item->price_per_unit) }}<span class="text-sm font-medium text-ink-2">/{{ $item->unit->unitLabel() }}</span></span>
                            </span>
                            <span class="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-[13px] text-ink-2">
                                <span>Tối thiểu {{ max(1, (int) $item->min_duration) }} {{ $item->unit->unitLabel() }}</span>
                                <span>Cọc {{ $item->deposit_amount > 0 ? Money::format($item->deposit_amount) : 'không cần' }}</span>
                                <span>Vận chuyển {{ $item->delivery_fee === null ? 'báo sau' : ($item->delivery_fee > 0 ? Money::format($item->delivery_fee) : 'miễn phí') }}</span>
                            </span>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="mt-4 grid grid-cols-2 gap-3">
            <div>
                <span class="mb-1.5 block text-sm font-semibold text-ink" id="rental-duration-label">Thời gian thuê</span>
                <div class="inline-flex h-12 w-full items-stretch overflow-hidden rounded-sm border border-line-2 bg-white" role="group" aria-labelledby="rental-duration-label">
                    <button type="button" x-on:click="setDuration(duration - 1)" x-bind:disabled="duration <= plan.min" class="grid w-11 shrink-0 place-items-center text-ink hover:bg-lav disabled:cursor-not-allowed disabled:text-muted/50" aria-label="Giảm thời gian thuê">
                        <x-ui.icon name="o-minus" class="size-4" />
                    </button>
                    <label class="flex min-w-0 flex-1 items-center justify-center gap-1 border-x border-line">
                        <span class="sr-only">Số đơn vị thời gian thuê</span>
                        <input type="number" name="rental_duration" value="{{ $initial->duration }}" x-bind:value="duration" x-bind:min="plan.min" x-bind:max="plan.max || 120" x-on:change="setDuration($event.target.value); $event.target.value = duration" inputmode="numeric" class="w-10 bg-transparent text-right text-[15px] font-semibold text-ink [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                        <span class="text-sm text-ink-2" x-text="plan.unitLabel">{{ $plan->unit->unitLabel() }}</span>
                    </label>
                    <button type="button" x-on:click="setDuration(duration + 1)" x-bind:disabled="plan.max !== null && duration >= plan.max" class="grid w-11 shrink-0 place-items-center text-ink hover:bg-lav disabled:cursor-not-allowed disabled:text-muted/50" aria-label="Tăng thời gian thuê">
                        <x-ui.icon name="o-plus" class="size-4" />
                    </button>
                </div>
            </div>
            <div>
                <span class="mb-1.5 block text-sm font-semibold text-ink">Số lượng</span>
                <x-form.qty name="quantity" :value="1" :min="1" :max="20" label="Số lượng thiết bị" class="w-full justify-between" x-on:qty-change="quantity = $event.detail.value" />
            </div>
            <div class="col-span-2">
                <label for="rental-start" class="mb-1.5 block text-sm font-semibold text-ink">Ngày nhận thiết bị</label>
                <input id="rental-start" type="date" name="rental_start_date" value="{{ $start->toDateString() }}" x-model="startDate" x-bind:min="today" min="{{ now()->toDateString() }}" x-on:change="checkStart()" required class="block min-h-12 w-full rounded-sm border border-line-2 bg-white px-3.5 text-[15px] text-ink hover:border-brand/60 focus-visible:border-brand">
            </div>
        </div>

        <p x-show="error !== ''" x-cloak x-text="error" role="alert" class="mt-3 rounded-sm bg-sale-soft px-3 py-2 text-[13px] font-medium text-sale"></p>

        <dl class="mt-4 divide-y divide-line rounded-md border border-line bg-white text-[15px]" aria-live="polite">
            <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                <dt class="text-ink-2">Phí thuê <span class="text-muted" x-text="'(' + duration + ' ' + plan.unitLabel + ' × ' + quantity + ')'">({{ $initial->duration }} {{ $plan->unit->unitLabel() }} × 1)</span></dt>
                <dd class="font-semibold tabular-nums text-ink" x-text="money(quote.fee)">{{ Money::format($initial->feeTotal) }}</dd>
            </div>
            <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                <dt class="text-ink-2" x-text="plan.unit === 'month' ? 'Kỳ thanh toán đầu (1 tháng)' : 'Thanh toán phí thuê'">{{ $plan->unit->value === 'month' ? 'Kỳ thanh toán đầu (1 tháng)' : 'Thanh toán phí thuê' }}</dt>
                <dd class="font-semibold tabular-nums text-ink" x-text="money(quote.first)">{{ Money::format($initial->firstPeriodFee) }}</dd>
            </div>
            <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                <dt class="text-ink-2">Đặt cọc <span class="text-muted">(hoàn lại)</span></dt>
                <dd class="font-semibold tabular-nums text-ink" x-text="money(quote.deposit)">{{ Money::format($initial->depositTotal) }}</dd>
            </div>
            <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                <dt class="text-ink-2">Phí vận chuyển</dt>
                <dd class="font-semibold tabular-nums text-ink" x-text="quote.delivery === null ? 'Báo sau' : (quote.delivery > 0 ? money(quote.delivery) : 'Miễn phí')">{{ $initial->deliveryFee === null ? 'Báo sau' : ($initial->deliveryFee > 0 ? Money::format($initial->deliveryFee) : 'Miễn phí') }}</dd>
            </div>
            <div class="flex items-center justify-between gap-3 rounded-b-md bg-lav/50 px-4 py-3">
                <dt class="font-semibold text-ink">Tổng thanh toán khi nhận máy</dt>
                <dd class="font-display text-xl font-bold tabular-nums text-sale" x-text="money(quote.total)">{{ Money::format($initial->firstPeriodFee + $initial->depositTotal + (int) $initial->deliveryFee) }}</dd>
            </div>
        </dl>
        <p class="mt-2 text-[13px] text-muted">
            Thuê đến hết ngày <span class="font-medium text-ink-2" x-text="endText">{{ $initial->endDate->format('d/m/Y') }}</span>.
            <span x-show="plan.unit === 'month' && duration > 1">Các tháng sau thanh toán theo từng kỳ.</span>
        </p>

        <div id="buy-cta" class="mt-4 grid gap-3 sm:grid-cols-2">
            <x-ui.button type="submit" variant="cta" size="xl" class="font-bold uppercase tracking-wide" x-bind:aria-busy="busy">Đặt thuê ngay</x-ui.button>
            <x-ui.button :href="'/bao-gia?'.http_build_query(['need' => 'rent', 'product' => $product->slug])" variant="outline" size="xl" class="border-brand text-brand! text-[15px]!">Báo giá thuê dài hạn</x-ui.button>
        </div>
    </form>

    @if ($product->allows_sale)
        <a href="{{ $product->url }}" class="group/link mt-3 flex min-h-14 items-center justify-between gap-3 rounded-md border border-line-2 bg-white px-4 py-2.5 transition-colors hover:border-brand hover:bg-lav/50">
            <span class="leading-tight">
                <span class="block font-bold text-ink">Muốn mua đứt thiết bị?</span>
                <span class="block text-[13px] text-ink-2">{{ $salePrice ? 'Giá bán '.Money::format($salePrice) : 'Liên hệ báo giá bán' }}{{ $product->installment_available ? ' · hỗ trợ trả góp' : '' }}</span>
            </span>
            <x-ui.icon name="o-chevron-right" class="size-5 shrink-0 text-brand transition-transform group-hover/link:translate-x-0.5" />
        </a>
    @endif
</div>
