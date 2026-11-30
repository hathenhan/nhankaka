<?php

/*
 | Sitemaps, robots.txt, llms.txt and product feeds.
 | Module: seo (docs/ARCHITECTURE.md §11). Owned by that module; loaded by routes/web.php.
 | Routes of this file match before the catalog catch-alls.
 */

use App\Http\Controllers\Account\Middleware\EnsureCustomerIsActive;
use App\Http\Controllers\Seo\FeedController;
use App\Http\Controllers\Seo\LlmsController;
use App\Http\Controllers\Seo\RobotsController;
use App\Http\Controllers\Seo\SitemapController;
use App\Http\Middleware\CaptureAttribution;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
 | Machine-read files, publicly cacheable: no session, cookies or CSRF, so a response never
 | carries a Set-Cookie next to `Cache-Control: public` (a shared cache would hand one visitor's
 | session cookie to the next) and a crawler never writes a session row.
 */
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    EnsureCustomerIsActive::class,
    CaptureAttribution::class,
])->group(function (): void {
    Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('seo.sitemap.index');
    Route::get('/sitemap/{name}.xml', [SitemapController::class, 'show'])
        ->where('name', '[a-z0-9-]+')
        ->name('seo.sitemap.show');

    Route::get('/robots.txt', RobotsController::class)->name('seo.robots');
    Route::get('/llms.txt', LlmsController::class)->name('seo.llms');

    Route::get('/feed/google-merchant.xml', [FeedController::class, 'googleMerchant'])->name('seo.feed.google');
    Route::get('/feed/facebook-catalog.xml', [FeedController::class, 'facebookCatalog'])->name('seo.feed.facebook');
    Route::get('/feed/rss.xml', [FeedController::class, 'rss'])->name('seo.feed.rss');
});
