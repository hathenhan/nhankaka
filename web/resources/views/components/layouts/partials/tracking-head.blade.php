{{--
    Analytics bootstrap for <head>: GTM, GA4, Meta Pixel and TikTok Pixel, each only when its id is
    configured (settings tracking.*). The queues exist at once (so Shop.track() never loses an event);
    the third-party scripts themselves are injected after the page has loaded, so they never block rendering.
    The raw `tracking.head_html` snippet is printed as stored: only administrators can set it.

    @props
      tracking  array        App\View\Storefront::tracking()
      nonce     string|null  CSP nonce
--}}
@props(['tracking', 'nonce' => null])

@php
    $scripts = array_values(array_filter([
        $tracking['gtm'] ? 'https://www.googletagmanager.com/gtm.js?id='.$tracking['gtm'] : null,
        $tracking['ga4'] ? 'https://www.googletagmanager.com/gtag/js?id='.$tracking['ga4'] : null,
        $tracking['meta'] ? 'https://connect.facebook.net/en_US/fbevents.js' : null,
        $tracking['tiktok'] ? 'https://analytics.tiktok.com/i18n/pixel/events.js?sdkid='.$tracking['tiktok'].'&lib=ttq' : null,
    ]));
    $flags = ['gtm' => (bool) $tracking['gtm'], 'ga4' => (bool) $tracking['ga4'], 'meta' => (bool) $tracking['meta'], 'tiktok' => (bool) $tracking['tiktok']];
@endphp

@if ($scripts !== [])
    <script @if ($nonce) nonce="{{ $nonce }}" @endif>
        window.dataLayer = window.dataLayer || [];
        window.__tracking = @json($flags);
        function gtag() { dataLayer.push(arguments); }
        @if ($tracking['gtm'])
            dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
        @endif
        @if ($tracking['ga4'])
            gtag('js', new Date());
            gtag('config', @json($tracking['ga4']));
        @endif
        @if ($tracking['meta'])
            (function (w) {
                if (w.fbq) { return; }
                var n = w.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
                if (!w._fbq) { w._fbq = n; }
                n.push = n; n.loaded = true; n.version = '2.0'; n.queue = [];
            })(window);
            fbq('init', @json($tracking['meta']));
            fbq('track', 'PageView');
        @endif
        @if ($tracking['tiktok'])
            (function (w, id) {
                w.TiktokAnalyticsObject = 'ttq';
                var ttq = w.ttq = w.ttq || [];
                ttq.methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie', 'holdConsent', 'revokeConsent', 'grantConsent'];
                ttq.setAndDefer = function (target, method) { target[method] = function () { target.push([method].concat(Array.prototype.slice.call(arguments, 0))); }; };
                for (var i = 0; i < ttq.methods.length; i++) { ttq.setAndDefer(ttq, ttq.methods[i]); }
                ttq._i = ttq._i || {}; ttq._i[id] = []; ttq._i[id]._u = 'https://analytics.tiktok.com/i18n/pixel/events.js';
                ttq._t = ttq._t || {}; ttq._t[id] = Date.now(); ttq._o = ttq._o || {}; ttq._o[id] = {};
                ttq.page();
            })(window, @json($tracking['tiktok']));
        @endif
        (function (urls) {
            function inject() {
                urls.forEach(function (url) {
                    var script = document.createElement('script');
                    script.async = true;
                    script.src = url;
                    document.head.appendChild(script);
                });
            }
            function later() { window.requestIdleCallback ? requestIdleCallback(inject, { timeout: 2500 }) : setTimeout(inject, 300); }
            document.readyState === 'complete' ? later() : window.addEventListener('load', later, { once: true });
        })(@json($scripts, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP));
    </script>
@endif
@if ($tracking['head_html'])
    {!! $tracking['head_html'] !!}
@endif
