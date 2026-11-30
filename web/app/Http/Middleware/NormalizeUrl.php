<?php

namespace App\Http\Middleware;

use App\Support\Routing\SlugResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * One URL per page: GET / HEAD requests for a path with a trailing slash are sent (301) to the
 * path without it, and a path with capital letters that would answer 404 is sent to its
 * lower-case form (old links and hand-typed URLs: "/Ghe-Massage" → "/ghe-massage"). The query
 * string is kept as sent.
 *
 * Global middleware: the catalog catch-all only matches lower-case slugs, so an upper-case URL
 * never reaches the `web` group. Upper case is only rewritten for a 404 whose lower-case first
 * segment is storefront content (a root category, rental landing or CMS page, the blog, the
 * store locator), so case-sensitive codes and tokens (/don-hang/{code}, /bao-gia/cam-on/{code},
 * /tai-khoan/…) keep their 404, and files ("app-BX12.css") are never touched.
 */
class NormalizeUrl
{
    /** First segments of fixed content routes whose slugs are lower case. */
    private const CONTENT_PREFIXES = ['tin-tuc', 'cua-hang'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $path = $request->getPathInfo();

        if ($path !== '/' && str_ends_with($path, '/')) {
            $trimmed = '/'.trim($path, '/');

            // "//evil.example" must stay a path, never become a protocol-relative URL.
            if (! str_starts_with($trimmed, '//')) {
                return $this->redirect($request, $trimmed);
            }
        }

        $response = $next($request);

        // Percent escapes ("%E1%BA%BF") are upper case by convention and do not count.
        $letters = preg_replace('/%[0-9A-Fa-f]{2}/', '', $path) ?? $path;

        if ($response->getStatusCode() === 404 && preg_match('/[A-Z]/', $letters) === 1 && ! $this->looksLikeFile($path)) {
            $lower = preg_replace_callback('/(%[0-9A-Fa-f]{2})|[^%]+/', static fn (array $m): string => ($m[1] ?? '') !== '' ? $m[1] : strtolower($m[0]), $path) ?? $path;

            if ($lower !== $path && ! str_starts_with($lower, '//') && $this->isContentPath($lower)) {
                return $this->redirect($request, $lower);
            }
        }

        return $response;
    }

    private function redirect(Request $request, string $path): Response
    {
        // As sent by the visitor (Symfony's getQueryString() would reorder it).
        $query = (string) $request->server->get('QUERY_STRING', '');
        $url = rtrim($request->getSchemeAndHttpHost().$request->getBaseUrl(), '/').$path;

        return redirect()->to($query === '' ? $url : $url.'?'.$query, 301);
    }

    /**
     * Content URLs whose slugs are always lower case.
     */
    private function isContentPath(string $path): bool
    {
        $first = explode('/', ltrim($path, '/'), 2)[0];

        if (in_array($first, self::CONTENT_PREFIXES, true)) {
            return true;
        }

        if (preg_match('/^[a-z0-9-]+$/', $first) !== 1) {
            return false;
        }

        try {
            return app(SlugResolver::class)->resolveRoot($first) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    private function looksLikeFile(string $path): bool
    {
        $last = (string) strrchr($path, '/');

        return str_contains($last, '.');
    }
}
