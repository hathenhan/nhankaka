<?php

/*
 | Blog, store locator, contact form and callback leads.
 | Module: content (docs/ARCHITECTURE.md §11). Owned by that module; loaded by routes/web.php.
 | Routes of this file match before the catalog catch-alls.
 */

use App\Http\Controllers\Content\ContactController;
use App\Http\Controllers\Content\LeadController;
use App\Http\Controllers\Content\PostController;
use App\Http\Controllers\Content\PostViewController;
use App\Http\Controllers\Content\StoreController;
use Illuminate\Support\Facades\Route;

// Blog. `{slug}` is a post category or a post (category wins).
Route::get('/tin-tuc', [PostController::class, 'index'])
    ->middleware('page-cache')
    ->name('posts.index');
Route::post('/tin-tuc/{post:slug}/luot-xem', PostViewController::class)
    ->middleware('throttle:30,1,post-view')
    ->name('posts.view');
Route::get('/tin-tuc/{slug}', [PostController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('page-cache')
    ->name('posts.show');

// Store locator.
Route::get('/cua-hang', [StoreController::class, 'index'])
    ->middleware('page-cache')
    ->name('stores.index');
Route::get('/cua-hang/{slug}', [StoreController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('page-cache')
    ->name('stores.show');

// Contact form and callback leads.
Route::get('/lien-he', [ContactController::class, 'show'])
    ->middleware('page-cache')
    ->name('contact.show');
Route::post('/lien-he', [ContactController::class, 'store'])
    ->middleware('throttle:forms')
    ->name('contact.store');
Route::post('/yeu-cau-goi-lai', [LeadController::class, 'callback'])
    ->middleware('throttle:leads')
    ->name('leads.callback');
