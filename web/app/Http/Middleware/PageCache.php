<?php

namespace App\Http\Middleware;

use App\Services\Perf\PageCacheKey;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Full-page cache for anonymous storefront pages (route middleware `page-cache`).
 *
 * Caches successful HTML GET responses for guests, keyed by {@see PageCacheKey}
 * (page-cache version + scheme/host + path + normalised query). Pages are skipped
 * (X-Page-Cache: BYPASS) when a customer or admin is logged in, when the session
 * carries errors, flash data or old input, when the response sets a cookie of its
 * own, is not a 200 text/html response, says `no-store`, or is larger than
 * `perf.page_cache.max_bytes`. At most `perf.page_cache.max_variants_per_path` query-string
 * variants of one path are stored; further ones are served uncached.
 *
 * The session's CSRF token (and the CSP nonce, when one is used) is replaced by a
 * placeholder in the stored body and the current visitor's value is put back on
 * every hit, so `@csrf` forms on cached pages keep working. HEAD is answered from the
 * cached GET. Every cacheable answer carries a weak ETag (body + token) and
 * `Cache-Control: no-cache, private`, and a matching If-None-Match gets a 304.
 */
class PageCache
{
    public const HEADER = 'X-Page-Cache';

    public const CSRF_PLACEHOLDER = '__PAGE_CACHE_CSRF_TOKEN__';

    public const NONCE_PLACEHOLDER = '__PAGE_CACHE_CSP_NONCE__';

    /**
     * Response headers that are never stored: they are per response.
     */
    private const VOLATILE_HEADERS = [
        'set-cookie', 'date', 'cache-control', 'etag', 'last-modified', 'expires', 'age',
        'content-length', 'x-page-cache', 'content-security-policy', 'content-security-policy-report-only',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isCacheableRequest($request)) {
            return $this->mark($next($request), 'BYPASS');
        }

        $store = $this->store();
        $key = PageCacheKey::for($request);
        $entry = $this->read($store, $key);

        if ($entry !== null) {
            return $this->hit($request, $entry);
        }

        $response = $next($request);

        // HEAD responses have already lost their body (Response::prepare()); only GET is stored.
        if (! $request->isMethod('GET') || ! $this->isCacheableResponse($request, $response)) {
            return $this->mark($response, $request->isMethod('HEAD') ? 'MISS' : 'BYPASS');
        }

        $entry = $this->entryFrom($request, $response);

        if ($entry === null || ! $this->claimVariant($store, $request)) {
            return $this->mark($response, 'BYPASS');
        }

        try {
            $store->put($key, $entry, max(1, (int) config('perf.page_cache.ttl', 900)));
        } catch (Throwable $e) {
            report($e);
        }

