<?php

namespace App\Services\Perf;

use App\View\Storefront;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Vite;
use Throwable;

/**
 * `Link` header value that preloads the built CSS and the two key font files
 * ({@see Storefront::PRELOAD_FONTS}), resolved from the Vite manifest of the active
 * build directory (`VITE_BUILD_DIRECTORY`, config `kernel.vite_build_directory`).
 *
 * The parsed result is cached under a key that contains the manifest's path and
 * modification time (a new build is picked up at once) and memoised for the process.
 * Without a manifest, or while the Vite dev server runs, there is nothing to preload.
 */
final class AssetPreloads
{
    /** @var array<string, string> */
    private static array $memo = [];

    public static function header(): string
    {
        if (! config('perf.preload.enabled', true) || self::isRunningHot()) {
            return '';
        }

        $manifest = public_path(self::buildDirectory().'/manifest.json');
        $mtime = @filemtime($manifest);

        if ($mtime === false) {
            return '';
        }

        $key = 'perf:preload:'.hash('xxh3', $manifest.'|'.$mtime.'|'.config('app.asset_url'));

        if (isset(self::$memo[$key])) {
            return self::$memo[$key];
        }

        try {
            $value = Cache::rememberForever($key, static fn (): string => self::build($manifest));
        } catch (Throwable) {
            $value = self::build($manifest);
        }

        return self::$memo[$key] = $value;
    }

    public static function flush(): void
    {
        self::$memo = [];
    }

    public static function buildDirectory(): string
    {
        $directory = trim((string) config('kernel.vite_build_directory'), " /\t\n");

        return $directory === '' ? 'build' : $directory;
    }

    private static function build(string $manifestPath): string
    {
        $manifest = json_decode((string) @file_get_contents($manifestPath), true);

        if (! is_array($manifest)) {
            return '';
        }

        $links = [];

        foreach ((array) config('perf.preload.css', []) as $entry) {
            $file = $manifest[$entry]['file'] ?? null;

            if (is_string($file) && str_ends_with($file, '.css')) {
                $links[] = '<'.self::url($file).'>; rel=preload; as=style';
            }

            foreach ((array) ($manifest[$entry]['css'] ?? []) as $css) {
                if (is_string($css)) {
                    $links[] = '<'.self::url($css).'>; rel=preload; as=style';
                }
            }
        }

        foreach (Storefront::PRELOAD_FONTS as $font) {
            $file = $manifest[$font]['file'] ?? null;

            if (is_string($file)) {
                $links[] = '<'.self::url($file).'>; rel=preload; as=font; type="font/woff2"; crossorigin';
            }
        }

        return implode(', ', array_unique($links));
    }

    private static function url(string $file): string
    {
        $path = '/'.self::buildDirectory().'/'.ltrim($file, '/');
        $base = rtrim((string) config('app.asset_url'), '/');

        return $base === '' ? $path : $base.$path;
    }

    private static function isRunningHot(): bool
    {
        try {
            return Vite::isRunningHot();
        } catch (Throwable) {
            return false;
        }
    }
}
