<?php

use App\Http\Controllers\Account\Middleware\EnsureCustomerIsActive;
use App\Http\Middleware\ApplyRedirects;
use App\Http\Middleware\CaptureAttribution;
use App\Http\Middleware\NormalizeUrl;
use App\Http\Middleware\PageCache;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Which proxies are believed is configuration (config/trustedproxy.php, TRUSTED_PROXIES):
        // none by default, or any visitor could choose their own IP and host with a header.
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX
                | Request::HEADER_X_FORWARDED_AWS_ELB,
        );

        // Server-to-server calls of the payment gateways carry no CSRF token;
        // they are authenticated by their signature instead.
        $middleware->preventRequestForgery(except: [
            'payment/*/ipn',
            'webhooks/*',
        ]);

        // Trailing slash and upper-case URLs → one canonical path (301). Global: an upper-case
        // path matches no route, so the web group never sees it.
        $middleware->append(NormalizeUrl::class);

        $middleware->web(
            // After the session has started. A customer session that was deactivated or whose
            // password changed elsewhere is logged out on every page, not only under /tai-khoan:
            // checkout shows the address book and the order page trusts the logged-in owner.
            append: [
                EnsureCustomerIsActive::class,
                CaptureAttribution::class,
            ],
            // Before cookies and the session: a redirect needs neither.
            prepend: [
                SecurityHeaders::class,
                ApplyRedirects::class,
            ],
        );

        $middleware->alias([
            'page-cache' => PageCache::class,
        ]);

        // Storefront account pages (guard `customer`); the admin panel has its own login.
        $middleware->redirectGuestsTo('/tai-khoan/dang-nhap');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
