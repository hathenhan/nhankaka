<?php

namespace App\Filament\Resources\Content\Redirects;

use App\Models\Redirect;

/**
 * Validation of admin-managed redirects.
 *
 * A redirect is applied before routing, so a careless rule could hide the admin panel,
 * a payment callback or the asset routes. Technical prefixes are therefore refused as
 * the source of a redirect, and loops (also through a chain of rules) are rejected.
 */
final class RedirectRules
{
    /**
     * First path segments no redirect may start from, besides the admin path of config('site.admin.path').
     *
     * @var list<string>
     */
    public const PROTECTED_PREFIXES = [
        'livewire', 'filament', 'payment', 'webhooks', 'img', 'build', 'storage', 'up', 'api',
        'css', 'js', 'fonts', 'images', 'vendor', 'sitemap', 'sitemap.xml', 'robots.txt', 'llms.txt', 'feed',
        'favicon.ico', 'favicon.svg', '__styleguide',
    ];

    private const MAX_HOPS = 10;

    /**
     * @return list<string>
     */
    public static function protectedPrefixes(): array
    {
        return array_values(array_unique([...self::PROTECTED_PREFIXES, strtolower(trim((string) config('site.admin.path', 'backend'), '/'))]));
    }

    /**
     * Error for a source path that cannot be redirected, else null.
     */
    public static function checkFrom(string $from): ?string
    {
        $path = Redirect::normalizePath($from);

        if ($path === '/') {
            return 'Không thể chuyển hướng trang chủ.';
        }

        $first = strtolower(explode('/', ltrim($path, '/'))[0]);

        if (in_array($first, self::protectedPrefixes(), true)) {
            return 'Đường dẫn bắt đầu bằng "/'.$first.'" là đường dẫn kỹ thuật của hệ thống (trang quản trị, thanh toán, ảnh, file tĩnh…), không được chuyển hướng.';
        }

        return null;
    }

    /**
     * Error for a destination that is not a site path or an http(s) URL, or that leads back to the source.
     */
    public static function checkTo(string $to, string $from, ?int $ignoreId = null): ?string
    {
        $to = trim($to);
        $isPath = str_starts_with($to, '/') && ! str_starts_with($to, '//');

        if (! $isPath && preg_match('~^https?://[^\s/]+~i', $to) !== 1) {
            return 'Đích đến phải bắt đầu bằng "/" (trang trong website) hoặc "https://".';
        }

        $source = Redirect::normalizePath($from);
        $target = self::internalPath($to);

        if ($target === null) {
            return null;
        }

        if ($target === $source) {
            return 'Đích đến trùng với đường dẫn nguồn: chuyển hướng sẽ bị lặp.';
        }

        // Follow the chain of active rules from the target; reaching the source means a loop.
        $seen = [];

        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            $next = Redirect::query()
                ->active()
                ->when($ignoreId !== null, static fn ($query) => $query->whereKeyNot($ignoreId))
                ->where('from_path', $target)
                ->value('to_url');

            if ($next === null) {
                return null;
            }

            $target = self::internalPath((string) $next);

            if ($target === null) {
                return null;
            }

            if ($target === $source || isset($seen[$target])) {
                return 'Chuyển hướng này tạo thành vòng lặp với các chuyển hướng khác.';
            }

            $seen[$target] = true;
        }

        return 'Chuỗi chuyển hướng quá dài (trên '.self::MAX_HOPS.' bước).';
    }

    /**
     * Normalised path of a destination on this site, null for an external URL.
     */
    private static function internalPath(string $url): ?string
    {
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return Redirect::normalizePath($url);
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $own = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $host !== '' && $host === $own ? Redirect::normalizePath($url) : null;
    }
}
