<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Full-page cache for anonymous storefront pages (alias `page-cache`).
 *
 * Pass-through for now: the **perf** module implements it (cache key built from
 * App\Support\Cache\PageCacheVersion, CSRF token swap, bypass rules; see
 * docs/ARCHITECTURE.md §8 "Page-cache rules"). Routes already carry the middleware
 * so nothing has to change in the route files when it arrives.
 */
class PageCache
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
