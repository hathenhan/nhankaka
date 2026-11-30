<?php

namespace App\Http\Middleware;

use App\Services\Perf\AssetPreloads;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security response headers for the `web` group (registered in bootstrap/app.php,
 * first in the group) and for the admin panel (AdminPanelProvider), plus the asset
 * preload `Link` header of storefront HTML responses.
 *
 * - Strict-Transport-Security on https requests only (config `perf.security.hsts`);
 * - X-Content-Type-Options, Referrer-Policy, X-Frame-Options, Permissions-Policy and
 *   Cross-Origin-Opener-Policy (config `perf.security`);
 * - an optional Content-Security-Policy (config `perf.csp`, off by default) with a
 *   per-request nonce handed to Vite, so Vite tags and the inline scripts of the
 *   layouts carry it; the admin panel and Livewire are excluded.
 *
 * A header the response already carries is left alone, so a controller can relax
 * one for a single response (e.g. an embeddable widget).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $csp = $this->contentSecurityPolicy($request);

        $response = $next($request);

        $headers = $response->headers;
        $security = (array) config('perf.security', []);

        $this->setDefault($response, 'X-Content-Type-Options', 'nosniff');
        $this->setDefault($response, 'Referrer-Policy', $security['referrer_policy'] ?? null);
        $this->setDefault($response, 'X-Frame-Options', $security['frame_options'] ?? null);
        $this->setDefault($response, 'Permissions-Policy', $security['permissions_policy'] ?? null);
        $this->setDefault($response, 'Cross-Origin-Opener-Policy', $security['cross_origin_opener_policy'] ?? null);

        if ($request->isSecure()) {
            $this->setDefault($response, 'Strict-Transport-Security', $this->hsts((array) ($security['hsts'] ?? [])));
        }

        if ($csp !== null) {
            $name = config('perf.csp.report_only', true)
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';
            $this->setDefault($response, $name, $csp);
        }

        // The preloads are storefront assets: the admin panel and Livewire load their own.
        if ($this->isHtml($response) && ! $headers->has('Link') && ! $this->isExcluded($request)) {
            $link = AssetPreloads::header();

            if ($link !== '') {
                $headers->set('Link', $link);
            }
        }

        return $response;
    }

    /**
     * The policy of this request (with its nonce), or null when CSP is off or the
     * path is excluded. Called before the request is handled so the nonce exists
     * while the views render.
     */
    private function contentSecurityPolicy(Request $request): ?string
    {
        if (! config('perf.csp.enabled', false)) {
            return null;
        }

        if ($this->isExcluded($request)) {
            return null;
        }

        $policy = trim((string) config('perf.csp.policy', ''));

        if ($policy === '') {
            return null;
        }

        $nonce = config('perf.csp.nonce', true) ? Vite::useCspNonce() : null;

        $policy = str_replace('{nonce}', $nonce !== null ? "'nonce-{$nonce}'" : '', $policy);

        return trim((string) preg_replace('/\s+/', ' ', $policy));
    }

    /**
     * Paths with assets and inline scripts of their own (config `perf.csp.except`:
     * the admin panel, Livewire): no CSP and no storefront preloads there.
     */
    private function isExcluded(Request $request): bool
    {
        $except = (array) config('perf.csp.except', []);

        return $except !== [] && $request->is(...$except);
    }

    /**
     * @param  array<string, mixed>  $hsts
     */
    private function hsts(array $hsts): ?string
    {
        if (! ($hsts['enabled'] ?? true)) {
            return null;
        }

        $value = 'max-age='.max(0, (int) ($hsts['max_age'] ?? 31_536_000));

        if ($hsts['include_subdomains'] ?? false) {
            $value .= '; includeSubDomains';
        }

        if ($hsts['preload'] ?? false) {
            $value .= '; preload';
        }

        return $value;
    }

    private function setDefault(Response $response, string $name, mixed $value): void
    {
        if (is_string($value) && $value !== '' && ! $response->headers->has($name)) {
            $response->headers->set($name, $value);
        }
    }

    private function isHtml(Response $response): bool
    {
        return str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html');
    }
}
