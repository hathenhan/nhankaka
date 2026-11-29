<?php

namespace App\Models\Concerns;

use App\Support\Cache\PageCacheVersion;
use Illuminate\Database\Eloquent\Model;

/**
 * For models whose change is visible on public (page-cached) pages: creating,
 * deleting or changing a visible column bumps the global page-cache version.
 *
 * A save that changes nothing, or only the columns listed in
 * {@see self::pageCacheIgnoredAttributes()}, leaves the cache alone.
 *
 * Writes that bypass model events (query-builder updates, `saveQuietly()`) do
 * not bump; call PageCacheVersion::bump() yourself when such a write changes
 * what visitors see. The product pivots are covered by App\Models\Pivots\*.
 *
 * @mixin Model
 */
trait BustsPageCache
{
    public static function bootBustsPageCache(): void
    {
        static::created(static function (Model $model): void {
            if ($model->shouldBustPageCacheOnCreate()) {
                PageCacheVersion::bump();
            }
        });

        // Also fired by increment() / decrement(), with the written columns still dirty.
        static::updated(static function (Model $model): void {
            if ($model->shouldBustPageCacheOnUpdate()) {
                PageCacheVersion::bump();
            }
        });

        static::deleted(static function (Model $model): void {
            if ($model->shouldBustPageCacheOnDelete()) {
                PageCacheVersion::bump();
            }
        });
    }

    /**
     * Columns whose change never shows on a cached page (counters, bookkeeping).
     *
     * @return list<string>
     */
    protected function pageCacheIgnoredAttributes(): array
    {
        return [];
    }

    public function shouldBustPageCacheOnCreate(): bool
    {
        return true;
    }

    /**
     * Runs inside the `updated` event, where getDirty() still holds exactly what was written.
     */
    public function shouldBustPageCacheOnUpdate(): bool
    {
        return $this->visibleDirtyAttributes() !== [];
    }

    public function shouldBustPageCacheOnDelete(): bool
    {
        return true;
    }

    /**
     * Dirty columns other than the timestamps and the ignored ones.
     *
     * @return list<string>
     */
    protected function visibleDirtyAttributes(): array
    {
        $ignored = [
            ...$this->pageCacheIgnoredAttributes(),
            (string) $this->getCreatedAtColumn(),
            (string) $this->getUpdatedAtColumn(),
        ];

        return array_values(array_diff(array_keys($this->getDirty()), $ignored));
    }
}
