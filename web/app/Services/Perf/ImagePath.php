<?php

namespace App\Services\Perf;

/**
 * Validation of the `{path}` of `/img/{width}/{path}`: a relative path on the public
 * disk that cannot leave it. The router has already decoded the URL once; anything
 * that still looks encoded is rejected as an attempt at double encoding.
 *
 * Rejected: empty paths, absolute paths ("/etc/passwd", "C:\…", "php://…"), null bytes
 * and control characters, backslashes, "." / ".." / empty segments, hidden segments
 * (".env"), percent-encoded sequences, paths inside the derivative directory, paths
 * longer than 1024 bytes and extensions outside `perf.images.extensions`.
 */
final class ImagePath
{
    public const MAX_LENGTH = 1024;

    /**
     * The normalised relative path, or null when it must not be served.
     */
    public static function normalise(string $path): ?string
    {
        if ($path === '' || strlen($path) > self::MAX_LENGTH) {
            return null;
        }

        // Control characters (null byte included), backslashes, drive letters and stream wrappers.
        if (preg_match('/[\x00-\x1F\x7F\\\\:]/', $path) === 1) {
            return null;
        }

        // Still percent-encoded after routing = double-encoded ("%252e%252e%252f").
        if (preg_match('/%[0-9A-Fa-f]{2}/', $path) === 1) {
            return null;
        }

        if (! mb_check_encoding($path, 'UTF-8') || str_starts_with($path, '/')) {
            return null;
        }

        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            if ($segment === '' || str_starts_with($segment, '.') || trim($segment) !== $segment) {
                return null;
            }
        }

        if ($segments[0] === (string) config('perf.images.derived_directory', '_derived')) {
            return null;
        }

        return self::hasAllowedExtension($path) ? $path : null;
    }

    public static function extension(string $path): string
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }

    /**
     * SVG and GIF files are served as they are, never re-encoded.
     */
    public static function isPassThrough(string $path): bool
    {
        return in_array(self::extension($path), ['svg', 'gif'], true);
    }

    private static function hasAllowedExtension(string $path): bool
    {
        $allowed = array_map('strtolower', (array) config('perf.images.extensions', []));

        return in_array(self::extension($path), $allowed, true);
    }
}
