<?php

namespace App\Services\Seo;

use App\Support\Seo\SeoData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\Request;

/**
 * Canonical and robots policy of paginated listings (categories, rental
 * landings, blog, search).
 *
 * | request                                  | canonical        | robots   | prev / next | title            |
 * | ---------------------------------------- | ---------------- | -------- | ----------- | ---------------- |
 * | page 1, no filter (also ?page=1)         | base URL         | index    | next only   | as given         |
 * | page N > 1, no filter                    | base?page=N      | index    | both        | + " – Trang N"   |
 * | any filter, or a sort other than default | base URL         | noindex  | none        | as given (+ page)|
 *
 * Parameters that are neither a filter key, `sort` nor `page` never reach the
 * canonical URL. A page beyond the last one is the caller's 404 (a paginator
 * cannot know it); this class only reads the paginator it is given.
 */
final class ListingSeo
{
    /**
     * @param  string  $baseUrl  path or absolute URL of the listing without query string
     * @param  list<string>  $filterKeys  query-string keys that filter the listing (e.g. filter group codes, `gia`, `thuong-hieu`)
     * @param  string  $defaultSort  value of `sort` that is the listing's own order
     */
    public static function apply(
        SeoData $seo,
        Request $request,
        string $baseUrl,
        LengthAwarePaginator|Paginator $paginator,
        array $filterKeys,
        string $defaultSort = 'default',
    ): SeoData {
        $baseUrl = self::stripQuery($baseUrl);
        $page = max(1, $paginator->currentPage());
        $variant = self::isVariant($request, $filterKeys, $defaultSort);

        if ($page > 1) {
            self::suffixTitle($seo, $page);
        }

        if ($variant) {
            return $seo->canonical($baseUrl)->noindex()->prev(null)->next(null);
        }

        return $seo
            ->canonical($page > 1 ? self::pageUrl($baseUrl, $page) : $baseUrl)
            ->prev($page > 1 ? self::pageUrl($baseUrl, $page - 1) : null)
            ->next($paginator->hasMorePages() ? self::pageUrl($baseUrl, $page + 1) : null);
    }

    /**
     * "/ghe-massage", 1 => "/ghe-massage"; 3 => "/ghe-massage?page=3".
     */
    public static function pageUrl(string $baseUrl, int $page): string
    {
        $baseUrl = self::stripQuery($baseUrl);

        return $page > 1 ? $baseUrl.'?page='.$page : $baseUrl;
    }

    /**
     * True when the request filters or reorders the listing.
     *
     * @param  list<string>  $filterKeys
     */
    public static function isVariant(Request $request, array $filterKeys, string $defaultSort = 'default'): bool
    {
        $query = $request->query();

        foreach ($filterKeys as $key) {
            if (isset($query[$key]) && self::filled($query[$key])) {
                return true;
            }
        }

        $sort = $query['sort'] ?? null;

        if (is_array($sort)) {
            return self::filled($sort);
        }

        return is_string($sort) && trim($sort) !== '' && trim($sort) !== $defaultSort;
    }

    private static function suffixTitle(SeoData $seo, int $page): void
    {
        $title = $seo->getBaseTitle();
        $suffix = " – Trang {$page}";

        if ($title === null || str_ends_with($title, $suffix)) {
            return;
        }

        $seo->title($title.$suffix);
    }

    private static function stripQuery(string $url): string
    {
        $at = strpos($url, '?');

        return $at === false ? $url : substr($url, 0, $at);
    }

    private static function filled(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (self::filled($item)) {
                    return true;
                }
            }

            return false;
        }

        return is_scalar($value) && trim((string) $value) !== '';
    }
}