        return $this->conditional($request, $response, $entry['hash'], 'MISS');
    }

    private function isCacheableRequest(Request $request): bool
    {
        if (! config('perf.page_cache.enabled', true)) {
            return false;
        }

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return false;
        }

        if ($request->ajax() || $request->expectsJson() || $request->headers->has('X-Livewire')
            || $request->headers->has('Authorization')) {
            return false;
        }

        $except = (array) config('perf.page_cache.except', []);

        if ($except !== [] && $request->is(...$except)) {
            return false;
        }

        return ! $this->isAuthenticated() && ! $this->sessionCarriesState($request);
    }

    private function isCacheableResponse(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() !== 200
            || $response instanceof StreamedResponse
            || $response instanceof BinaryFileResponse
            || ! is_string($response->getContent())) {
            return false;
        }

        if (! str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html')) {
            return false;
        }

        if ($response->headers->hasCacheControlDirective('no-store')) {
            return false;
        }

        // The page itself logged someone in or flashed something: it is visitor-specific.
        return ! $this->setsOwnCookies($response)
            && ! $this->isAuthenticated()
            && ! $this->sessionCarriesState($request);
    }

    /**
     * Any guard of the session driver (customer, web/admin) with a logged-in user.
     */
    private function isAuthenticated(): bool
    {
        foreach ((array) config('auth.guards', []) as $name => $guard) {
            if (($guard['driver'] ?? null) !== 'session') {
                continue;
            }

            try {
                if (Auth::guard($name)->check()) {
                    return true;
                }
            } catch (Throwable) {
                // A misconfigured guard must not make every page uncacheable silently: treat as guest.
            }
        }

        return false;
    }

    private function sessionCarriesState(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $session = $request->session();

        return $session->has('errors')
            || $session->has('_old_input')
            || ! empty($session->get('_flash.new'))
            || ! empty($session->get('_flash.old'));
    }

    private function setsOwnCookies(Response $response): bool
    {
        $allowed = array_merge(
            [(string) config('session.cookie')],
            (array) config('perf.page_cache.allowed_cookies', []),
        );

        foreach ($response->headers->getCookies() as $cookie) {
            if (! in_array($cookie->getName(), $allowed, true)) {
                return true;
            }
        }

        try {
            foreach (app('cookie')->getQueuedCookies() as $cookie) {
                if (! in_array($cookie->getName(), $allowed, true)) {
                    return true;
                }
            }
        } catch (Throwable) {
            // No cookie jar bound: nothing queued.
        }

        return false;
    }

    /**
     * Whether one more variant of this path may be stored. The page without a query string
     * always may; every other query string counts against `perf.page_cache.max_variants_per_path`
     * (per page-cache version, for one TTL), so nobody can fill the cache store by requesting
     * a page with endless made-up parameters. A variant over the limit is served uncached.
     */
    private function claimVariant(Repository $store, Request $request): bool
    {
        if (PageCacheKey::normaliseQuery((string) $request->server('QUERY_STRING', '')) === '') {
            return true;
        }

        $limit = (int) config('perf.page_cache.max_variants_per_path', 100);

        if ($limit <= 0) {
            return true;
        }

        try {
            $counter = PageCacheKey::variantCounter($request);
            $store->add($counter, 0, max(1, (int) config('perf.page_cache.ttl', 900)));

            return (int) $store->increment($counter) <= $limit;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * @return array{body: string, headers: array<string, list<string|null>>, hash: string}|null
     */
    private function entryFrom(Request $request, Response $response): ?array
    {
        $body = (string) $response->getContent();

        if (strlen($body) > (int) config('perf.page_cache.max_bytes', 2 * 1024 * 1024)) {
            return null;
        }

        $token = $this->csrfToken($request);

        if ($token !== '') {
            $body = str_replace($token, self::CSRF_PLACEHOLDER, $body);
        }

        $nonce = $this->nonce();

        if ($nonce !== '') {
            $body = str_replace($nonce, self::NONCE_PLACEHOLDER, $body);
        }

        $headers = array_filter(
            $response->headers->allPreserveCaseWithoutCookies(),
            static fn (string $name): bool => ! in_array(strtolower($name), self::VOLATILE_HEADERS, true),
            ARRAY_FILTER_USE_KEY,
        );

        return ['body' => $body, 'headers' => $headers, 'hash' => hash('xxh128', $body)];
    }

    /**
     * @param  array{body: string, headers: array<string, list<string|null>>, hash: string}  $entry
     */
    private function hit(Request $request, array $entry): Response
    {
        $body = str_replace(
            [self::CSRF_PLACEHOLDER, self::NONCE_PLACEHOLDER],
            [$this->csrfToken($request), $this->nonce()],
            $entry['body'],
        );

        return $this->conditional($request, new Response($body, 200, $entry['headers']), $entry['hash'], 'HIT');
    }

    /**
     * Cache headers, weak ETag and the 304 answer. The ETag covers the stored body and
     * the visitor's CSRF token: after a token change (login, logout) the browser must
     * fetch the page again, or it would keep a form with a stale token.
     */
    private function conditional(Request $request, Response $response, string $hash, string $state): Response
    {
        $response->headers->set('Cache-Control', 'no-cache, private');
        $this->mark($response, $state);

        // A nonce changes on every response, so a revalidated (old) body would not match the new policy.
        if ($this->nonce() !== '') {
            return $response;
        }

        $response->setEtag($hash.'-'.substr(hash('xxh3', $this->csrfToken($request)), 0, 8), true);
        $response->isNotModified($request);

        return $response;
    }

    private function mark(Response $response, string $state): Response
    {
        $response->headers->set(self::HEADER, $state);

        return $response;
    }

    /**
     * @return array{body: string, headers: array<string, list<string|null>>, hash: string}|null
     */
    private function read(Repository $store, string $key): ?array
    {
        try {
            $entry = $store->get($key);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return is_array($entry) && is_string($entry['body'] ?? null) && is_array($entry['headers'] ?? null)
            && is_string($entry['hash'] ?? null) ? $entry : null;
    }

    private function store(): Repository
    {
        $name = config('perf.page_cache.store');

        return Cache::store(is_string($name) && $name !== '' ? $name : null);
    }

    private function csrfToken(Request $request): string
    {
        return $request->hasSession() ? (string) $request->session()->token() : '';
    }

    private function nonce(): string
    {
        try {
            return (string) Vite::cspNonce();
        } catch (Throwable) {
            return '';
        }
    }
}
