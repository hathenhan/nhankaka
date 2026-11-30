<?php

namespace Tests\Feature\Perf;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pages must not run one query per item (N+1): the query count of a page is the same with
 * 2 and with 8 items. The page cache is off so every request renders.
 */
class QueryCountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['perf.page_cache.enabled' => false]);
    }

    private function queries(string $url): int
    {
        // First request warms the per-version caches (slug map, menus, settings).
        $this->get($url)->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_battery_finder_does_not_query_per_compatible_forklift(): void
    {
        $root = Category::factory()->industrial()->create(['name' => 'Pin xe nâng', 'slug' => 'pin-xe-nang']);
        $forkRoot = Category::factory()->industrial()->create(['name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien']);
        $forkChild = Category::factory()->industrial()->childOf($forkRoot)->create(['slug' => 'xe-nang-ngoi-lai']);

        $addBattery = function (int $volt) use ($root, $forkChild): void {
            $battery = Product::factory()->create(['category_id' => $root->id, 'name' => "Pin lithium {$volt}V 100Ah"]);
            ProductSpec::factory()->create(['product_id' => $battery->id, 'label' => 'Điện áp danh định', 'value' => $volt.'V']);
            ProductSpec::factory()->create(['product_id' => $battery->id, 'label' => 'Dung lượng', 'value' => '100 Ah']);
            $battery->compatibleProducts()->attach(Product::factory()->create(['category_id' => $forkChild->id])->id);
        };

        $addBattery(24);
        $addBattery(48);
        $few = $this->queries('/chon-pin-xe-nang');

        foreach ([24, 36, 48, 72, 80, 96] as $volt) {
            $addBattery($volt);
        }

        $this->assertSame($few, $this->queries('/chon-pin-xe-nang'), 'The battery finder runs a query per battery or forklift.');
    }
}
