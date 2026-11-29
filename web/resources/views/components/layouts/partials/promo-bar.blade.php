{{--
    Thin promotion bar above the header (setting site.promo_bar_text; hidden when empty).

    @props
      site  array   App\View\Storefront::site()
--}}
@props(['site'])

@if (filled($site['promo_bar_text'] ?? null))
    <div class="on-dark bg-brand-dark text-white">
        <div class="site-container flex min-h-10 items-center justify-center gap-3 py-2 text-center text-[13px] font-medium leading-snug sm:text-sm">
            <p>{{ $site['promo_bar_text'] }}</p>
            @if (filled($site['promo_bar_url'] ?? null))
                <a href="{{ $site['promo_bar_url'] }}" class="relative shrink-0 rounded-full bg-cta px-3 py-1 text-xs font-bold text-ink after:absolute after:-inset-2.5 after:content-[''] hover:bg-cta-hover">Xem ưu đãi</a>
            @endif
        </div>
    </div>
@endif
