{{--
    Bank-transfer instructions of an order: VietQR code, account, amount and transfer content.
    Used by the instruction page (payment.bank-transfer) and meant for reuse on the order page:

        @include('payment.partials.bank-transfer', ['order' => $order])

    Variables:
      $order     App\Models\Order                                           required
      $transfer  App\Services\Payment\BankTransfer\TransferInstructions|null  default: built for what the order still has to pay now
      $amount    int|null                                                    amount to ask for when $transfer is not given
      $heading   string|null                                                 heading text (default "Thông tin chuyển khoản"); '' hides it
--}}
@php
    use App\Services\Payment\BankTransfer\BankTransferInstructions;
    use App\Support\Money;

    $transfer = $transfer ?? app(BankTransferInstructions::class)->forOrder($order, $amount ?? null);
    $heading = $heading ?? 'Thông tin chuyển khoản';

    $rows = array_filter([
        ['Ngân hàng', $transfer->bankName, null],
        ['Số tài khoản', $transfer->accountNumber, $transfer->accountNumber],
        ['Chủ tài khoản', $transfer->accountName, null],
        $transfer->amount > 0 ? ['Số tiền', Money::format($transfer->amount), (string) $transfer->amount] : null,
        ['Nội dung chuyển khoản', $transfer->content, $transfer->content],
    ]);
@endphp

<section
    class="rounded-lg border border-line bg-white p-5 sm:p-6"
    x-data="{ copied: '', copy(text, key) { if (! navigator.clipboard) { return; } navigator.clipboard.writeText(text).then(() => { this.copied = key; setTimeout(() => { this.copied = ''; }, 2000); }); } }"
>
    @if ($heading !== '')
        <h2 class="text-xl font-bold text-ink">{{ $heading }}</h2>
    @endif

    <div @class(['grid gap-6 md:grid-cols-[auto_1fr] md:items-start', 'mt-4' => $heading !== ''])>
        @if ($transfer->hasQr())
            <figure class="mx-auto w-full max-w-64 text-center md:mx-0">
                <div class="aspect-square w-full rounded-md border border-line bg-white p-2 [&_svg]:size-full">
                    {!! $transfer->qrSvg !!}
                </div>
                <figcaption class="mt-2 text-[13px] leading-snug text-muted">
                    Mở ứng dụng ngân hàng, chọn <strong class="font-semibold text-ink-2">Quét mã QR</strong>.
                    Số tiền và nội dung được điền sẵn.
                </figcaption>
            </figure>
        @endif

        <div class="min-w-0">
            <dl class="divide-y divide-line rounded-md border border-line">
                @foreach ($rows as [$label, $value, $copy])
                    @php($copyable = $copy !== null && $copy !== '')
                    {{-- A value people copy or type (account number, amount, transfer content) never breaks
                         in the middle: on a narrow screen the copy button moves below it instead. --}}
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-4 py-3">
                        <div @class(['min-w-0' => ! $copyable])>
                            <dt class="text-[13px] text-muted">{{ $label }}</dt>
                            <dd @class(['text-[15px] font-semibold text-ink', 'whitespace-nowrap' => $copyable, 'break-words' => ! $copyable])>{{ $value }}</dd>
                        </div>
                        @if ($copyable)
                            <button
                                type="button"
                                x-on:click="copy(@js($copy), @js($label))"
                                class="ml-auto inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-sm px-3 text-sm font-semibold text-brand hover:bg-lav"
                                aria-label="Sao chép {{ mb_strtolower($label) }}"
                            >
                                <x-ui.icon name="o-clipboard-document" class="size-5" />
                                <span x-text="copied === @js($label) ? 'Đã chép' : 'Sao chép'">Sao chép</span>
                            </button>
                        @endif
                    </div>
                @endforeach
            </dl>

            <x-ui.alert type="warning" class="mt-4">
                Vui lòng ghi <strong class="font-semibold">đúng nội dung {{ $transfer->content }}</strong> để đơn hàng được xác nhận tự động.
                Nếu chuyển sai nội dung, hãy gọi hotline để được đối soát.
            </x-ui.alert>
        </div>
    </div>
</section>
