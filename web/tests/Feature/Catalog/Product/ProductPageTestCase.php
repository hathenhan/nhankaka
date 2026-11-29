<?php

namespace Tests\Feature\Catalog\Product;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductFaq;
use App\Models\ProductImage;
use App\Models\ProductSpec;
use App\Models\RentalPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Shared fixtures of the product page tests.
 */
abstract class ProductPageTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Measure and inspect the real rendering, not the page cache.
        config(['perf.page_cache.enabled' => false]);
    }

    protected function healthRoot(array $attributes = []): Category
    {
        return Category::factory()->create(array_merge(['name' => 'Ghế massage', 'slug' => 'ghe-massage'], $attributes));
    }

    protected function industrialRoot(string $name, string $slug, string $rentalSlug): Category
    {
        return Category::factory()->industrial()->create([
            'name' => $name,
            'slug' => $slug,
            'rental_slug' => $rentalSlug,
            'rental_name' => 'Thuê '.mb_strtolower($name),
        ]);
    }

    /**
     * A product with images, specs and FAQs, like the seeded Toshiko catalogue.
     */
    protected function fullProduct(Category $category, array $attributes = []): Product
    {
        $product = Product::factory()->create(array_merge([
            'category_id' => $category->getKey(),
            'name' => 'Ghế massage Toshiko T90',
            'slug' => 'ghe-massage-toshiko-t90',
            'sku' => 'T90',
            'price' => 27_990_000,
            'list_price' => 39_990_000,
            'highlights' => ['Con lăn 4D', 'Nhiệt hồng ngoại'],
            'promotions' => ['Tặng xe đạp tập X9'],
            'installment_available' => true,
        ], $attributes));

        foreach (range(0, 3) as $i) {
            ProductImage::factory()->create([
                'product_id' => $product->getKey(),
                'path' => "products/t90/{$i}.jpg",
                'alt' => $i === 0 ? 'Ghế massage T90 nhìn nghiêng' : null,
                'sort_order' => $i,
                'is_primary' => $i === 0,
            ]);
        }

        foreach (range(1, 12) as $i) {
            ProductSpec::factory()->create([
                'product_id' => $product->getKey(),
                'group_name' => $i <= 6 ? 'Thông tin chung' : 'Tính năng massage',
                'label' => "Thông số {$i}",
                'value' => "Giá trị {$i}",
                'sort_order' => $i,
            ]);
        }

        ProductFaq::factory()->create([
            'product_id' => $product->getKey(),
            'question' => 'Ghế bảo hành bao lâu?',
            'answer' => 'Bảo hành động cơ 20 năm, bảo trì trọn đời tại nhà.',
        ]);

        return $product;
    }

    protected function rentableProduct(Category $root, array $attributes = []): Product
    {
        $product = Product::factory()->create(array_merge([
            'category_id' => $root->getKey(),
            'name' => 'Xe nâng điện ngồi lái 1,5 tấn',
            'slug' => 'xe-nang-dien-ngoi-lai-1-5-tan',
            'price' => 295_000_000,
            'allows_rental' => true,
            'rental_summary' => 'Thuê theo tháng, bảo trì trọn gói.',
        ], $attributes));

        RentalPlan::factory()->create([
            'product_id' => $product->getKey(),
            'name' => 'Thuê theo tháng',
            'price_per_unit' => 9_500_000,
            'min_duration' => 3,
            'max_duration' => 36,
            'deposit_amount' => 30_000_000,
            'delivery_fee' => null,
            'sort_order' => 0,
        ]);
        RentalPlan::factory()->daily()->withDeliveryFee(1_500_000)->create([
            'product_id' => $product->getKey(),
            'price_per_unit' => 650_000,
            'min_duration' => 2,
            'deposit_amount' => 10_000_000,
            'sort_order' => 1,
        ]);

        return $product;
    }

    /**
     * The JSON-LD @graph of a rendered page.
     *
     * @return list<array<string, mixed>>
     */
    protected function jsonLd(TestResponse $response): array
    {
        preg_match_all('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', (string) $response->getContent(), $matches);
        $this->assertNotEmpty($matches[1], 'No JSON-LD on the page.');

        $graph = [];

        foreach ($matches[1] as $json) {
            $document = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            $graph = array_merge($graph, $document['@graph'] ?? [$document]);
        }

        return $graph;
    }

    /**
     * @param  list<array<string, mixed>>  $graph
     * @return list<array<string, mixed>>
     */
    protected function nodes(array $graph, string $type): array
    {
        return array_values(array_filter($graph, static fn (array $node): bool => ($node['@type'] ?? null) === $type));
    }
}
