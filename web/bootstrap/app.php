<?php

use App\Http\Middleware\ApplyRedirects;
use App\Http\Middleware\CaptureAttribution;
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
        // The app runs behind a reverse proxy / CDN that terminates TLS.
        $middleware->trustProxies(
            at: '*',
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

        $middleware->web(
            // After the session has started.
            append: [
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
