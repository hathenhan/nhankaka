<?php

namespace App\Support\Media;

/**
 * URLs of stored images. A stored image path has one of three forms:
 *
 *  1. an absolute `http(s)://` (or protocol-relative `//`) URL: used as it is,
 *     e.g. an image still hosted on the old site or a CDN;
 *  2. a path starting with "/": a static asset under `public/`
 *     ("/images/demo/t90.webp"), used as it is;
 *  3. anything else: a path on the `public` disk ("products/t90/1.jpg"),
 *     served resized as WebP through `/img/{width}/{path}`.
 *
 * Only form 3 is resizable; forms 1 and 2 pass through unchanged and have no
 * srcset. SVG and GIF files of form 3 are served as the original file.
 */
final class ImageUrl
{
    /**
     * Widths the resize route accepts (single source of truth; anything else is
     * snapped up to the next one, so the number of derivatives stays bounded).
     *
     * @var list<int>
     */
    public const ALLOWED_WIDTHS = [120, 240, 360, 480, 640, 800, 1080, 1320, 1600, 1920];

    /**
     * Widths of a default srcset: enough steps for cards and galleries on 1x–3x screens.
     *
     * @var list<int>
     */
    public const SRCSET_WIDTHS = [240, 360, 480, 640, 800, 1080, 1320];

    public const PLACEHOLDER = '/images/placeholder.svg';

    /**
     * Extensions the resize route does not process.
     *
     * @var list<string>
     */
    private const NOT_RESIZABLE = ['svg', 'gif'];

    /**
     * URL of an image at (about) the given display width in CSS pixels × DPR.
     * Null or empty gives the placeholder.
     */
    public static function for(?string $path, int $width = 800): string
    {
        $path = self::clean($path);

        if ($path === '') {
            return self::placeholder();
        }

        if (self::isPassThrough($path)) {
            return $path;
        }

        if (! self::hasResizableExtension($path)) {
            return self::original($path);
        }

        return '/img/'.self::snap($width).'/'.self::encode($path);
    }

    /**
     * `srcset` attribute value ("… 360w, … 640w"); empty string when the image
     * cannot be resized (pass-through forms, SVG, GIF, no image).
     *
     * @param  list<int>  $widths
     */
    public static function srcset(?string $path, array $widths = self::SRCSET_WIDTHS): string
    {
        if (! self::isResizable($path)) {
            return '';
        }

        $encoded = self::encode(self::clean($path));
        $snapped = array_unique(array_map(self::snap(...), $widths));
        sort($snapped);

        return implode(', ', array_map(
            static fn (int $width): string => "/img/{$width}/{$encoded} {$width}w",
            $snapped,
        ));
    }

    /**
     * URL of the untouched file (downloads, zoom, formats that are not resized).
     */
    public static function original(?string $path): string
    {
        $path = self::clean($path);

        if ($path === '') {
            return self::placeholder();
        }

        return self::isPassThrough($path) ? $path : '/storage/'.self::encode($path);
    }

    /**
     * Whether `/img/{width}/{path}` can serve this image.
     */
    public static function isResizable(?string $path): bool
    {
        $path = self::clean($path);

        return $path !== '' && ! self::isPassThrough($path) && self::hasResizableExtension($path);
    }

    public static function placeholder(): string
    {
        return self::PLACEHOLDER;
    }

    /**
     * The allowed width that is used for a requested width: the next allowed
     * width up, capped at the largest.
     */
    public static function snap(int $width): int
    {
        foreach (self::ALLOWED_WIDTHS as $allowed) {
            if ($width <= $allowed) {
                return $allowed;
            }
        }

        return self::ALLOWED_WIDTHS[array_key_last(self::ALLOWED_WIDTHS)];
    }

    public static function isAllowedWidth(int $width): bool
    {
        return in_array($width, self::ALLOWED_WIDTHS, true);
    }

    private static function clean(?string $path): string
    {
        return trim((string) $path);
    }

    private static function isPassThrough(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('#^https?://#i', $path) === 1;
    }

    private static function hasResizableExtension(string $path): bool
    {
        return ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::NOT_RESIZABLE, true);
    }

    /**
     * rawurlencode every segment; empty, "." and ".." segments are dropped so a
     * stored path can never point outside the disk.
     */
    private static function encode(string $path): string
    {
        $segments = [];

        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                continue;
            }

            $segments[] = rawurlencode($segment);
        }

        return implode('/', $segments);
    }
}
