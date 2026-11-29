<?php

namespace Tests\Feature\Perf;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PerformanceIndexesTest extends TestCase
{
    use RefreshDatabase;

    public function test_performance_indexes_exist(): void
    {
        $expected = [
            'products' => ['products_active_views_index', 'products_active_sold_index', 'products_active_published_index', 'products_category_active_price_index'],
            'orders' => ['orders_customer_placed_index'],
            'posts' => ['posts_category_published_index'],
            'failed_jobs' => ['failed_jobs_failed_at_index'],
        ];

        foreach ($expected as $table => $names) {
            $present = array_column(Schema::getIndexes($table), 'name');

            foreach ($names as $name) {
                $this->assertContains($name, $present, "{$table}.{$name}");
            }
        }
    }

    public function test_most_viewed_query_uses_the_index_without_a_temp_sort(): void
    {
        $sql = 'SELECT id FROM products WHERE is_active = 1 ORDER BY view_count DESC LIMIT 50';

        if (DB::connection()->getDriverName() === 'sqlite') {
            $plan = collect(DB::select('EXPLAIN QUERY PLAN '.$sql))->pluck('detail')->implode(' | ');

            $this->assertStringContainsString('products_active_views_index', $plan);
            $this->assertStringNotContainsString('TEMP B-TREE', $plan);

            return;
        }

        // MySQL / MariaDB: the index is the chosen key and no filesort is needed.
        $row = (array) DB::select('EXPLAIN '.$sql)[0];

        $this->assertSame('products_active_views_index', $row['key'] ?? null);
        $this->assertStringNotContainsStringIgnoringCase('filesort', (string) ($row['Extra'] ?? ''));
    }
}
