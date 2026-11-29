<?php

namespace Tests\Feature\Catalog\Product;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class CompatibilityTest extends ProductPageTestCase
{
    public function test_a_battery_lists_its_forklifts_and_a_forklift_its_batteries(): void
    {
        $forklifts = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $batteries = $this->industrialRoot('Pin xe nâng', 'pin-xe-nang', 'thue-pin-xe-nang');
        $forklift = $this->rentableProduct($forklifts);
        $battery = Product::factory()->create(['category_id' => $batteries->getKey(), 'name' => 'Pin lithium 48V 300Ah', 'slug' => 'pin-lithium-48v-300ah']);
        $charger = Product::factory()->create(['category_id' => $batteries->getKey(), 'name' => 'Bộ sạc 48V', 'slug' => 'bo-sac-48v']);
        // Both directions of the pivot.
        $battery->compatibleProducts()->attach($forklift);
        $forklift->compatibleProducts()->attach($charger);

        $forkliftPage = $this->get($forklift->url);
        $forkliftPage->assertSee('Pin xe nâng tương thích');
        $forkliftPage->assertSee('Pin lithium 48V 300Ah');
        $forkliftPage->assertSee('Bộ sạc 48V');

        $batteryPage = $this->get($battery->url);
        $batteryPage->assertSee('Xe nâng điện tương thích');
        $batteryPage->assertSee('Xe nâng điện ngồi lái 1,5 tấn');
    }

    public function test_compatible_products_that_cannot_be_opened_are_left_out(): void
    {
        $forklifts = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $hiddenRoot = Category::factory()->industrial()->inactive()->create(['name' => 'Pin cũ']);
        $forklift = $this->rentableProduct($forklifts);
        $forklift->compatibleProducts()->attach(Product::factory()->create(['category_id' => $hiddenRoot->getKey(), 'name' => 'Pin của danh mục ẩn']));
        $forklift->compatibleProducts()->attach(Product::factory()->inactive()->create(['category_id' => $forklifts->getKey(), 'name' => 'Pin ngừng bán']));

        $response = $this->get($forklift->url);

        $response->assertOk();
        $response->assertDontSee('tương thích</h2>', false);
        $response->assertDontSee('Pin của danh mục ẩn');
        $response->assertDontSee('Pin ngừng bán');
    }

    public function test_health_products_never_look_up_compatibility(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        DB::enableQueryLog();
        $this->get($product->url)->assertOk();

        $this->assertEmpty(array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], 'product_compatibilities')));
    }
}
