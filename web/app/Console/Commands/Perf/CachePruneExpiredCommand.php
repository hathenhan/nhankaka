<?php

namespace App\Console\Commands\Perf;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The `database` cache store never deletes a row on its own: an expired entry stays
 * until the same key is written again. Cached pages are keyed by the page-cache
 * version and by their query string, so every content change (and anyone requesting
 * pages with made-up query strings) leaves dead rows of a few hundred kilobytes each.
 * This command deletes what has expired, for every configured database store.
 */
#[Signature('cache:prune-expired')]
#[Description('Delete expired rows of the database cache stores (cached pages, rate-limit counters, locks)')]
class CachePruneExpiredCommand extends Command
{
    private const CHUNK = 500;

    public function handle(): int
    {
        $seen = [];
        $deleted = 0;

        foreach ((array) config('cache.stores', []) as $store) {
            if (! is_array($store) || ($store['driver'] ?? null) !== 'database') {
                continue;
            }

            $connection = $store['connection'] ?? null;
            $lockConnection = $store['lock_connection'] ?? $connection;
            $table = (string) ($store['table'] ?? 'cache');
            $lockTable = (string) ($store['lock_table'] ?? 'cache_locks');

            foreach ([[$connection, $table], [$lockConnection, $lockTable]] as [$name, $target]) {
                $id = ($name ?? '').'|'.$target;

                if (isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;

                try {
                    $deleted += $this->prune($name, $target);
                } catch (Throwable $e) {
                    // A missing table (another driver in use) must not fail the scheduler.
                    $this->components->warn("Bỏ qua bảng {$target}: ".$e->getMessage());
                }
            }
        }

        $this->components->info("Đã xoá {$deleted} dòng cache hết hạn.");

        return self::SUCCESS;
    }

    /**
     * Small batches: a page entry is large, and one long delete would hold locks the storefront needs.
     */
    private function prune(?string $connection, string $table): int
    {
        $now = now()->getTimestamp();
        $total = 0;

        do {
            $keys = DB::connection($connection)->table($table)->where('expiration', '<=', $now)->limit(self::CHUNK)->pluck('key');

            if ($keys->isEmpty()) {
                break;
            }

            $total += DB::connection($connection)->table($table)->whereIn('key', $keys->all())->where('expiration', '<=', $now)->delete();
        } while ($keys->count() === self::CHUNK);

        return $total;
    }
}
