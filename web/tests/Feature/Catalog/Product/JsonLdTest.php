<?php

namespace Tests\Feature\Catalog\Product;

use App\Enums\StockStatus;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Models\Review;

class JsonLdTest extends ProductPageTestCase
{
    public function test_the_sale_page_has_product_breadcrumb_and_faq_nodes(): void
    {
        $this->fullProduct($this->healthRoot());

        $graph = $this->jsonLd($this->get('/ghe-massage/ghe-massage-toshiko-t90'));

        $product = $this->nodes($graph, 'Product')[0];
        $this->assertSame('Ghế massage Toshiko T90', $product['name']);
        $this->assertSame(url('/ghe-massage/ghe-massage-toshiko-t90'), $product['url'] ?? $product['offers']['url']);
        $this->assertSame('27990000', $product['offers']['price']);
        $this->assertSame('VND', $product['offers']['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $product['offers']['availability']);
        $this->assertArrayNotHasKey('aggregateRating', $product);
        $this->assertArrayNotHasKey('review', $product);
        $this->assertCount(4, (array) $product['image']);

        $breadcrumb = $this->nodes($graph, 'BreadcrumbList')[0];
        $this->assertSame(['Trang chủ', 'Ghế massage', 'Ghế massage Toshiko T90'], array_column($breadcrumb['itemListElement'], 'name'));

        $faq = $this->nodes($graph, 'FAQPage')[0];
        $this->assertSame('Ghế bảo hành bao lâu?', $faq['mainEntity'][0]['name']);
    }

    public function test_out_of_stock_availability_and_flash_sale_price(): void
    {
        $product = $this->fullProduct($this->healthRoot(), ['stock_status' => StockStatus::OutOfStock]);
        $sale = FlashSale::factory()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addDay()]);
        FlashSaleItem::factory()->create(['flash_sale_id' => $sale->getKey(), 'product_id' => $product->getKey(), 'sale_price' => 24_990_000]);

        $offer = $this->nodes($this->jsonLd($this->get($product->url)), 'Product')[0]['offers'];

        $this->assertSame('24990000', $offer['price']);
        $this->assertSame('https://schema.org/OutOfStock', $offer['availability']);
        $this->assertSame($sale->ends_at->toDateString(), $offer['priceValidUntil']);
    }

    public function test_aggregate_rating_appears_only_with_approved_reviews(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        Review::factory()->rating(1)->create(['product_id' => $product->getKey()]);

        $node = $this->nodes($this->jsonLd($this->get($product->url)), 'Product')[0];
        $this->assertArrayNotHasKey('aggregateRating', $node, 'An unapproved review never yields a rating.');

        Review::factory()->approved()->rating(5)->create(['product_id' => $product->getKey()]);
        Review::factory()->approved()->rating(4)->create(['product_id' => $product->getKey()]);

        $node = $this->nodes($this->jsonLd($this->get($product->url)), 'Product')[0];
        $this->assertSame(4.5, (float) $node['aggregateRating']['ratingValue']);
        $this->assertSame(2, $node['aggregateRating']['reviewCount']);
        $this->assertCount(2, $node['review']);
    }

    public function test_price_on_request_has_no_offer(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $product = Product::factory()->onRequest()->create(['category_id' => $root->getKey(), 'slug' => 'xe-nang-bao-gia']);

        $node = $this->nodes($this->jsonLd($this->get($product->url)), 'Product')[0];

        $this->assertArrayNotHasKey('offers', $node);
        $this->assertArrayNotHasKey('aggregateRating', $node);
    }

    public function test_the_rental_page_has_a_rental_service_node_with_one_offer_per_plan(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $product = $this->rentableProduct($root);

        $graph = $this->jsonLd($this->get($product->rental_url));
        $node = $this->nodes($graph, 'Product')[0];

        $this->assertStringEndsWith('#rental', $node['@id']);
        $this->assertCount(2, $node['offers']);
        $this->assertSame(['MON', 'DAY'], array_map(static fn (array $offer): string => $offer['priceSpecification']['unitCode'], $node['offers']));
        $this->assertSame(['Trang chủ', 'Thuê xe nâng điện', 'Cho thuê xe nâng điện ngồi lái 1,5 tấn'], array_column($this->nodes($graph, 'BreadcrumbList')[0]['itemListElement'], 'name'));
    }
}
