{{--
    Payment methods as radio cards (checkout page, "pay again" form of the order page).

        @include('payment.partials.methods', ['selected' => old('payment_method'), 'amount' => $totals->amountDueNow])

    Variables (all optional):
      $name      string        name of the radio group (default "payment_method"; POST /don-hang/{code}/thanh-toan expects "gateway")
      $selected  string|null   code checked first; after a failed submit the old input of `$name` wins; default: the first method
      $amount    int|null      amount to pay now (VND): methods whose per-transaction limits exclude it are left out
      $gateways  array|null    code => App\Contracts\Payment\PaymentGateway; default: the enabled gateways
      $except    list<string>  codes to leave out (e.g. ['installment'] on the order page)
      $legend    string        legend of the fieldset (default "Phương thức thanh toán")

    Renders nothing but a notice when no method is available. Only reads the gateways' label and
    description: no secret ever reaches the page.
--}}
@php
    use App\Services\Payment\PaymentManager;

    $name = $name ?? 'payment_method';
    $legend = $legend ?? 'Phương thức thanh toán';
    $except = $except ?? [];

    $manager = app(PaymentManager::class);
    $gateways = $gateways ?? (isset($amount) && is_int($amount) ? $manager->enabledFor($amount) : $manager->enabled());
    $gateways = array_diff_key($gateways, array_flip($except));

    $current = old($name, $selected ?? null);
    $current = is_string($current) && isset($gateways[$current]) ? $current : array_key_first($gateways);

    // No error bag is shared when the partial is rendered outside the `web` middleware group.
    $error = isset($errors) ? $errors->first($name) : null;
@endphp

<fieldset class="min-w-0">
    <legend class="mb-3 text-lg font-bold text-ink">{{ $legend }}</legend>

    @if ($gateways === [])
        <x-ui.alert type="warning">
            Hiện chưa có phương thức thanh toán nào khả dụng. Vui lòng gọi hotline để được hỗ trợ đặt hàng.
        </x-ui.alert>
    @else
        <div class="grid gap-3">
            @foreach ($gateways as $code => $gateway)
                @php $id = 'pay-'.\Illuminate\Support\Str::slug($name.'-'.$code); @endphp
                <label
                    for="{{ $id }}"
                    class="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border border-line-2 bg-white p-4 text-[15px] leading-snug text-ink-2 transition-colors hover:border-brand/60 has-checked:border-brand has-checked:bg-lav has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand"
                >
                    <input
                        type="radio"
                        name="{{ $name }}"
                        id="{{ $id }}"
                        value="{{ $code }}"
                        @checked($current === $code)
                        aria-describedby="{{ $id }}-hint"
                        class="mt-2 size-5 shrink-0 accent-brand"
                    >
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-ink">{{ $gateway->label() }}</span>
                        <span id="{{ $id }}-hint" class="mt-0.5 block text-[13px] text-muted">{{ $gateway->description() }}</span>
                    </span>
                    @include('payment.partials.gateway-logo', ['code' => $code])
                </label>
            @endforeach
        </div>
    @endif

    @if ($error)
        <p class="mt-2 text-[13px] font-medium text-sale" role="alert">{{ $error }}</p>
    @endif
</fieldset>
