{{--
    Storefront layout: <head> (SEO, fonts, assets, tracking), skip link, promo bar, header with mega
    menu, main, footer, mobile bottom bar, floating contacts, toast region and the modal stack.

        <x-layouts.app :seo="$seo"> … one <h1> … </x-layouts.app>

    @props
      seo        App\Support\Seo\SeoData|null   page metadata built by the controller; null = site defaults
      static     bool   true = render without the database: settings from config, static menu, no tracking,
                        no callback form (500 / 503 pages). `title` is then the <title> text.
      title      string|null   only for static pages
      bottomBar  bool   mobile bottom bar (default true); switch off on pages with their own sticky bar
      floating   bool   floating contact buttons (default true)

    Stacks: `head` (extra <head> tags, e.g. a preload of the LCP image), `modals` (page-specific
    <x-ui.modal>), `scripts` (end of <body>).

    The HTML carries nothing visitor-specific (no cart count, no customer name, no flash message), so a
    page built on this layout can be cached; badges are filled by window.Shop.
--}}
@props(['seo' => null, 'static' => false, 'title' => null, 'bottomBar' => true, 'floating' => true])

@php
    use App\View\Storefront;

    $site = Storefront::site($static);
    $nav = Storefront::navigation($static);
    $tracking = Storefront::tracking($static);
    $nonce = Storefront::nonce();

    try {
        $assets = (string) app(\Illuminate\Foundation\Vite::class)(['resources/css/app.css', 'resources/js/app.js']);
    } catch (\Throwable $e) {
        // An error page must still render when the asset manifest is missing.
        if (! $static) {
            throw $e;
        }

        $assets = '';
    }
@endphp
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <x-seo.head :seo="$seo" :static="$static" :title="$title" />
    @foreach (Storefront::fontPreloads() as $font)
        <link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>
    @endforeach
    {!! $assets !!}
    @stack('head')
    <x-layouts.partials.tracking-head :tracking="$tracking" :nonce="$nonce" />
</head>
<body @class(['has-bottom-bar' => $bottomBar])>
    <x-layouts.partials.tracking-body :tracking="$tracking" />

    <a href="#main" class="sr-only z-[80] rounded-sm bg-cta px-4 py-3 font-semibold text-ink shadow-pop focus:not-sr-only focus:fixed focus:left-3 focus:top-3">Chuyển đến nội dung chính</a>

    <x-layouts.partials.promo-bar :site="$site" />
    <x-layouts.partials.header :site="$site" :nav="$nav" />

    <main id="main" tabindex="-1" class="outline-none">
        {{ $slot }}
    </main>

    <x-layouts.partials.footer :site="$site" :nav="$nav" />

    @if ($bottomBar)
        <x-layouts.partials.bottom-bar :site="$site" />
    @endif
    @if ($floating)
        <x-layouts.partials.floating-contacts :site="$site" :callback="! $static" />
    @endif
    <x-layouts.partials.mobile-menu :site="$site" :nav="$nav" />

    <div id="toast-region" aria-live="polite" class="pointer-events-none fixed inset-x-0 bottom-[calc(var(--bottom-bar-h)+var(--sticky-bar-h)+env(safe-area-inset-bottom,0px)+12px)] z-[70] flex flex-col items-center gap-2 px-4"></div>

    @unless ($static)
        <x-ui.modal name="callback" title="Để lại số điện thoại, Toshiko gọi lại ngay">
            <p class="mb-4 text-[15px] text-ink-2">Tư vấn viên sẽ gọi lại trong giờ làm việc{{ filled($site['opening_hours']) ? ' ('.$site['opening_hours'].')' : '' }} để tư vấn sản phẩm, báo giá mua hoặc thuê và chương trình trả góp.</p>
            <x-lead.callback-form source="floating" modal="callback" layout="stacked" label="Số điện thoại của bạn" with-name />
        </x-ui.modal>
    @endunless
    @stack('modals')
    @stack('scripts')
</body>
</html>
