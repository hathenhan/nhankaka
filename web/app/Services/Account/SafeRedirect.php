<?php

namespace App\Services\Account;

use Illuminate\Http\Request;

/**
 * Only an internal path may be the target of "go back after login".
 */
final class SafeRedirect
{
    private const SESSION_KEY = 'url.intended';

    /**
     * Pages that make no sense as a destination after logging in.
     */
    private const SKIP = [
        '/tai-khoan/dang-nhap', '/tai-khoan/dang-ky', '/tai-khoan/dang-xuat',
        '/tai-khoan/quen-mat-khau', '/tai-khoan/dat-lai-mat-khau', '/tai-khoan/trang-thai',
    ];

    /**
     * The path (with query) of an internal URL, or null for anything else: other hosts,
     * protocol-relative "//host", backslash tricks, control characters, javascript: URLs.
     */
    public static function path(?string $url, Request $request): ?string
    {
        if ($url === null || $url === '' || strlen($url) > 2000 || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            return null;
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            $parts = parse_url($url);

            if ($parts === false || strcasecmp((string) ($parts['host'] ?? ''), $request->getHost()) !== 0) {
                return null;
            }

            $url = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        }

        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path)) {
            return null;
        }

        foreach (self::SKIP as $skip) {
            if (str_starts_with($path, $skip)) {
                return null;
            }
        }

        return $url;
    }

    /**
     * Remember where to go after logging in (ignored unless internal).
     */
    public static function remember(Request $request, ?string $url): void
    {
        $path = self::path($url, $request);

        if ($path !== null) {
            $request->session()->put(self::SESSION_KEY, $path);
        }
    }

    /**
     * Take the remembered destination out of the session.
     */
    public static function pull(Request $request): ?string
    {
        $url = $request->session()->pull(self::SESSION_KEY);

        return is_string($url) ? self::path($url, $request) : null;
    }
}
