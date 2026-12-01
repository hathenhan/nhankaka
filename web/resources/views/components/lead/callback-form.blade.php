{{--
    "Leave your number, we call you back": phone field + button, posted by the `leadForm` Alpine
    component to POST /yeu-cau-goi-lai (docs/ARCHITECTURE.md §12). Without JavaScript it is a plain form post.

    @props
      source       string             where the lead comes from, ≤ 50 chars: home, product-page, post, footer…
      product      Product|int|null   product the visitor is asking about
      button       string             button label (default "Gọi lại cho tôi")
      placeholder  string             placeholder of the phone field
      layout       inline | stacked   field and button in one row (default) or one above the other
      tone         brand | cta | danger   button colour (default cta)
      withName     bool               also ask for the name
      withMessage  bool               also ask for a message
      modal        string|null        name of the <x-ui.modal> this form sits in (the form resets on every opening
                                      and takes product / source from the opener's data-product-id / data-source)
      label        string|null        visible label of the phone field (default: screen-reader only)
    Nothing user-specific is rendered, so the form is safe on cached pages.
--}}
@props([
    'source' => 'web',
    'product' => null,
    'button' => 'Gọi lại cho tôi',
    'placeholder' => 'Nhập số điện thoại của bạn',
    'layout' => 'inline',
    'tone' => 'cta',
    'withName' => false,
    'withMessage' => false,
    'modal' => null,
    'label' => null,
])

@php
    $productId = is_object($product) ? $product->getKey() : (is_numeric($product) ? (int) $product : null);
    $uid = 'lead-'.\Illuminate\Support\Str::slug(\Illuminate\Support\Str::limit($source, 30, '')).'-'.($productId ?? 0).($modal ? '-m' : '');
    $inline = $layout === 'inline' && ! $withName && ! $withMessage;
    $field = 'block min-h-12 w-full rounded-sm border border-line-2 bg-white px-3.5 text-[15px] text-ink transition-colors placeholder:text-muted hover:border-brand/60 focus-visible:border-brand aria-invalid:border-sale aria-invalid:outline-sale';
@endphp

<div
    x-data="leadForm({ source: @js(\Illuminate\Support\Str::limit($source, 50, '')), productId: @js($productId), modal: @js($modal) })"
    {{ $attributes }}
>
    <form
        action="/yeu-cau-goi-lai"
        method="post"
        novalidate
        x-show="!done"
        x-on:submit.prevent="submit()"
        class="{{ $inline ? 'flex flex-col gap-2 sm:flex-row' : 'flex flex-col gap-3' }}"
    >
        @csrf
        <input type="hidden" name="source" value="{{ \Illuminate\Support\Str::limit($source, 50, '') }}">
        @if ($productId)
            <input type="hidden" name="product_id" value="{{ $productId }}">
        @endif

        {{-- Honeypot: must stay empty. display:none keeps browser autofill (and so real visitors) out of it. --}}
        <div class="hidden" aria-hidden="true">
            <label for="{{ $uid }}-website">Website</label>
            <input type="text" name="website" id="{{ $uid }}-website" x-model="website" tabindex="-1" autocomplete="off">
        </div>

        @if ($withName)
            <div>
                <label for="{{ $uid }}-name" class="mb-1.5 block text-sm font-semibold text-ink">Họ và tên</label>
                <input type="text" name="name" id="{{ $uid }}-name" x-model="name" autocomplete="name" maxlength="120" placeholder="Nguyễn Văn A" class="{{ $field }}">
            </div>
        @endif

        <div class="{{ $inline ? 'min-w-0 flex-1' : '' }}">
            <label for="{{ $uid }}-phone" class="{{ $label ? 'mb-1.5 block text-sm font-semibold text-ink' : 'sr-only' }}">
                {{ $label ?? 'Số điện thoại' }}@if ($label)<span class="ml-0.5 text-sale" aria-hidden="true">*</span>@endif
            </label>
            <input
                type="tel"
                name="phone"
                id="{{ $uid }}-phone"
                x-model="phone"
                x-ref="phone"
                inputmode="tel"
                autocomplete="tel"
                maxlength="20"
                required
                placeholder="{{ $placeholder }}"
                aria-describedby="{{ $uid }}-error"
                x-bind:aria-invalid="error !== '' ? 'true' : 'false'"
                class="{{ $field }}"
            >
        </div>

        @if ($withMessage)
            <div>
                <label for="{{ $uid }}-message" class="mb-1.5 block text-sm font-semibold text-ink">Nội dung cần tư vấn</label>
                <textarea name="message" id="{{ $uid }}-message" x-model="message" rows="3" maxlength="1000" placeholder="Bạn quan tâm sản phẩm nào, cần mua hay thuê?" class="{{ $field }} py-3 leading-relaxed"></textarea>
            </div>
        @endif

        <x-ui.button type="submit" :variant="$tone" size="md" class="shrink-0 font-bold" x-bind:aria-busy="loading" x-bind:disabled="loading">
            {{ $button }}
        </x-ui.button>
    </form>

    <p id="{{ $uid }}-error" x-show="error !== '' && !done" x-text="error" x-cloak role="alert" class="mt-2 text-[13px] font-medium text-sale"></p>

    <div x-show="done" x-cloak role="status" class="flex items-start gap-3 rounded-md border border-ok/25 bg-ok-soft px-4 py-3 text-[15px] text-ok">
        <x-ui.icon name="o-check-circle" class="mt-0.5 size-6 shrink-0" />
        <div class="min-w-0 flex-1">
            <p class="font-semibold" x-text="successMessage"></p>
            <button type="button" x-on:click="again()" class="mt-1 inline-flex min-h-8 items-center text-sm font-semibold underline underline-offset-2">Gửi số điện thoại khác</button>
        </div>
    </div>
</div>
