<?php

namespace Tests\Feature\Kernel;

use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\PriceQuote;
use App\Services\Catalog\Pricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use RefreshDatabase;

    private Pricing $pricing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pricing = new Pricing;
    }

    private function product(int $price, ?int $listPrice = null, array $extra = []): Product
    {
        return Product::factory()->create(['price' => $price, 'list_price' => $listPrice, ...$extra]);
    }

    private function flash(Product $product, int $salePrice, array $item = [], ?FlashSale $sale = null): FlashSaleItem
    {
        return FlashSaleItem::factory()->create([
            'flash_sale_id' => ($sale ?? FlashSale::factory()->create())->id,
            'product_id' => $product->id,
            'sale_price' => $salePrice,
            ...$item,
        ]);
    }

    public function test_plain_price_without_list_price(): void
    {
        $quote = $this->pricing->quote($this->product(27_990_000));

        $this->assertSame(27_990_000, $quote->price);
        $this->assertNull($quote->listPrice);
        $this->assertNull($quote->discountPercent);
        $this->assertFalse($quote->isFlashSale);
        $this->assertNull($quote->flashEndsAt);
        $this->assertNull($quote->flashRemaining);
        $this->assertFalse($quote->onRequest);
        $this->assertSame(0, $quote->saving());
        $this->assertFalse($quote->hasDiscount());
    }

    public function test_list_price_gives_a_floored_discount(): void
    {
        $quote = $this->pricing->quote($this->product(21_990_000, 27_990_000));

        $this->assertSame(21_990_000, $quote->price);
        $this->assertSame(27_990_000, $quote->listPrice);
        // 6.000.000 / 27.990.000 = 21,43…%
        $this->assertSame(21, $quote->discountPercent);
        $this->assertSame(6_000_000, $quote->saving());
        $this->assertTrue($quote->hasDiscount());

        // 1 / 3 = 33,33 % and 999 / 1000 = 99,9 %: always rounded down.
        $this->assertSame(33, $this->pricing->quote($this->product(2_000_000, 3_000_000))->discountPercent);
        $this->assertSame(99, $this->pricing->quote($this->product(1_000, 1_000_000))->discountPercent);
        $this->assertSame(0, $this->pricing->quote($this->product(9_990_000, 10_000_000))->discountPercent);
    }

    public function test_a_list_price_that_is_not_greater_is_ignored(): void
    {
        foreach ([20_000_000, 15_000_000, 0] as $listPrice) {
            $quote = $this->pricing->quote($this->product(20_000_000, $listPrice));

            $this->assertSame(20_000_000, $quote->price);
            $this->assertNull($quote->listPrice);
            $this->assertNull($quote->discountPercent);
            $this->assertFalse($quote->hasDiscount());
        }
    }

    public function test_price_on_request_has_no_price_and_no_discount(): void
    {
        $product = $this->product(450_000_000, 500_000_000, ['price_on_request' => true]);
        $this->flash($product, 400_000_000);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'price' => 1_000_000]);

        foreach ([$this->pricing->quote($product), $this->pricing->quote($product, $variant)] as $quote) {
            $this->assertTrue($quote->onRequest);
            $this->assertSame(0, $quote->price);
            $this->assertNull($quote->listPrice);
            $this->assertNull($quote->discountPercent);
            $this->assertFalse($quote->isFlashSale);
            $this->assertFalse($quote->hasDiscount());
        }
    }

    public function test_variant_price_replaces_the_product_price(): void
    {
        $product = $this->product(20_000_000, 25_000_000);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'price' => 22_000_000, 'list_price' => 27_500_000]);
        $plain = ProductVariant::factory()->create(['product_id' => $product->id, 'price' => 23_000_000, 'list_price' => null]);

        $quote = $this->pricing->quote($product, $variant);
        $this->assertSame(22_000_000, $quote->price);
        $this->assertSame(27_500_000, $quote->listPrice);
        $this->assertSame(20, $quote->discountPercent);

        // The product's list price is not borrowed by a variant without one.
        $quote = $this->pricing->quote($product, $plain);
        $this->assertSame(23_000_000, $quote->price);
        $this->assertNull($quote->listPrice);
    }

    public function test_running_flash_sale_price_wins_when_lower(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $sale = FlashSale::factory()->create(['starts_at' => '2026-03-10 00:00:00', 'ends_at' => '2026-03-12 22:00:00']);

        $product = $this->product(20_000_000, 25_000_000);
        $this->flash($product, 17_500_000, ['quantity_limit' => 10, 'sold_count' => 4], $sale);

        $quote = $this->pricing->quote($product->fresh());

        $this->assertTrue($quote->isFlashSale);
        $this->assertSame(17_500_000, $quote->price);
        $this->assertSame(25_000_000, $quote->listPrice);
        $this->assertSame(30, $quote->discountPercent);
        $this->assertSame('2026-03-12 22:00:00', $quote->flashEndsAt->format('Y-m-d H:i:s'));
        $this->assertSame(6, $quote->flashRemaining);
        $this->assertSame(7_500_000, $quote->saving());
    }

    public function test_flash_sale_uses_the_regular_price_as_list_price_when_there_is_none(): void
    {
        $product = $this->product(20_000_000);
        $this->flash($product, 18_000_000);

        $quote = $this->pricing->quote($product);
        $this->assertSame(18_000_000, $quote->price);
        $this->assertSame(20_000_000, $quote->listPrice);
        $this->assertSame(10, $quote->discountPercent);
        $this->assertNull($quote->flashRemaining);

        // A stale list price below the regular price is replaced by the regular price.
        $other = $this->product(20_000_000, 19_000_000);
        $this->flash($other, 18_000_000);
        $this->assertSame(20_000_000, $this->pricing->quote($other)->listPrice);
    }

    public function test_flash_price_that_is_not_lower_is_ignored(): void
    {
        foreach ([20_000_000, 21_000_000, 0] as $salePrice) {
            $product = $this->product(20_000_000, 25_000_000);
            $this->flash($product, $salePrice);

            $quote = $this->pricing->quote($product);
            $this->assertFalse($quote->isFlashSale, "sale price {$salePrice}");
            $this->assertSame(20_000_000, $quote->price);
            $this->assertSame(25_000_000, $quote->listPrice);
            $this->assertNull($quote->flashEndsAt);
        }
    }

    public function test_flash_sales_that_are_not_running_or_sold_out_do_not_apply(): void
    {
        $cases = [
            'upcoming' => fn (Product $p) => $this->flash($p, 15_000_000, [], FlashSale::factory()->upcoming()->create()),
            'ended' => fn (Product $p) => $this->flash($p, 15_000_000, [], FlashSale::factory()->ended()->create()),
            'inactive' => fn (Product $p) => $this->flash($p, 15_000_000, [], FlashSale::factory()->inactive()->create()),
            'sold out' => fn (Product $p) => $this->flash($p, 15_000_000, ['quantity_limit' => 5, 'sold_count' => 5]),
        ];

        foreach ($cases as $name => $make) {
            $product = $this->product(20_000_000);
            $make($product);

            $quote = $this->pricing->quote($product);
            $this->assertFalse($quote->isFlashSale, $name);
            $this->assertSame(20_000_000, $quote->price, $name);
        }
    }

    public function test_a_flash_item_loaded_before_the_sale_ended_is_checked_again(): void
    {
        $product = $this->product(20_000_000);
        $this->flash($product, 15_000_000);
        $product->load('activeFlashSaleItem.flashSale');

        $this->assertTrue($this->pricing->quote($product)->isFlashSale);

        $this->travel(3)->days();
        $this->assertFalse($this->pricing->quote($product)->isFlashSale);
        $this->assertSame(20_000_000, $this->pricing->quote($product)->price);
    }

    public function test_flash_price_also_applies_to_a_variant_when_lower(): void
    {
        $product = $this->product(20_000_000);
        $this->flash($product, 18_000_000);
        $dearer = ProductVariant::factory()->create(['product_id' => $product->id, 'price' => 22_000_000, 'list_price' => 24_000_000]);
        $cheaper = ProductVariant::factory()->create(['product_id' => $product->id, 'price' => 17_000_000, 'list_price' => null]);

        $quote = $this->pricing->quote($product, $dearer);
        $this->assertTrue($quote->isFlashSale);
        $this->assertSame(18_000_000, $quote->price);
        $this->assertSame(24_000_000, $quote->listPrice);
        $this->assertSame(25, $quote->discountPercent);

        $quote = $this->pricing->quote($product, $cheaper);
        $this->assertFalse($quote->isFlashSale);
        $this->assertSame(17_000_000, $quote->price);
    }

    public function test_listing_loaded_with_card_data_is_quoted_without_queries(): void
    {
        $products = Product::factory()->count(4)->create(['price' => 10_000_000]);
        $this->flash($products[0], 8_000_000);
        $this->flash($products[1], 9_000_000, ['quantity_limit' => 3, 'sold_count' => 1]);

        $listing = Product::query()->withCardData()->orderBy('id')->get();

        DB::enableQueryLog();
        $prices = $listing->map(fn (Product $product): int => $this->pricing->quote($product)->price)->all();

        $this->assertCount(0, DB::getQueryLog());
        $this->assertSame([8_000_000, 9_000_000, 10_000_000, 10_000_000], $prices);
    }

    public function test_an_unloaded_product_is_resolved_with_a_single_eager_load(): void
    {
        $product = $this->product(10_000_000);
        $this->flash($product, 8_000_000);
        $product = Product::findOrFail($product->id);

        DB::enableQueryLog();
        $this->assertSame(8_000_000, $this->pricing->quote($product)->price);
        $this->assertSame(8_000_000, $this->pricing->quote($product)->price);
        // activeFlashSaleItem + its flashSale, once.
        $this->assertCount(2, DB::getQueryLog());
    }

    public function test_an_unsaved_product_can_be_quoted(): void
    {
        $quote = $this->pricing->quote(new Product(['price' => 5_000_000, 'list_price' => 6_000_000]));

        $this->assertSame(5_000_000, $quote->price);
        $this->assertSame(16, $quote->discountPercent);
    }

    public function test_quote_dto_helpers(): void
    {
        $quote = new PriceQuote(price: 800_000, listPrice: 1_000_000, discountPercent: 20);

        $this->assertSame(200_000, $quote->saving());
        $this->assertTrue($quote->hasDiscount());
        $this->assertSame([
            'price' => 800_000,
            'list_price' => 1_000_000,
            'discount_percent' => 20,
            'saving' => 200_000,
            'is_flash_sale' => false,
            'flash_ends_at' => null,
            'flash_remaining' => null,
            'on_request' => false,
        ], $quote->toArray());

        $this->assertTrue(PriceQuote::onRequest()->onRequest);
        $this->assertSame(0, Pricing::discountPercent(100, 100));
        $this->assertSame(0, Pricing::discountPercent(120, 100));
        $this->assertSame(0, Pricing::discountPercent(100, 0));
        $this->assertSame(100, Pricing::discountPercent(0, 100));
    }
}
