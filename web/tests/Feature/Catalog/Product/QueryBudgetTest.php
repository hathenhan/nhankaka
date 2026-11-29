<?php

namespace Tests\Feature\Catalog\Product;

use App\Models\Category;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\InstallmentPlan;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductQuestion;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * The product page runs a bounded number of queries whatever the product has
 * (variants, flash sale, reviews, questions, rails), measured on a render that
 * is not served from the page cache.
 */
class QueryBudgetTest extends ProductPageTestCase
{
    public const BUDGET = 14;

    private function countQueries(string $url): array
    {
        // Warm the application caches (settings, menu, slug map) like a running site.
        $this->get($url)->assertOk();

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->get($url)->assertOk();

        return $queries;
    }

    public function test_a_rich_sale_page_stays_within_the_budget(): void
    {
        $root = $this->healthRoot();
        $child = Category::factory()->childOf($root)->create();
        $product = $this->fullProduct($child);
        Store::factory()->count(3)->create();
        ProductVariant::factory()->count(2)->create(['product_id' => $product->getKey()]);
        $sale = FlashSale::factory()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addDay()]);
        FlashSaleItem::factory()->create(['flash_sale_id' => $sale->getKey(), 'product_id' => $product->getKey(), 'sale_price' => 20_000_000]);
        InstallmentPlan::factory()->count(3)->create();
        Review::factory()->approved()->count(8)->create(['product_id' => $product->getKey()]);
        $question = ProductQuestion::factory()->approved()->create(['product_id' => $product->getKey()]);
        ProductQuestion::factory()->approved()->staffReplyTo($question)->create();

        // Rails: products of the same child, of the root, some rentable or on flash sale.
        foreach (Product::factory()->count(6)->create(['category_id' => $child->getKey()]) as $other) {
            ProductImage::factory()->create(['product_id' => $other->getKey(), 'is_primary' => true]);
        }
        Product::factory()->count(4)->create(['category_id' => $root->getKey()]);

        $queries = $this->countQueries($product->url);

        $this->assertLessThanOrEqual(self::BUDGET, count($queries), "Queries:\n".implode("\n", $queries));
    }

    public function test_a_rental_page_with_compatible_products_stays_within_the_budget(): void
    {
        $forklifts = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $batteries = $this->industrialRoot('Pin xe nâng', 'pin-xe-nang', 'thue-pin-xe-nang');
        $batteryChild = Category::factory()->childOf($batteries)->create();
        $product = $this->rentableProduct($forklifts);
        $compatible = $this->rentableProduct($batteryChild, ['slug' => 'pin-48v', 'name' => 'Pin 48V']);
        $product->compatibleWith()->attach($compatible);
        $product->compatibleProducts()->attach(Product::factory()->create(['category_id' => $batteries->getKey()]));
        $this->rentableProduct($forklifts, ['slug' => 'xe-nang-khac', 'name' => 'Xe nâng khác']);

        foreach ([$product->url, $product->rental_url] as $url) {
            $queries = $this->countQueries($url);

            $this->assertLessThanOrEqual(self::BUDGET, count($queries), "{$url}:\n".implode("\n", $queries));
        }
    }
}
