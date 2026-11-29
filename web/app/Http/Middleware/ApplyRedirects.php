<?php

namespace App\Http\Middleware;

use App\Models\Redirect;
use App\Support\Cache\PageCacheVersion;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Admin-managed redirects (table `redirects`), applied before routing reaches a controller.
 *
 * The active rows are kept in one cached map keyed by the page-cache version:
 * saving a redirect bumps the version (BustsPageCache), so an edit is live at once,
 * while a normal request costs one cache read and no query. A missing table or a
 * cache outage simply means "no redirects".
 */
class ApplyRedirects
{
    public const CACHE_PREFIX = 'kernel:redirects:v';

    private const ALLOWED_STATUS = [301, 302];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $path = Redirect::normalizePath($request->getPathInfo());
        $rule = $this->map()[$path] ?? null;

        if ($rule === null) {
            return $next($request);
        }

        $target = $this->target($request, $rule['to'], $path);

        if ($target === null) {
            return $next($request);
        }

        $this->countHit($rule['id']);

        return redirect()->to($target, in_array($rule['status'], self::ALLOWED_STATUS, true) ? $rule['status'] : 301);
    }

    /**
     * from_path => rule, active rows only.
     *
     * @return array<string, array{id: int, to: string, status: int}>
     */
    public function map(): array
    {
        try {
            $map = Cache::remember(
                self::CACHE_PREFIX.PageCacheVersion::current(),
                max(60, (int) config('kernel.map_ttl', 3600)),
                static fn (): array => self::loadMap(),
            );

            return is_array($map) ? $map : [];
        } catch (Throwable $e) {
            // Table not migrated yet, database or cache down: the site must still answer.
            if (! $e instanceof QueryException) {
                report($e);
            }

            return [];
        }
    }

    /**
     * @return array<string, array{id: int, to: string, status: int}>
     */
    private static function loadMap(): array
    {
        $map = [];

        $rows = Redirect::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->toBase()
            ->get(['id', 'from_path', 'to_url', 'status_code']);

        foreach ($rows as $row) {
            $to = trim((string) $row->to_url);

            if ($to === '') {
                continue;
            }

            $map[Redirect::normalizePath((string) $row->from_path)] = [
                'id' => (int) $row->id,
                'to' => $to,
                'status' => (int) $row->status_code,
            ];
        }

        return $map;
    }

    /**
     * The URL to send the visitor to, or null when the rule must be ignored
     * (it points to the page being requested, or is not a usable URL).
     */
    private function target(Request $request, string $to, string $currentPath): ?string
    {
        $isAbsolute = preg_match('#^https?://#i', $to) === 1;

        if (! $isAbsolute) {
            if (str_starts_with($to, '//') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $to) === 1) {
                // Protocol-relative and other schemes (javascript:, data:) are never followed.
                return null;
            }

            $to = '/'.ltrim($to, '/');
        }

        $isInternal = ! $isAbsolute || $this->isOwnHost($request, $to);

        if (! $isInternal) {
            return $to;
        }

        if (Redirect::normalizePath($to) === $currentPath) {
            return null;
        }

        // As sent by the visitor (Symfony's getQueryString() would reorder it).
        $query = (string) $request->server->get('QUERY_STRING', '');

        if ($query === '') {
            return $to;
        }

        [$base, $fragment] = array_pad(explode('#', $to, 2), 2, null);
        $base .= (str_contains($base, '?') ? '&' : '?').$query;

        return $fragment === null ? $base : $base.'#'.$fragment;
    }

    private function isOwnHost(Request $request, string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host)) {
            return false;
        }

        $own = array_filter([
            $request->getHost(),
            parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
        ]);

        return in_array(strtolower($host), array_map('strtolower', $own), true);
    }

    /**
     * Query-builder increment: no model events, so the page cache is not bumped
     * and `updated_at` keeps the time of the last real edit.
     */
    private function countHit(int $id): void
    {
        try {
            Redirect::query()->toBase()->where('id', $id)->increment('hits');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
