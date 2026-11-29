<?php

namespace Tests\Feature\Seo;

use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Models\RentalPlan;
use App\Models\Store;
use App\Services\Catalog\Pricing;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;

/**
 * Google rich-result requirements of the JSON-LD builders: sale offers with
 * shipping and return policy, Article, LocalBusiness, BreadcrumbList, FAQPage;
 * and the guarantee that the output is deterministic.
 */
class SchemaRichResultsTest extends SeoTestCase
{
    private function saleNode(array $category = [], array $product = []): array
    {
        $category = Category::factory()->create(['slug' => 'ghe-massage', 'rental_slug' => null, ...$category]);
        $model = Product::factory()->create(['category_id' => $category->id, 'price' => 27_990_000, ...$product]);
        $model = Product::query()->with(['images', 'brand', 'category.parent', 'approvedReviews'])->findOrFail($model->id);

        return Schema::product($model, (new Pricing)->quote($model));
    }

    public function test_sale_offer_has_price_availability_seller_shipping_and_return_policy(): void
    {
        $offer = $this->saleNode()['offers'];

        $this->assertSame('Offer', $offer['@type']);
        $this->assertSame('27990000', $offer['price']);
        $this->assertSame('VND', $offer['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $offer['availability']);
        $this->assertSame(['@id' => 'https://shop.test/#organization'], $offer['seller']);

        $this->assertSame([
            '@type' => 'OfferShippingDetails',
            'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => 0, 'currency' => 'VND'],
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'VN'],
            'deliveryTime' => [
                '@type' => 'ShippingDeliveryTime',
                'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => 2, 'unitCode' => 'DAY'],
                'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 5, 'unitCode' => 'DAY'],
            ],
        ], $offer['shippingDetails']);

        $this->assertSame([
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'VN',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => 15,
            'returnMethod' => 'https://schema.org/ReturnByMail',
            'returnFees' => 'https://schema.org/FreeReturn',
            'refundType' => 'https://schema.org/ExchangeRefund',
        ], $offer['hasMerchantReturnPolicy']);
    }

    public function test_policy_values_come_from_settings(): void
    {
        Settings::set('policy.return_days', 30);
        Settings::set('schema.return_method', 'in_store');
        Settings::set('schema.return_fees', 'customer_pays');
        Settings::set('schema.refund_type', 'full');
        Settings::set('schema.transit_days_min', 2);
        Settings::set('schema.transit_days_max', 7);

        $offer = $this->saleNode()['offers'];

        $this->assertSame(30, $offer['hasMerchantReturnPolicy']['merchantReturnDays']);
        $this->assertSame('https://schema.org/ReturnInStore', $offer['hasMerchantReturnPolicy']['returnMethod']);
        $this->assertSame('https://schema.org/ReturnShippingFees', $offer['hasMerchantReturnPolicy']['returnFees']);
        $this->assertSame('https://schema.org/FullRefund', $offer['hasMerchantReturnPolicy']['refundType']);
        $this->assertSame(2, $offer['shippingDetails']['deliveryTime']['transitTime']['minValue']);
        $this->assertSame(7, $offer['shippingDetails']['deliveryTime']['transitTime']['maxValue']);
    }

    public function test_unknown_setting_values_fall_back_to_the_defaults(): void
    {
        Settings::set('schema.return_method', 'carrier-pigeon');
        Settings::set('schema.handling_days_min', 5);
        Settings::set('schema.handling_days_max', 1);

        $offer = $this->saleNode()['offers'];

        $this->assertSame('https://schema.org/ReturnByMail', $offer['hasMerchantReturnPolicy']['returnMethod']);
        $this->assertSame(['@type' => 'QuantitativeValue', 'minValue' => 5, 'maxValue' => 5, 'unitCode' => 'DAY'], $offer['shippingDetails']['deliveryTime']['handlingTime']);
    }

    public function test_returns_not_permitted_when_return_days_is_zero(): void
    {
        Settings::set('policy.return_days', 0);

        $policy = $this->saleNode()['offers']['hasMerchantReturnPolicy'];

        $this->assertSame('https://schema.org/MerchantReturnNotPermitted', $policy['returnPolicyCategory']);
        $this->assertArrayNotHasKey('merchantReturnDays', $policy);
    }

    public function test_shipping_details_follow_the_shipping_rules(): void
    {
        $this->assertArrayNotHasKey('shippingDetails', $this->saleNode(['free_shipping' => false, 'slug' => 'a'])['offers']);

        Settings::set('shipping.flat_fee', 300_000);
        $paid = $this->saleNode(['free_shipping' => false, 'slug' => 'b'])['offers']['shippingDetails'];
        $this->assertSame(300_000, $paid['shippingRate']['value']);

        Settings::set('shipping.free_threshold', 10_000_000);
        $this->assertArrayNotHasKey('shippingDetails', $this->saleNode(['free_shipping' => false, 'slug' => 'c'])['offers']);

        Settings::set('policy.free_shipping', false);
        $this->assertArrayNotHasKey('shippingDetails', $this->saleNode(['free_shipping' => true, 'slug' => 'd'])['offers']);
    }

    public function test_no_offer_and_no_fake_rating_without_a_price_or_reviews(): void
    {
        $onRequest = $this->saleNode(['slug' => 'x'], ['price' => 0, 'price_on_request' => true, 'rating_count' => 12, 'rating_avg' => 4.8]);

        $this->assertArrayNotHasKey('offers', $onRequest);
        $this->assertArrayNotHasKey('aggregateRating', $onRequest);
        $this->assertArrayNotHasKey('review', $onRequest);

        $node = $this->saleNode(['slug' => 'y'], ['rating_count' => 5, 'rating_avg' => 4.5]);
        $this->assertArrayNotHasKey('aggregateRating', $node, 'counters alone never make a rating');
    }

    public function test_rental_offers_have_no_sale_policy_fields(): void
    {
        $category = Category::factory()->withRental()->create(['slug' => 'xe-nang', 'rental_slug' => 'thue-xe-nang']);
        $product = Product::factory()->create(['category_id' => $category->id, 'allows_rental' => true]);
        RentalPlan::factory()->monthly()->for($product)->create();

        $node = Schema::rentalService(Product::query()->with(['images', 'brand', 'category.parent', 'activeRentalPlans'])->findOrFail($product->id));

        $this->assertSame('https://schema.org/InStock', $node['offers'][0]['availability']);
        $this->assertSame('VND', $node['offers'][0]['priceCurrency']);
        $this->assertArrayNotHasKey('hasMerchantReturnPolicy', $node['offers'][0]);
        $this->assertArrayNotHasKey('shippingDetails', $node['offers'][0]);
    }

    public function test_article_meets_google_requirements(): void
    {
        Settings::set('site.logo_path', 'brand/logo.png');
        $post = Post::factory()->published()->create([
            'title' => str_repeat('Tiêu đề bài viết rất dài ', 10), 'author_name' => 'Minh Anh', 'image_path' => 'posts/a.jpg',
        ]);

        $node = Schema::article($post);

        $this->assertLessThanOrEqual(110, mb_strlen($node['headline']));
        $this->assertSame('https://shop.test/img/1320/posts/a.jpg', $node['image']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $node['datePublished']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $node['dateModified']);
        $this->assertSame(['@type' => 'Person', 'name' => 'Minh Anh'], $node['author']);
        $this->assertSame('Organization', $node['publisher']['@type']);
        $this->assertSame('Toshiko', $node['publisher']['name']);
        $this->assertSame(['@type' => 'ImageObject', 'url' => 'https://shop.test/storage/brand/logo.png'], $node['publisher']['logo']);
    }

    public function test_article_without_own_image_uses_the_site_image(): void
    {
        Settings::set('site.og_image_path', 'brand/og.jpg');

        $node = Schema::article(Post::factory()->published()->create(['image_path' => null]));

        $this->assertSame('https://shop.test/img/1320/brand/og.jpg', $node['image']);
    }

    public function test_local_business_has_address_geo_hours_and_phone(): void
    {
        $store = Store::factory()->create([
            'province_code' => 'ho-chi-minh', 'address' => '10 Lê Lợi', 'phone' => '0916 150 000', 'opening_hours' => '08:00 – 21:30',
            'latitude' => 10.7769, 'longitude' => 106.7009, 'image_path' => null,
        ]);

        $node = Schema::localBusiness($store);

        $this->assertSame('+84916150000', $node['telephone']);
        $this->assertSame('10 Lê Lợi', $node['address']['streetAddress']);
        $this->assertSame('VN', $node['address']['addressCountry']);
        $this->assertNotEmpty($node['address']['addressLocality']);
        $this->assertSame(['@type' => 'GeoCoordinates', 'latitude' => 10.7769, 'longitude' => 106.7009], $node['geo']);
        $this->assertSame('08:00', $node['openingHoursSpecification']['opens']);
        $this->assertSame('21:30', $node['openingHoursSpecification']['closes']);
        $this->assertCount(7, $node['openingHoursSpecification']['dayOfWeek']);
    }

    public function test_breadcrumb_items_are_absolute_urls_and_faq_is_well_formed(): void
    {
        $node = Schema::breadcrumb([['Trang chủ', '/'], ['Ghế massage', '/ghe-massage'], ['Ghế T90', null]]);

        $this->assertSame('https://shop.test/', $node['itemListElement'][0]['item']);
        $this->assertSame('https://shop.test/ghe-massage', $node['itemListElement'][1]['item']);
        $this->assertArrayNotHasKey('item', $node['itemListElement'][2]);
        $this->assertSame([1, 2, 3], array_column($node['itemListElement'], 'position'));

        $faq = Schema::faq([['Bảo hành bao lâu?', '<p>Bảo hành <b>6 năm</b>.</p>'], ['', 'Thiếu câu hỏi'], ['Trống?', '']]);

        $this->assertCount(1, $faq['mainEntity']);
        $this->assertSame('Bảo hành 6 năm.', $faq['mainEntity'][0]['acceptedAnswer']['text']);
        $this->assertSame([], Schema::faq([]));
    }

    public function test_json_ld_output_is_deterministic(): void
    {
        $category = Category::factory()->create(['slug' => 'ghe-massage', 'rental_slug' => null]);
        $product = Product::factory()->withImages(3)->create(['category_id' => $category->id]);
        $post = Post::factory()->published()->create();
        $store = Store::factory()->create();

        $build = function () use ($product, $post, $store): string {
            $model = Product::query()->with(['images', 'brand', 'category.parent', 'approvedReviews'])->findOrFail($product->id);

            return SeoData::make('x')->schema(
                Schema::breadcrumb([['Trang chủ', '/'], [$model->name, $model->url]]),
                Schema::product($model, (new Pricing)->quote($model)),
                Schema::article($post),
                Schema::localBusiness($store),
                Schema::faq([['Q?', 'A.']]),
            )->toJsonLd();
        };

        $first = $build();

        $this->assertSame($first, $build());
        $this->assertJson($first);
        $this->assertStringNotContainsString('</script', $first);
    }
}
