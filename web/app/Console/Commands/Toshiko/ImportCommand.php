<?php

namespace App\Console\Commands\Toshiko;

use App\Support\Cache\PageCacheVersion;
use Database\Seeders\ContentSeeder;
use Database\Seeders\ToshikoCatalogSeeder;
use Illuminate\Console\Command;

/**
 * Thin wrapper around the seeders: loads the committed toshiko.vn snapshot
 * (database/seeders/data/toshiko) into the database, idempotently.
 */
class ImportCommand extends Command
{
    protected $signature = 'toshiko:import {--catalog-only : Skip stores, pages and blog posts}';

    protected $description = 'Nạp snapshot toshiko.vn (sản phẩm, cửa hàng, trang, bài viết) vào cơ sở dữ liệu; chạy lại an toàn';

    public function handle(): int
    {
        $seeders = [ToshikoCatalogSeeder::class];

        if (! $this->option('catalog-only')) {
            $seeders[] = ContentSeeder::class;
        }

        foreach ($seeders as $seeder) {
            $this->call('db:seed', ['--class' => $seeder, '--force' => true]);
        }

        PageCacheVersion::bump();

        return self::SUCCESS;
    }
}
