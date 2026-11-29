<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Application settings editable in the admin panel (table `settings`), with
 * `config('site.defaults')` as fallback:
 *
 *     Settings::get('site.hotline_sales');          // row, else config default
 *     Settings::get('payment.vnpay.hash_secret');   // decrypted transparently
 *     Settings::set('payment.vnpay.hash_secret', $secret, encrypted: true);
 *
 * All rows are loaded in one query and cached forever under {@see self::CACHE_KEY};
 * a write through this class or through the Setting model drops the cache. The
 * cache holds the values exactly as stored, so encrypted rows stay encrypted
 * there; they are decrypted in memory, once per request.
 *
 * Reading never throws: without a database, a `settings` table (fresh install)
 * or a working cache store the defaults are served. Nothing here logs or puts
 * a setting value into an exception message.
 */
final class Settings
{
    public const CACHE_KEY = 'settings:map';

    /**
     * Container key of the decoded map of the current request / test.
     */
    private const MEMO = 'kernel.settings.memo';

    /**
     * Value of a setting: the stored row when it exists and is not null, else
     * `config("site.defaults.$key")`, else `$default`.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $stored = self::stored();

        if (isset($stored[$key])) {
            return $stored[$key];
        }

        return config('site.defaults.'.$key) ?? value($default);
    }

    /**
     * Boolean reading of a setting ("0", "false", "off", "" and null are false).
     */
    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key);

        if ($value === null) {
            return $default;
        }

        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /**
     * Integer reading of a setting (amounts in VND, percentages, day counts).
     */
    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * Several settings at once. Pass a list of keys, or key => default pairs.
     *
     * @param  array<int|string, mixed>  $keys
     * @return array<string, mixed>
     */
    public static function many(array $keys): array
    {
        $values = [];

        foreach ($keys as $key => $default) {
            if (is_int($key)) {
                $values[(string) $default] = self::get((string) $default);
            } else {
                $values[$key] = self::get($key, $default);
            }
        }

        return $values;
    }

    /**
     * Every known setting keyed by dotted key: the defaults overlaid with the stored rows.
     *
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        return array_merge(Arr::dot((array) config('site.defaults', [])), self::stored());
    }

    public static function has(string $key): bool
    {
        return self::get($key) !== null;
    }

    /**
     * Store a setting. With `$encrypted` the value is encrypted at rest (gateway
     * secrets, CRM password); reading it back needs no flag.
     */
    public static function set(string $key, mixed $value, bool $encrypted = false): void
    {
        $setting = Setting::query()->firstOrNew(['key' => $key]);

        // Flag first: the model encodes `value` according to the flag it holds.
        $setting->is_encrypted = $encrypted;
        $setting->value = $value;
        $setting->save();

        self::flush();
    }

    /**
     * Store several settings: key => value.
     *
     * @param  array<string, mixed>  $values
     */
    public static function setMany(array $values, bool $encrypted = false): void
    {
        foreach ($values as $key => $value) {
            self::set($key, $value, $encrypted);
        }
    }

    /**
     * Delete the stored row, so the default applies again.
     */
    public static function forget(string $key): void
    {
        Setting::query()->where('key', $key)->get()->each->delete();

        self::flush();
    }

    /**
     * Drop the cached map (called after every write, also by the Setting model).
     */
    public static function flush(): void
    {
        app()->forgetInstance(self::MEMO);

        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // No usable cache store: nothing was cached either.
        }
    }

    /**
     * Stored settings with a non-null value, decoded and decrypted.
     *
     * @return array<string, mixed>
     */
    private static function stored(): array
    {
        $app = app();

        if ($app->bound(self::MEMO)) {
            return $app->make(self::MEMO);
        }

        $decoded = [];

        foreach (self::rawMap() as $key => $raw) {
            $value = self::decode($raw);

            if ($value !== null) {
                $decoded[$key] = $value;
            }
        }

        $app->instance(self::MEMO, $decoded);

        return $decoded;
    }

    /**
     * key => value column exactly as stored (JSON text, encrypted rows still encrypted).
     *
     * @return array<string, string|null>
     */
    private static function rawMap(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached)) {
                return $cached;
            }
        } catch (Throwable) {
            // Cache store unavailable (e.g. its table is not migrated yet): read the database.
            return self::load() ?? [];
        }

        $map = self::load();

        if ($map === null) {
            return [];
        }

        try {
            Cache::forever(self::CACHE_KEY, $map);
        } catch (Throwable) {
            // Served uncached.
        }

        return $map;
    }

    /**
     * @return array<string, string|null>|null null when the table cannot be read
     */
    private static function load(): ?array
    {
        try {
            return Setting::query()->toBase()->pluck('value', 'key')->all();
        } catch (Throwable) {
            // No database or no `settings` table yet (before the first migration).
            return null;
        }
    }

    /**
     * Decode one stored value through the model, which owns the storage format.
     */
    private static function decode(mixed $raw): mixed
    {
        if ($raw === null) {
            return null;
        }

        try {
            return (new Setting)->setRawAttributes(['value' => $raw])->value;
        } catch (Throwable) {
            // Unreadable row: behaves as "not set". The value is deliberately not reported.
            return null;
        }
    }
}
