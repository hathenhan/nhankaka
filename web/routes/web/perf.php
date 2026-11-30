<?php

/*
 | Resized image derivatives (/img/{width}/{path}).
 | Module: perf (docs/ARCHITECTURE.md §11). Owned by that module; loaded by routes/web.php.
 | Routes of this file match before the catalog catch-alls.
 */

use App\Http\Controllers\Account\Middleware\EnsureCustomerIsActive;
use App\Http\Controllers\Perf\ImageController;
use App\Http\Middleware\CaptureAttribution;
use App\View\Styleguide\StyleguideData;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
 | Images are stateless: no session, cookies or CSRF, so a response never carries a
 | Set-Cookie (CDN-cacheable) and an image request never writes a session row.
 | nginx serves existing derivatives straight from disk (deploy/nginx.conf).
 */
Route::get('/img/{width}/{path}', ImageController::class)
    ->where(['width' => '[0-9]+', 'path' => '.+'])
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        EnsureCustomerIsActive::class,
        CaptureAttribution::class,
    ])
    ->name('perf.image');

/*
 | Design-system styleguide (owned by the design system, not by perf): every shared
 | component in all its states. Local and testing only; never registered in production.
 */
if (app()->environment('local', 'testing')) {
    Route::get('/__styleguide', static fn (StyleguideData $data) => view('styleguide', $data->get()))
        ->name('styleguide');
}
