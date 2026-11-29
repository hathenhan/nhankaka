<?php

namespace App\Support\Cache;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Global version stamp of everything the public pages are rendered from.
 *
 * Cached pages are keyed by {@see self::current()}; models using the
 * `BustsPageCache` trait call {@see self::bump()} whenever they change, which
 * makes every previously cached page unreachable without having to enumerate keys.
 */
final class PageCacheVersion
{
    public const KEY = 'page-cache:version';

    /**
     * The current version. Seeded from the clock (microseconds) the first time it is
     * read, so that a flushed cache does not hand out a version that was used before.
     */
    public static function current(): int
    {
        try {
            $store = Cache::store();
            $version = $store->get(self::KEY);

            if (is_numeric($version)) {
                return (int) $version;
            }

            $version = self::seed();
            $store->forever(self::KEY, $version);

            return $version;
        } catch (Throwable $e) {
            report($e);

            // No usable cache store: a value that changes every second keeps pages fresh enough.
            return time();
        }
    }

    /**
     * Invalidate every cached page.
     */
    public static function bump(): void
    {
        try {
            $store = Cache::store();

            // Make sure the key exists first: the database store cannot increment a missing key.
            $current = self::current();

            if (! is_int($store->increment(self::KEY))) {
                $store->forever(self::KEY, $current + 1);
            }
        } catch (Throwable $e) {
            // A cache outage must never block the write that triggered the bump.
            report($e);
        }
    }

    private static function seed(): int
    {
        return (int) now()->getPreciseTimestamp(6);
    }
}
