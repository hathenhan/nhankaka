<?php

namespace App\Console\Commands\Perf;

use App\Support\Cache\PageCacheVersion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('page-cache:clear')]
#[Description('Invalidate every cached page (bumps the page-cache version)')]
class PageCacheClearCommand extends Command
{
    public function handle(): int
    {
        $before = PageCacheVersion::current();
        PageCacheVersion::bump();

        $this->components->info(sprintf('Page cache cleared (version %d → %d).', $before, PageCacheVersion::current()));

        return self::SUCCESS;
    }
}
