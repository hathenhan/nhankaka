<?php

/*
 | Storefront catalogue: home, search, compare, reviews, questions and the catch-alls.
 | Module: catalog (docs/ARCHITECTURE.md §11). Skeleton written by the kernel; the
 | catalog module fills in the controllers (endpoint contracts: §12).
 |
 | This file is loaded LAST. The two catch-all routes at the bottom are marked as
 | fallback routes, so every other route of the application (other modules, Filament,
 | Livewire) wins over them regardless of registration order. Keep them last anyway.
 */

use App\Http\Controllers\Catalog\CompareController;
use App\Http\Controllers\Catalog\HomeController;
use App\Http\Controllers\Catalog\ProductViewController;
use App\Http\Controllers\Catalog\QuestionController;
use App\Http\Controllers\Catalog\ReviewController;
use App\Http\Controllers\Catalog\SearchController;
use App\Http\Controllers\Catalog\SlugController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->middleware('page-cache')->name('catalog.home');

Route::get('/search', [SearchController::class, 'index'])->middleware('page-cache')->name('catalog.search');
Route::get('/search/goi-y', [SearchController::class, 'suggest'])->middleware('throttle:60,1,search-suggest')->name('catalog.suggest');

Route::get('/so-sanh', [CompareController::class, 'show'])->name('compare.show');
Route::middleware('throttle:60,1,compare')->group(function (): void {
    Route::post('/so-sanh/them', [CompareController::class, 'add'])->name('compare.add');
    Route::post('/so-sanh/xoa', [CompareController::class, 'remove'])->name('compare.remove');
    Route::post('/so-sanh/xoa-tat-ca', [CompareController::class, 'clear'])->name('compare.clear');
});
Route::get('/so-sanh/trang-thai', [CompareController::class, 'status'])->name('compare.status');

Route::post('/san-pham/{product:slug}/danh-gia', [ReviewController::class, 'store'])
    ->middleware('throttle:forms')
    ->name('reviews.store');
Route::post('/san-pham/{product:slug}/hoi-dap', [QuestionController::class, 'store'])
    ->middleware('throttle:forms')
    ->name('questions.store');
Route::post('/san-pham/{product:slug}/luot-xem', ProductViewController::class)
    ->middleware('throttle:30,1,product-view')
    ->name('products.view');

// Catch-alls: root category | rental landing | CMS page, then child category | product.
Route::get('/{slug}', [SlugController::class, 'root'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('page-cache')
    ->fallback()
    ->name('catalog.slug');
Route::get('/{slug}/{child}', [SlugController::class, 'child'])
    ->where(['slug' => '[a-z0-9-]+', 'child' => '[a-z0-9-]+'])
    ->middleware('page-cache')
    ->fallback()
    ->name('catalog.child');
