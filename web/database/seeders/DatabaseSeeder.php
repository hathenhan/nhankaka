<?php

namespace Database\Seeders;

use App\Support\Cache\PageCacheVersion;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/**
 * Complete, browsable store without network access. Every seeder is idempotent
 * (updateOrCreate by slug / code) and can be run alone. No model factories or Faker:
 * this runs in production too.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            CatalogStructureSeeder::class,
            ToshikoCatalogSeeder::class,
        ]);

        if (filter_var(env('SEED_DEMO', true), FILTER_VALIDATE_BOOLEAN)) {
            $this->call(DemoIndustrialSeeder::class);
        }

        $this->call(ContentSeeder::class);

        Settings::flush();
        PageCacheVersion::bump();
    }
}
