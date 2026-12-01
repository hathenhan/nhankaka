{{--
    Small text / icon chip that stands for a payment method (no third-party image files).

    Variables:
      $code  string  gateway code: cod | bank_transfer | vnpay | momo | zalopay | payos | installment
--}}
@php
    $chip = 'inline-flex h-9 min-w-16 shrink-0 select-none items-center justify-center gap-1 rounded-sm border border-line bg-white px-2 text-[13px] font-extrabold leading-none tracking-tight';
@endphp

@switch($code)
    @case('cod')
        <span class="{{ $chip }} text-ok" aria-hidden="true">
            <x-ui.icon name="o-banknotes" class="size-5" />
            COD
        </span>
        @break

    @case('bank_transfer')
        <span class="{{ $chip }} text-ink" aria-hidden="true">
            <x-ui.icon name="o-qr-code" class="size-5 text-sale" />
            Viet<span class="-ml-1 text-sale">QR</span>
        </span>
        @break

    @case('vnpay')
        <span class="{{ $chip }} text-[#004a9c]" aria-hidden="true">VN<span class="-ml-1 text-[#e30613]">PAY</span></span>
        @break

    @case('momo')
        <span class="{{ $chip }} border-[#a50064] bg-[#a50064] text-white" aria-hidden="true">MoMo</span>
        @break

    @case('zalopay')
        <span class="{{ $chip }} text-[#0068ff]" aria-hidden="true">Zalo<span class="-ml-1 text-[#00a651]">Pay</span></span>
        @break

    @case('payos')
        <span class="{{ $chip }} text-ink" aria-hidden="true">pay<span class="-ml-1 text-[#00a651]">OS</span></span>
        @break

    @case('installment')
        <span class="{{ $chip }} border-brand bg-lav text-brand" aria-hidden="true">Góp 0%</span>
        @break

    @default
        <span class="{{ $chip }} text-muted" aria-hidden="true">
            <x-ui.icon name="o-credit-card" class="size-5" />
        </span>
@endswitch
