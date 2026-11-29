<?php

namespace App\Console\Commands\Perf;

use App\Services\Perf\PageCacheWarmer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('page-cache:warm {--products=50 : Number of most viewed products to request}')]
#[Description('Fill the page cache: home page, root categories, rental landings and the most viewed products')]
class PageCacheWarmCommand extends Command
{
    public function handle(PageCacheWarmer $warmer): int
    {
        if (! config('perf.page_cache.enabled', true)) {
            $this->components->warn('The page cache is disabled (PAGE_CACHE_ENABLED=false): nothing to warm.');

            return self::SUCCESS;
        }

        $paths = $warmer->paths(max(0, (int) $this->option('products')));
        $failed = 0;
        $rows = [];

        $warmer->warm($paths, function (string $path, int $status, string $state, float $ms) use (&$failed, &$rows): void {
            if ($status === 0 || $status >= 500) {
                $failed++;
            }

            $rows[] = [$path, $status === 0 ? 'error' : (string) $status, $state, number_format($ms, 1)];
        });

        $this->table(['Path', 'Status', 'X-Page-Cache', 'ms'], $rows);
        $this->components->info(sprintf('%d page(s) requested, %d failed.', count($paths), $failed));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
