{{--
    Minimal layout for checkout, order and account pages: logo, a back link, the hotline and a slim
    footer. No menu, no bottom bar, nothing that distracts from finishing the task.

        <x-layouts.minimal :seo="$seo" back-url="/gio-hang" back-label="Quay lại giỏ hàng"> … </x-layouts.minimal>

    @props
      seo        App\Support\Seo\SeoData|null   null = site defaults with noindex (these pages are private)
      backUrl    string   target of the back link (default "/")
      backLabel  string   default "Tiếp tục mua sắm"

    Stacks: `head`, `modals`, `scripts` (as in the app layout). These pages are never cached, so flash
    messages and old input are fine inside the slot.
--}}
@props(['seo' => null, 'backUrl' => '/', 'backLabel' => 'Tiếp tục mua sắm'])

@php
    use App\Support\Seo\SeoData;
    use App\View\Storefront;

    $seo = $seo instanceof SeoData ? $seo : SeoData::make()->noindex();
    $site = Storefront::site();
    $tracking = Storefront::tracking();
    $nonce = Storefront::nonce();
    $salesTel = Storefront::tel($site['hotline_sales'] ?? null);
@endphp
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <x-seo.head :seo="$seo" />
    @foreach (Storefront::fontPreloads() as $font)
        <link rel="preload" href="{{ $font }}" as="font" type="font/woff2" crossorigin>
    @endforeach
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
    <x-layouts.partials.tracking-head :tracking="$tracking" :nonce="$nonce" />
</head>
<body class="flex min-h-dvh flex-col bg-ground">
    <x-layouts.partials.tracking-body :tracking="$tracking" />

    <a href="#main" class="sr-only z-[80] rounded-sm bg-cta px-4 py-3 font-semibold text-ink shadow-pop focus:not-sr-only focus:fixed focus:left-3 focus:top-3">Chuyển đến nội dung chính</a>

    <header class="border-b border-line bg-white">
        <div class="site-container flex min-h-16 items-center justify-between gap-4 py-2">
            <div class="flex items-center gap-1 sm:gap-6">
                <a href="/" class="inline-flex min-h-11 items-center" aria-label="{{ $site['name'] }} – Trang chủ">
                    <x-brand.logo :site="$site" class="h-7 w-auto sm:h-8" />
                </a>
                <a href="{{ $backUrl }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-brand hover:text-ink max-sm:order-first max-sm:-ml-2.5 max-sm:min-w-11 max-sm:justify-center">
                    <x-ui.icon name="o-arrow-left" class="size-5 sm:size-4" />
                    <span class="max-sm:sr-only">{{ $backLabel }}</span>
                </a>
            </div>
            @if ($salesTel)
                <a href="{{ $salesTel }}" class="inline-flex min-h-11 items-center gap-2.5 text-ink hover:text-brand">
                    <span class="grid size-10 place-items-center rounded-full bg-cta text-ink">
                        <x-ui.icon name="o-phone" class="size-5" />
                    </span>
                    <span class="leading-none max-sm:sr-only">
                        <span class="block text-xs font-medium text-muted">Hỗ trợ đặt hàng</span>
                        <span class="mt-1 block font-display text-[17px] font-bold tracking-tight">{{ $site['hotline_sales'] }}</span>
                    </span>
                </a>
            @endif
        </div>
    </header>

    <main id="main" tabindex="-1" class="flex-1 outline-none">
        {{ $slot }}
    </main>

    <x-layouts.partials.footer :site="$site" :nav="[]" minimal />

    <div id="toast-region" aria-live="polite" class="pointer-events-none fixed inset-x-0 bottom-[calc(var(--bottom-bar-h)+var(--sticky-bar-h)+env(safe-area-inset-bottom,0px)+12px)] z-[70] flex flex-col items-center gap-2 px-4"></div>

    @stack('modals')
    @stack('scripts')
</body>
</html>
