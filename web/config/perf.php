<?php

/*
 | Speed and hardening layer (module perf, docs/ARCHITECTURE.md §11):
 | full-page cache, image derivatives, security headers and asset preloads.
 */

return [

    /*
     | Full-page cache of anonymous storefront pages (App\Http\Middleware\PageCache,
     | route middleware `page-cache`). Pages are keyed by App\Support\Cache\PageCacheVersion,
     | so every content change invalidates them at once; the TTL only bounds how long a
     | page of an unchanged site lives. `php artisan page-cache:clear` bumps the version.
     */
    'page_cache' => [
        'enabled' => (bool) env('PAGE_CACHE_ENABLED', true),

        // Cache store (config/cache.php); null = the default store.
        'store' => env('PAGE_CACHE_STORE'),

        'ttl' => (int) env('PAGE_CACHE_TTL', 900),

        // Bodies larger than this are never stored.
        'max_bytes' => 2 * 1024 * 1024,

        // Variants (different query strings) of one path that may be stored per page-cache
        // version. A made-up query string is a new cache key of a few hundred kilobytes;
        // beyond this number a variant is served uncached instead of filling the store.
        'max_variants_per_path' => (int) env('PAGE_CACHE_MAX_VARIANTS', 100),

        // Query parameters that never change the page (removed from the cache key).
        // Entries ending in "*" are prefixes.
        'ignored_query' => ['utm_*', 'gclid', 'fbclid', 'msclkid', 'zarsrc', 'ref', 'gbraid', 'wbraid', '_ga', '_gl'],

        // Paths that are never cached, whatever their route middleware says.
        'except' => ['backend', 'backend/*', 'livewire/*', 'filament/*'],

        // Cookies the framework itself sets on every response; any other cookie on a
        // response makes it visitor-specific and therefore not cacheable.
        'allowed_cookies' => ['XSRF-TOKEN'],
    ],

    /*
     | Resized WebP derivatives, GET /img/{width}/{path} (App\Http\Controllers\Perf\ImageController).
     | Sources live on the `public` disk; derivatives are written to the same disk under
     | `_derived/{width}/{path}.webp` and served straight from disk by nginx afterwards
     | (deploy/nginx.conf).
     */
    'images' => [
        'disk' => 'public',
        'derived_directory' => '_derived',
        'quality' => 80,

        // Source files we accept (anything else is a 404).
        'extensions' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'bmp'],

        // Never decode images above this many pixels (protects memory: a 12000×12000
        // PNG would need ~576 MB as a GD bitmap).
        'max_source_pixels' => 40_000_000,

        // New derivatives one IP may trigger per minute (hits of existing ones are free).
        'generate_per_minute' => (int) env('IMAGE_GENERATE_PER_MINUTE', 60),

        // Browser / CDN lifetime of a served image and of a 404.
        'max_age' => 31_536_000,
        'missing_max_age' => 60,
    ],

    /*
     | Security headers of the `web` group (App\Http\Middleware\SecurityHeaders).
     */
    'security' => [
        // Sent on https requests only.
        'hsts' => [
            'enabled' => (bool) env('HSTS_ENABLED', true),
            'max_age' => (int) env('HSTS_MAX_AGE', 31_536_000),
            'include_subdomains' => (bool) env('HSTS_INCLUDE_SUBDOMAINS', false),
            'preload' => (bool) env('HSTS_PRELOAD', false),
        ],

        'referrer_policy' => 'strict-origin-when-cross-origin',
        'frame_options' => 'SAMEORIGIN',
        'cross_origin_opener_policy' => 'same-origin-allow-popups',

        // geolocation=(self) is needed by the store locator (/cua-hang "Gần tôi").
        'permissions_policy' => 'camera=(self), microphone=(self), geolocation=(self), payment=(self), usb=(), browsing-topics=()',
    ],

    /*
     | Content-Security-Policy. Off by default: the storefront loads GTM / GA4 / Meta Pixel /
     | TikTok, admin-provided head/body snippets and YouTube embeds, and an admin can paste
     | any third-party tag into the settings, so a policy must be tested against the real
     | configuration before it is enforced. Start with `report_only = true`.
     |
     | `{nonce}` in the policy is replaced by `'nonce-<random>'` of the request; with
     | `nonce = true` the middleware also calls Vite::useCspNonce(), so the Vite tags, the
     | tracking bootstrap and the JSON-LD block carry it (the page cache swaps it per hit).
     |
     | Recommended policy (compatible with GTM, GA4, Meta Pixel, TikTok, YouTube embeds,
     | Google Maps embeds and the payment redirects of VNPay / MoMo / ZaloPay / PayOS, which are
     | top-level navigations and therefore not limited by CSP; `form-action` lists the gateways
     | that receive a form POST):
     |
     |   default-src 'self';
     |   script-src 'self' {nonce} 'strict-dynamic' 'unsafe-eval' https: 'unsafe-inline';
     |   style-src 'self' 'unsafe-inline' https://fonts.googleapis.com;
     |   img-src 'self' data: blob: https:;
     |   font-src 'self' data: https://fonts.gstatic.com;
     |   connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com
     |       https://*.googletagmanager.com https://www.facebook.com https://connect.facebook.net
     |       https://analytics.tiktok.com https://*.tiktok.com;
     |   frame-src 'self' https://www.googletagmanager.com https://www.youtube.com
     |       https://www.youtube-nocookie.com https://www.google.com https://maps.google.com
     |       https://www.facebook.com;
     |   form-action 'self' https://sandbox.vnpayment.vn https://pay.vnpay.vn;
     |   frame-ancestors 'self'; base-uri 'self'; object-src 'none'; upgrade-insecure-requests
     |
     | Notes: 'unsafe-eval' is required by Alpine.js (standard build) and Livewire; with a nonce
     | and 'strict-dynamic', CSP3 browsers ignore 'unsafe-inline' / https: for scripts (they are
     | the fallback for old browsers), and scripts injected by GTM inherit trust. Inline code
     | pasted into the `tracking.head_html` / `tracking.body_html` settings carries no nonce and
     | is therefore blocked by a nonce policy: load such tags through GTM instead. The admin panel and Livewire endpoints are excluded (`except`): Filament ships inline
     | scripts without nonces.
     */
    'csp' => [
        'enabled' => (bool) env('CSP_ENABLED', false),
        'report_only' => (bool) env('CSP_REPORT_ONLY', true),
        'nonce' => (bool) env('CSP_NONCE', true),
        'policy' => env('CSP_POLICY', "default-src 'self'; script-src 'self' {nonce} 'strict-dynamic' 'unsafe-eval' https: 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: blob: https:; font-src 'self' data: https://fonts.gstatic.com; connect-src 'self' https:; frame-src 'self' https://www.googletagmanager.com https://www.youtube.com https://www.youtube-nocookie.com https://www.google.com https://maps.google.com https://www.facebook.com; form-action 'self' https:; frame-ancestors 'self'; base-uri 'self'; object-src 'none'"),
        'except' => ['backend', 'backend/*', 'livewire/*', 'filament/*'],
    ],

    /*
     | `Link: <…>; rel=preload` headers on HTML responses for the built CSS and the two key
     | font files (App\View\Storefront::PRELOAD_FONTS), resolved from the Vite manifest of
     | the active build directory (VITE_BUILD_DIRECTORY). A CDN such as Cloudflare turns them
     | into 103 Early Hints.
     */
    'preload' => [
        'enabled' => (bool) env('ASSET_PRELOAD_HEADERS', true),
        'css' => ['resources/css/app.css'],
    ],

];
