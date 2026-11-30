<?php

namespace App\Services\Perf;

use App\Support\Cache\PageCacheVersion;
use Illuminate\Http\Request;

/**
 * Cache key of a full page: page-cache version + scheme + host + path + normalised
 * query string. The method is not part of the key, so a HEAD request is served from
 * the cached GET.
 */
final class PageCacheKey
{
    public const PREFIX = 'page-cache:';

    public static function for(Request $request, ?int $version = null): string
    {
        $version ??= PageCacheVersion::current();

        $target = $request->getScheme().'://'.strtolower($request->getHost()).':'.$request->getPort()
            .'/'.ltrim($request->path(), '/');

        $query = self::normaliseQuery((string) $request->server('QUERY_STRING', ''));

        if ($query !== '') {
            $target .= '?'.$query;
        }

        return self::PREFIX.$version.':'.hash('xxh128', $target);
    }

    /**
     * Key of the counter of stored query-string variants of the request's path
     * (page-cache version + scheme + host + path, without the query).
     */
    public static function variantCounter(Request $request, ?int $version = null): string
    {
        $version ??= PageCacheVersion::current();

        $target = $request->getScheme().'://'.strtolower($request->getHost()).':'.$request->getPort()
            .'/'.ltrim($request->path(), '/');

        return self::PREFIX.'variants:'.$version.':'.hash('xxh128', $target);
    }

    /**
     * Sorted query string without the tracking parameters of config
     * `perf.page_cache.ignored_query`. `b=2&utm_source=x&a=1` → `a=1&b=2`.
     */
    public static function normaliseQuery(string $query): string
    {
        if (trim($query) === '') {
            return '';
        }

        parse_str($query, $parameters);

        $parameters = array_filter(
            $parameters,
            static fn ($value, $key): bool => ! self::isIgnored((string) $key),
            ARRAY_FILTER_USE_BOTH,
        );

        self::sortRecursive($parameters);

        return http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    public static function isIgnored(string $parameter): bool
    {
        $parameter = strtolower($parameter);

        foreach ((array) config('perf.page_cache.ignored_query', []) as $ignored) {
            $ignored = strtolower((string) $ignored);

            if (str_ends_with($ignored, '*')
                ? str_starts_with($parameter, substr($ignored, 0, -1))
                : $parameter === $ignored) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<mixed>  $values
     */
    private static function sortRecursive(array &$values): void
    {
        // Lists (`brand[]=b&brand[]=a`) are filter sets: their order does not matter.
        if (array_is_list($values) && array_filter($values, is_array(...)) === []) {
            sort($values, SORT_STRING);

            return;
        }

        ksort($values, SORT_STRING);

        foreach ($values as &$value) {
            if (is_array($value)) {
                self::sortRecursive($value);
            }
        }
    }
}
