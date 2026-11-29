<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security response headers for the `web` group.
 *
 * Pass-through for now: the **perf** module implements it (HSTS, X-Content-Type-Options,
 * Referrer-Policy, frame and permissions policy). It is already registered in
 * bootstrap/app.php.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
