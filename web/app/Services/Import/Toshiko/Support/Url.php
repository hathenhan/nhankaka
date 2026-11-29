<?php

namespace App\Services\Import\Toshiko\Support;

final class Url
{
    public const HOST = 'toshiko.vn';

    public const BASE = 'https://toshiko.vn';

    private const TRACKING_PARAMS = '/^(utm_[a-z0-9_]+|gclid|gbraid|wbraid|gad_source|fbclid|msclkid|ttclid|yclid|srsltid|mc_cid|mc_eid|_ga|_gl|igshid|zarsrc|ref_src|spm)$/i';

    /**
     * Turns any href/src found on the site into a normalised absolute URL.
     * Returns null for empty values, in-page anchors and non-navigable schemes (javascript:, data:, ...).
     */
    public static function absolute(?string $href, string $base = self::BASE): ?string
    {
        $href = trim((string) $href);

        if ($href === '' || $href[0] === '#') {
            return null;
        }

        if (preg_match('/^(mailto|tel):/i', $href)) {
            return $href;
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $href) && ! preg_match('#^https?://#i', $href)) {
            return null;
        }

        if (str_starts_with($href, '//')) {
            $href = 'https:'.$href;
        } elseif (! preg_match('#^https?://#i', $href)) {
            $href = self::resolveRelative($href, $base);
        }

        $parts = parse_url($href);

        if ($parts === false || empty($parts['host'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        $scheme = strtolower($parts['scheme'] ?? 'https');

        if ($host === 'www.'.self::HOST) {
            $host = self::HOST;
        }

        if ($host === self::HOST) {
            $scheme = 'https';
        }

        $url = $scheme.'://'.$host
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .self::encode($parts['path'] ?? '');

        if (isset($parts['query']) && $parts['query'] !== '') {
            $url .= '?'.self::encode($parts['query']);
        }

        if (isset($parts['fragment']) && $parts['fragment'] !== '') {
            $url .= '#'.self::encode($parts['fragment']);
        }

        return $url;
    }

    /** Absolute URL of a static asset: tracking parameters and the site's ?v= cache buster removed. */
    public static function asset(?string $src, string $base = self::BASE): ?string
    {
        $url = self::absolute($src, $base);

        if ($url === null || ! preg_match('#^https?://#', $url)) {
            return null;
        }

        return self::stripTracking($url, cacheBuster: true);
    }

    /** Absolute URL of a link with tracking parameters removed. */
    public static function link(?string $href, string $base = self::BASE): ?string
    {
        $url = self::absolute($href, $base);

        return $url === null ? null : self::stripTracking($url);
    }

    public static function stripTracking(string $url, bool $cacheBuster = false): string
    {
        if (! str_contains($url, '?')) {
            return $url;
        }

        [$beforeFragment, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        [$head, $query] = array_pad(explode('?', $beforeFragment, 2), 2, '');
        $host = strtolower((string) parse_url($head, PHP_URL_HOST));
        $isVideoHost = (bool) preg_match('/(^|\.)(youtube\.com|youtu\.be|youtube-nocookie\.com)$/', $host);
        $kept = [];

        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }

            $key = rawurldecode(explode('=', $pair, 2)[0]);

            if (preg_match(self::TRACKING_PARAMS, $key)) {
                continue;
            }

            if ($isVideoHost && in_array($key, ['si', 'feature', 'pp'], true)) {
                continue;
            }

            if ($cacheBuster && $host === self::HOST && $key === 'v') {
                continue;
            }

            $kept[] = $pair;
        }

        return $head
            .($kept === [] ? '' : '?'.implode('&', $kept))
            .($fragment === null || $fragment === '' ? '' : '#'.$fragment);
    }

    /** URL path without a trailing slash ("/" for the root). */
    public static function path(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $path = '/'.trim($path, '/');

        return $path;
    }

    /** @return list<string> decoded path segments */
    public static function segments(string $url): array
    {
        $path = trim(self::path($url), '/');

        return $path === '' ? [] : array_map('rawurldecode', explode('/', $path));
    }

    /** Last path segment, used as the slug of every entity. */
    public static function slug(string $url): string
    {
        $segments = self::segments($url);

        return $segments === [] ? '' : $segments[count($segments) - 1];
    }

    public static function isInternal(string $url): bool
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST)) === self::HOST;
    }

    /**
     * Appends query pairs, e.g. withQuery('https://toshiko.vn/ghe-massage', [['specification[]', '2'], ['page', '2']]).
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    public static function withQuery(string $url, array $pairs): string
    {
        if ($pairs === []) {
            return $url;
        }

        $query = implode('&', array_map(
            static fn (array $pair): string => rawurlencode($pair[0]).'='.rawurlencode($pair[1]),
            $pairs,
        ));

        return $url.(str_contains($url, '?') ? '&' : '?').$query;
    }

    private static function resolveRelative(string $href, string $base): string
    {
        $origin = self::BASE;
        $basePath = '/';

        if (preg_match('#^(https?://[^/?\#]+)([^?\#]*)#i', $base, $match)) {
            $origin = $match[1];
            $basePath = $match[2] === '' ? '/' : $match[2];
        }

        if ($href[0] === '/') {
            return $origin.$href;
        }

        if ($href[0] === '?') {
            return $origin.$basePath.$href;
        }

        $directory = substr($basePath, 0, (int) strrpos($basePath, '/') + 1);
        [$pathPart, $suffix] = self::splitPathSuffix($directory.$href);
        $resolved = [];

        foreach (explode('/', $pathPart) as $segment) {
            if ($segment === '..') {
                array_pop($resolved);
            } elseif ($segment !== '.' && $segment !== '') {
                $resolved[] = $segment;
            }
        }

        return $origin.'/'.implode('/', $resolved).$suffix;
    }

    /** @return array{0: string, 1: string} */
    private static function splitPathSuffix(string $value): array
    {
        $position = strcspn($value, '?#');

        return [substr($value, 0, $position), substr($value, $position)];
    }

    /** Percent-encodes everything that may not appear raw in a URL (spaces, quotes, non-ASCII bytes). */
    private static function encode(string $value): string
    {
        $value = preg_replace_callback(
            '/%(?![0-9a-fA-F]{2})|[^A-Za-z0-9\-._~:\/?#\[\]@!$&\'()*+,;=%]/',
            static fn (array $match): string => rawurlencode($match[0]),
            $value,
        ) ?? $value;

        return preg_replace_callback(
            '/%[0-9a-f]{2}/i',
            static fn (array $match): string => strtoupper($match[0]),
            $value,
        ) ?? $value;
    }
}
