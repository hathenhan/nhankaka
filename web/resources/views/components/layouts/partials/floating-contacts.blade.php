{{--
    Floating contact stack (bottom right): Tư vấn ngay (callback modal), Chat Zalo, Messenger.
    Phones show round icon buttons above the bottom bar; "Gọi mua" already lives in that bar.

    @props
      site      array   App\View\Storefront::site()
      callback  bool    show "Tư vấn ngay" (needs the callback modal of the app layout; default true)
--}}
@props(['site', 'callback' => true])

@php
    $zalo = $site['zalo_url'] ?? null;
    $messenger = $site['messenger_url'] ?? null;
    $pill = 'inline-flex size-12 items-center justify-center gap-2.5 rounded-full text-[15px] font-semibold shadow-float transition-transform hover:-translate-y-0.5 lg:h-12 lg:w-auto lg:justify-start lg:pl-3.5 lg:pr-5';
@endphp

<div class="fixed bottom-[calc(var(--bottom-bar-h)+var(--sticky-bar-h)+env(safe-area-inset-bottom,0px)+14px)] right-3 z-30 flex flex-col items-end gap-2.5 print:hidden lg:bottom-6 lg:right-5">
    @if ($callback)
        <button type="button" data-modal-open="callback" data-source="floating" class="{{ $pill }} bg-cta text-ink max-lg:hidden">
            <x-heroicon-o-phone class="size-6 shrink-0" />
            Tư vấn ngay
        </button>
    @endif
    @if ($zalo)
        <a href="{{ $zalo }}" target="_blank" rel="noopener nofollow" class="{{ $pill }} bg-[#0068FF] text-white">
            <svg class="size-7 shrink-0" viewBox="0 0 28 28" aria-hidden="true">
                <path fill="#fff" d="M14 3C7.4 3 2 7.5 2 13.1c0 3.2 1.8 6 4.6 7.9-.1 1.1-.6 2.6-1.6 3.7 2.2-.1 4-.9 5.3-1.9 1.2.3 2.4.5 3.7.5 6.6 0 12-4.5 12-10.2S20.6 3 14 3z"/>
                <text x="14" y="15.8" text-anchor="middle" font-size="6.4" font-weight="700" fill="#0068FF" font-family="Arial, sans-serif">Zalo</text>
            </svg>
            <span class="max-lg:sr-only">Chat Zalo</span>
        </a>
    @endif
    @if ($messenger)
        <a href="{{ $messenger }}" target="_blank" rel="noopener nofollow" class="{{ $pill }} bg-linear-to-r from-[#0062E0] via-[#7B2FF7] to-[#D6246A] text-white">
            <svg class="size-7 shrink-0" viewBox="0 0 28 28" aria-hidden="true">
                <path fill="#fff" d="M14 2.5C7.5 2.5 2.5 7.3 2.5 13.6c0 3.3 1.4 6.2 3.6 8.2.2.2.3.4.3.7l.1 2c0 .7.7 1.1 1.3.8l2.3-1c.2-.1.4-.1.6-.1 1 .3 2.2.4 3.3.4 6.5 0 11.5-4.8 11.5-11.1S20.5 2.5 14 2.5z"/>
                <path fill="#7B2FF7" d="M7.1 16.8l3.4-5.4c.5-.9 1.7-1.1 2.5-.5l2.7 2c.2.2.6.2.8 0l3.6-2.8c.5-.4 1.1.2.8.7l-3.4 5.4c-.5.9-1.7 1.1-2.5.5l-2.7-2c-.2-.2-.6-.2-.8 0l-3.6 2.8c-.5.4-1.1-.2-.8-.7z"/>
            </svg>
            <span class="max-lg:sr-only">Chat Messenger</span>
        </a>
    @endif
</div>
