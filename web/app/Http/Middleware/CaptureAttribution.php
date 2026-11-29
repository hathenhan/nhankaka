<?php

namespace App\Http\Middleware;

use App\Support\Attribution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Remembers where a visitor came from (UTM parameters, gclid / fbclid, external
 * referrer, landing page) in the session, for App\Support\Attribution::toArray().
 *
 * Runs in the `web` group after the session has started, on page views only
 * (GET, no XHR / JSON / prefetch, no admin or asset routes). The session is written
 * only when the click actually changed, so page-cached pages stay cheap.
 */
class CaptureAttribution
{
    /**
     * First path segments that are never a landing page.
     */
    private const SKIPPED_PATHS = ['backend', 'backend/*', 'livewire/*', 'livewire-*', 'filament/*', 'img/*', 'storage/*', 'up'];

    public function handle(Request $request, Closure $next): Response
    {
        try {
            if ($this->shouldCapture($request)) {
                Attribution::for($request)->capture();
            }
        } catch (Throwable $e) {
            // Tracking must never break a page.
            report($e);
        }

        return $next($request);
    }

    private function shouldCapture(Request $request): bool
    {
        if (! $request->isMethod('GET') || ! $request->hasSession()) {
            return false;
        }

        if ($request->ajax() || $request->expectsJson() || $request->prefetch()) {
            return false;
        }

        return ! $request->is(...self::SKIPPED_PATHS);
    }
}
