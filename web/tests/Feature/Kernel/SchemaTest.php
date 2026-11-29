<?php

namespace Tests\Feature\Kernel;

use App\Enums\RentalUnit;
use App\Enums\StockStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\RentalPlan;
use App\Models\Review;
use App\Models\Store;
use App\Services\Catalog\PriceQuote;
use App\Services\Catalog\Pricing;
use App\Support\Seo\Schema;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://shop.test']);
    }

    private function product(array $attributes = [], ?Category $category = null): Product
    {
        $category ??= Category::query()->where('slug', 'ghe-massage')->first()
            ?? Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);

        return Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Ghế massage Toshiko T90',
            'slug' => 'ghe-massage-toshiko-t90',
            'sku' => 'GMST90BRN',
            'model' => 'T90',
            'short_description' => '<p>Ghế massage trị liệu <strong>4D</strong>, bảo hành 20 năm.</p>',
            'price' => 27_990_000,
            'list_price' => 35_000_000,
            ...$attributes,
        ]);
    }

    private function assertNoContext(array $node): void
    {
        array_walk_recursive($node, function (mixed $value, mixed $key): void {
            $this->assertNotSame('@context', $key);
        });
    }

    public function test_organization(): void
    {
        $node = Schema::organization();

        $this->assertSame('Organization', $node['@type']);
        $this->assertSame('https://shop.test/#organization', $node['@id']);
        $this->assertSame('Toshiko', $node['name']);
        $this->assertSame('CÔNG TY TNHH ĐẦU TƯ VÀ THƯƠNG MẠI DỊCH VỤ NHÂN HÒA', $node['legalName']);
        $this->assertSame('https://shop.test/', $node['url']);
        $this->assertSame('0111271439', $node['taxID']);
        $this->assertSame('2014', $node['foundingDate']);
        $this->assertSame('745-747 Quang Trung, phường Kiến Hưng, Hà Nội', $node['address']['streetAddress']);
        $this->assertSame('VN', $node['address']['addressCountry']);
        $this->assertSame(['+84981580000', '+84916150000'], array_column($node['contactPoint'], 'telephone'));
        $this->assertSame(['sales', 'customer support'], array_column($node['contactPoint'], 'contactType'));
        $this->assertContains('https://www.facebook.com/vn.toshiko/', $node['sameAs']);
        $this->assertArrayNotHasKey('logo', $node);
        $this->assertArrayNotHasKey('email', $node);
        $this->assertNoContext($node);

        Settings::set('site.logo_path', 'brand/logo.svg');
        Settings::set('site.hotline_warranty', 'không có');
        $node = Schema::organization();
        $this->assertSame('https://shop.test/storage/brand/logo.svg', $node['logo']);
        $this->assertCount(1, $node['contactPoint']);
    }

    public function test_website_has_a_search_action(): void
    {
        $node = Schema::website();

        $this->assertSame('WebSite', $node['@type']);
        $this->assertSame('https://shop.test/#website', $node['@id']);
        $this->assertSame(['@id' => 'https://shop.test/#organization'], $node['publisher']);
        $this->assertSame('SearchAction', $node['potentialAction']['@type']);
        $this->assertSame('https://shop.test/search?q={search_term_string}', $node['potentialAction']['target']['urlTemplate']);
        $this->assertSame('required name=search_term_string', $node['potentialAction']['query-input']);
    }

    public function test_breadcrumb(): void
    {
        $node = Schema::breadcrumb([
            ['Trang chủ', '/'],
            ['name' => 'Ghế massage', 'url' => '/ghe-massage'],
            ['Ghế massage Toshiko T90', null],
            ['', '/bo-qua'],
        ]);

        $this->assertSame('BreadcrumbList', $node['@type']);
        $this->assertSame([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Trang chủ', 'item' => 'https://shop.test/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Ghế massage', 'item' => 'https://shop.test/ghe-massage'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => 'Ghế massage Toshiko T90'],
        ], $node['itemListElement']);

        $this->assertSame([], Schema::breadcrumb([]));
    }

    public function test_product_with_offer(): void
    {
        $brand = Brand::factory()->create(['name' => 'Toshiko']);
        $product = $this->product(['brand_id' => $brand->id]);
        ProductImage::factory()->create(['product_id' => $product->id, 'path' => 'products/t90/2.jpg', 'sort_order' => 2]);
        ProductImage::factory()->create(['product_id' => $product->id, 'path' => 'https://cdn.test/t90.jpg', 'sort_order' => 1, 'is_primary' => true]);
        ProductImage::factory()->create(['product_id' => $product->id, 'path' => '/images/demo/t90.webp', 'sort_order' => 3]);

        $product = Product::with(['images', 'brand', 'category.parent', 'approvedReviews'])->findOrFail($product->id);
        $node = Schema::product($product, (new Pricing)->quote($product));

        $this->assertSame('Product', $node['@type']);
        $this->assertSame('https://shop.test/ghe-massage/ghe-massage-toshiko-t90#product', $node['@id']);
        $this->assertSame('https://shop.test/ghe-massage/ghe-massage-toshiko-t90', $node['url']);
        $this->assertSame('Ghế massage Toshiko T90', $node['name']);
        $this->assertSame('GMST90BRN', $node['sku']);
        $this->assertSame('T90', $node['mpn']);
        $this->assertSame('T90', $node['model']);
        $this->assertSame(['@type' => 'Brand', 'name' => 'Toshiko'], $node['brand']);
        $this->assertSame('Ghế massage', $node['category']);
        $this->assertSame('Ghế massage trị liệu 4D, bảo hành 20 năm.', $node['description']);
        $this->assertSame([
            'https://cdn.test/t90.jpg',
            'https://shop.test/img/1320/products/t90/2.jpg',
            'https://shop.test/images/demo/t90.webp',
        ], $node['image']);

        $this->assertSame([
            '@type' => 'Offer',
            'url' => 'https://shop.test/ghe-massage/ghe-massage-toshiko-t90',
            'priceCurrency' => 'VND',
            'price' => '27990000',
            'availability' => 'https://schema.org/InStock',
            'itemCondition' => 'https://schema.org/NewCondition',
            'seller' => ['@id' => 'https://shop.test/#organization'],
        ], array_diff_key($node['offers'], array_flip(['shippingDetails', 'hasMerchantReturnPolicy'])));
        // Shipping and return policy are covered by tests/Feature/Seo/SchemaRichResultsTest.

        $this->assertArrayNotHasKey('aggregateRating', $node);
        $this->assertArrayNotHasKey('review', $node);
        $this->assertNoContext($node);

        // Deterministic: same input, same bytes.
        $this->assertSame(json_encode($node), json_encode(Schema::product($product, (new Pricing)->quote($product))));
    }

    public function test_product_in_a_child_category_and_without_optional_data(): void
    {
        $root = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);
        $child = Category::factory()->childOf($root)->create(['name' => 'Ghế massage cao cấp', 'slug' => 'cao-cap']);
        $product = $this->product(['sku' => null, 'model' => null, 'short_description' => null, 'description' => null, 'meta_description' => null, 'brand_id' => null], $child);

        $node = Schema::product($product, (new Pricing)->quote($product));

        $this->assertSame('https://shop.test/ghe-massage/ghe-massage-toshiko-t90', $node['url']);
        $this->assertSame('Ghế massage > Ghế massage cao cấp', $node['category']);

        foreach (['sku', 'mpn', 'model', 'brand', 'description', 'image'] as $key) {
            $this->assertArrayNotHasKey($key, $node, $key);
        }
    }

    public function test_product_availability_follows_the_stock_status(): void
    {
        $expected = [
            StockStatus::InStock->value => 'https://schema.org/InStock',
            StockStatus::OutOfStock->value => 'https://schema.org/OutOfStock',
            StockStatus::Preorder->value => 'https://schema.org/PreOrder',
            StockStatus::Contact->value => 'https://schema.org/LimitedAvailability',
        ];

        $category = Category::factory()->create();

        foreach ($expected as $status => $availability) {
            $product = $this->product(['stock_status' => $status, 'slug' => 'p-'.$status, 'sku' => 'S-'.$status], $category);

            $this->assertSame($availability, Schema::product($product, (new Pricing)->quote($product))['offers']['availability']);
        }
    }

    public function test_flash_sale_offer_has_a_price_valid_until(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $product = $this->product();
        FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->create(['starts_at' => '2026-03-09 00:00:00', 'ends_at' => '2026-03-12 22:00:00'])->id,
            'product_id' => $product->id,
            'sale_price' => 24_990_000,
        ]);

        $node = Schema::product($product, (new Pricing)->quote($product));

        $this->assertSame('24990000', $node['offers']['price']);
        $this->assertSame('2026-03-12', $node['offers']['priceValidUntil']);
    }

    public function test_price_on_request_products_have_no_offer_and_no_price(): void
    {
        $product = $this->product(['price_on_request' => true, 'price' => 450_000_000]);
        $node = Schema::product($product, (new Pricing)->quote($product));

        $this->assertSame('Product', $node['@type']);
        $this->assertArrayNotHasKey('offers', $node);
        $this->assertStringNotContainsString('450000000', json_encode($node));
        $this->assertStringNotContainsString('"price"', json_encode($node));

        // Also when the quote alone says so, when the product is rental-only, or the price is zero.
        $this->assertArrayNotHasKey('offers', Schema::product($this->product(['slug' => 'a', 'sku' => 'A']), PriceQuote::onRequest()));
        $rentalOnly = $this->product(['slug' => 'b', 'sku' => 'B', 'allows_sale' => false]);
        $this->assertArrayNotHasKey('offers', Schema::product($rentalOnly, (new Pricing)->quote($rentalOnly)));
        $free = $this->product(['slug' => 'c', 'sku' => 'C', 'price' => 0, 'list_price' => null]);
        $this->assertArrayNotHasKey('offers', Schema::product($free, (new Pricing)->quote($free)));
    }

    public function test_rating_and_reviews_come_only_from_loaded_approved_reviews(): void
    {
        $product = $this->product();
        $this->travelTo('2026-02-01 10:00:00');

        foreach ([5, 5, 4, 5, 4, 5, 3] as $i => $stars) {
            $this->travel(1)->days();
            Review::factory()->approved()->rating($stars)->create([
                'product_id' => $product->id,
                'author_name' => 'Khách '.($i + 1),
                'content' => 'Đánh giá <b>số</b> '.($i + 1),
            ]);
        }

        Review::factory()->rating(1)->create(['product_id' => $product->id, 'author_name' => 'Chưa duyệt', 'content' => 'Ẩn']);
        $product->refreshRating();
        $quote = (new Pricing)->quote($product);

        // 1. rating_count > 0 but reviews not loaded: nothing is claimed.
        $unloaded = Product::findOrFail($product->id);
        $this->assertSame(7, $unloaded->rating_count);
        $node = Schema::product($unloaded, $quote);
        $this->assertArrayNotHasKey('aggregateRating', $node);
        $this->assertArrayNotHasKey('review', $node);
        $this->assertFalse($unloaded->relationLoaded('approvedReviews'));

        // 2. Loaded: real aggregate, at most 5 newest approved reviews.
        $loaded = Product::with('approvedReviews')->findOrFail($product->id);
        $node = Schema::product($loaded, $quote);

        $this->assertSame([
            '@type' => 'AggregateRating',
            'ratingValue' => 4.4,
            'reviewCount' => 7,
            'bestRating' => 5,
            'worstRating' => 1,
        ], $node['aggregateRating']);
        $this->assertCount(5, $node['review']);
        $this->assertSame(['Khách 7', 'Khách 6', 'Khách 5', 'Khách 4', 'Khách 3'], array_column(array_column($node['review'], 'author'), 'name'));
        $this->assertSame([
            '@type' => 'Review',
            'author' => ['@type' => 'Person', 'name' => 'Khách 7'],
            'reviewRating' => ['@type' => 'Rating', 'ratingValue' => 3, 'bestRating' => 5, 'worstRating' => 1],
            'reviewBody' => 'Đánh giá số 7',
            'datePublished' => '2026-02-08',
        ], $node['review'][0]);
        $this->assertStringNotContainsString('Chưa duyệt', json_encode($node, JSON_UNESCAPED_UNICODE));
    }

    public function test_no_rating_is_invented_for_inconsistent_data(): void
    {
        // Counter says 54 reviews but there is no approved review row (e.g. imported counters).
        $product = $this->product(['rating_count' => 54, 'rating_avg' => 5.0]);
        $loaded = Product::with('approvedReviews')->findOrFail($product->id);
        $node = Schema::product($loaded, (new Pricing)->quote($loaded));
        $this->assertArrayNotHasKey('aggregateRating', $node);
        $this->assertArrayNotHasKey('review', $node);

        // Approved rows exist but the counter is zero.
        $other = $this->product(['slug' => 'x', 'sku' => 'X']);
        Review::factory()->approved()->create(['product_id' => $other->id]);
        Product::whereKey($other->id)->update(['rating_count' => 0, 'rating_avg' => 0]);
        $loaded = Product::with('approvedReviews')->findOrFail($other->id);
        $node = Schema::product($loaded, (new Pricing)->quote($loaded));
        $this->assertArrayNotHasKey('aggregateRating', $node);
        $this->assertArrayNotHasKey('review', $node);
    }

    public function test_rental_service_lists_one_lease_offer_per_active_plan(): void
    {
        $root = Category::factory()->create(['name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien']);
        $product = $this->product([
            'name' => 'Xe nâng điện 2 tấn', 'slug' => 'xe-nang-dien-2-tan', 'allows_rental' => true,
            'rental_summary' => 'Thuê xe nâng điện 2 tấn, bảo trì trọn gói.', 'stock_status' => 'in_stock',
        ], $root);

        RentalPlan::factory()->create(['product_id' => $product->id, 'name' => 'Thuê theo ngày', 'unit' => RentalUnit::Day, 'price_per_unit' => 900_000, 'min_duration' => 1, 'max_duration' => 30, 'sort_order' => 1]);
        RentalPlan::factory()->create(['product_id' => $product->id, 'name' => 'Thuê theo tuần', 'unit' => RentalUnit::Week, 'price_per_unit' => 5_000_000, 'min_duration' => 1, 'max_duration' => null, 'sort_order' => 2]);
        RentalPlan::factory()->create(['product_id' => $product->id, 'name' => 'Thuê theo tháng', 'unit' => RentalUnit::Month, 'price_per_unit' => 12_000_000, 'min_duration' => 3, 'max_duration' => 36, 'sort_order' => 3]);
        RentalPlan::factory()->inactive()->create(['product_id' => $product->id, 'name' => 'Ngừng áp dụng', 'sort_order' => 4]);

        $node = Schema::rentalService(Product::findOrFail($product->id));

        $this->assertSame('Product', $node['@type']);
        $this->assertSame('https://shop.test/thue-xe-nang-dien/xe-nang-dien-2-tan#rental', $node['@id']);
        $this->assertSame('https://shop.test/thue-xe-nang-dien/xe-nang-dien-2-tan', $node['url']);
        $this->assertSame('Thuê xe nâng điện 2 tấn, bảo trì trọn gói.', $node['description']);
        $this->assertCount(3, $node['offers']);
        $this->assertSame(['Thuê theo ngày', 'Thuê theo tuần', 'Thuê theo tháng'], array_column($node['offers'], 'name'));

        $month = $node['offers'][2];
        $this->assertSame('http://purl.org/goodrelations/v1#LeaseOut', $month['businessFunction']);
        $this->assertSame('VND', $month['priceCurrency']);
        $this->assertSame('12000000', $month['price']);
        $this->assertSame([
            '@type' => 'UnitPriceSpecification',
            'price' => '12000000',
            'priceCurrency' => 'VND',
            'unitCode' => 'MON',
            'unitText' => 'tháng',
            'referenceQuantity' => ['@type' => 'QuantitativeValue', 'value' => 1, 'unitCode' => 'MON'],
        ], $month['priceSpecification']);
        $this->assertSame(['@type' => 'QuantitativeValue', 'minValue' => 3, 'maxValue' => 36, 'unitCode' => 'MON'], $month['eligibleDuration']);
        $this->assertSame('https://schema.org/InStock', $month['availability']);

        $this->assertSame('DAY', $node['offers'][0]['priceSpecification']['unitCode']);
        $this->assertSame('ngày', $node['offers'][0]['priceSpecification']['unitText']);
        $this->assertSame('WEE', $node['offers'][1]['priceSpecification']['unitCode']);
        $this->assertSame('tuần', $node['offers'][1]['priceSpecification']['unitText']);
        $this->assertArrayNotHasKey('maxValue', $node['offers'][1]['eligibleDuration']);
        $this->assertArrayNotHasKey('aggregateRating', $node);
        $this->assertNoContext($node);
    }

    public function test_rental_service_is_empty_without_active_plans(): void
    {
        $notRentable = $this->product();
        RentalPlan::factory()->create(['product_id' => $notRentable->id]);
        $this->assertSame([], Schema::rentalService($notRentable));

        $noPlans = $this->product(['slug' => 'y', 'sku' => 'Y', 'allows_rental' => true]);
        RentalPlan::factory()->inactive()->create(['product_id' => $noPlans->id]);
        $this->assertSame([], Schema::rentalService($noPlans));
    }

    public function test_item_list(): void
    {
        $category = Category::factory()->create(['slug' => 'may-chay-bo']);
        Product::factory()->create(['category_id' => $category->id, 'name' => 'Máy A', 'slug' => 'may-a']);
        Product::factory()->create(['category_id' => $category->id, 'name' => 'Máy B', 'slug' => 'may-b']);

        $node = Schema::itemList(Product::query()->withCardData()->orderBy('id')->get(), 'Máy chạy bộ');

        $this->assertSame([
            '@type' => 'ItemList',
            'name' => 'Máy chạy bộ',
            'numberOfItems' => 2,
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'url' => 'https://shop.test/may-chay-bo/may-a', 'name' => 'Máy A'],
                ['@type' => 'ListItem', 'position' => 2, 'url' => 'https://shop.test/may-chay-bo/may-b', 'name' => 'Máy B'],
            ],
        ], $node);

        $this->assertSame([], Schema::itemList([], 'Trống'));
    }

    public function test_faq_accepts_pairs_keyed_arrays_and_models(): void
    {
        $product = $this->product();
        $model = $product->faqs()->create(['question' => 'Bảo hành bao lâu?', 'answer' => '<p>20 năm cho động cơ.</p>']);

        $node = Schema::faq([
            ['Có trả góp không?', 'Có, trả góp <b>0%</b>.'],
            ['q' => 'Giao hàng mất bao lâu?', 'a' => '1–3 ngày.'],
            ['question' => 'Có lắp đặt không?', 'answer' => 'Miễn phí lắp đặt.'],
            $model,
            ['Thiếu câu trả lời', ''],
            ['', 'Thiếu câu hỏi'],
            'rác',
        ]);

        $this->assertSame('FAQPage', $node['@type']);
        $this->assertCount(4, $node['mainEntity']);
        $this->assertSame([
            '@type' => 'Question',
            'name' => 'Có trả góp không?',
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Có, trả góp 0%.'],
        ], $node['mainEntity'][0]);
        $this->assertSame('20 năm cho động cơ.', $node['mainEntity'][3]['acceptedAnswer']['text']);

        $this->assertSame([], Schema::faq([]));
        $this->assertSame([], Schema::faq([['', '']]));
    }

    public function test_article(): void
    {
        $post = Post::factory()->create([
            'title' => 'Cách chọn ghế massage phù hợp',
            'slug' => 'cach-chon-ghe-massage',
            'excerpt' => 'Hướng dẫn chọn ghế massage theo nhu cầu.',
            'image_path' => 'posts/chon-ghe.jpg',
            'author_name' => 'Minh Anh',
            'is_published' => true,
            'published_at' => '2026-01-15 08:00:00',
        ]);

        $node = Schema::article($post);

        $this->assertSame('Article', $node['@type']);
        $this->assertSame('https://shop.test/tin-tuc/cach-chon-ghe-massage#article', $node['@id']);
        $this->assertSame('https://shop.test/tin-tuc/cach-chon-ghe-massage', $node['mainEntityOfPage']);
        $this->assertSame('Cách chọn ghế massage phù hợp', $node['headline']);
        $this->assertSame('Hướng dẫn chọn ghế massage theo nhu cầu.', $node['description']);
        $this->assertSame('https://shop.test/img/1320/posts/chon-ghe.jpg', $node['image']);
        $this->assertStringStartsWith('2026-01-15T08:00:00', $node['datePublished']);
        $this->assertSame(['@type' => 'Person', 'name' => 'Minh Anh'], $node['author']);
        $this->assertSame(['@type' => 'Organization', '@id' => 'https://shop.test/#organization', 'name' => 'Toshiko', 'url' => 'https://shop.test/'], $node['publisher']);

        $anonymous = Post::factory()->create(['author_name' => null, 'image_path' => null, 'title' => str_repeat('Tiêu đề rất dài ', 15)]);
        $node = Schema::article($anonymous);
        $this->assertSame(['@type' => 'Organization', 'name' => 'Toshiko', 'url' => 'https://shop.test/'], $node['author']);
        $this->assertArrayNotHasKey('image', $node);
        $this->assertLessThanOrEqual(110, mb_strlen($node['headline']));
    }

    public function test_local_business(): void
    {
        $store = Store::factory()->create([
            'name' => 'Toshiko Nguyễn Trãi',
            'slug' => 'toshiko-nguyen-trai',
            'province_code' => 'ha-noi',
            'address' => '123 Nguyễn Trãi, Thanh Xuân',
            'phone' => '0981 580 000',
            'opening_hours' => '08:00 – 22:00',
            'latitude' => 20.9935,
            'longitude' => 105.8106,
            'map_url' => 'https://maps.google.com/?q=1',
            'image_path' => null,
        ]);

        $node = Schema::localBusiness($store);

        $this->assertSame('Store', $node['@type']);
        $this->assertSame('https://shop.test/cua-hang/toshiko-nguyen-trai#store', $node['@id']);
        $this->assertSame('https://shop.test/cua-hang/toshiko-nguyen-trai', $node['url']);
        $this->assertSame('+84981580000', $node['telephone']);
        $this->assertSame([
            '@type' => 'PostalAddress',
            'streetAddress' => '123 Nguyễn Trãi, Thanh Xuân',
            'addressLocality' => 'Hà Nội',
            'addressRegion' => 'Hà Nội',
            'addressCountry' => 'VN',
        ], $node['address']);
        $this->assertSame(['@type' => 'GeoCoordinates', 'latitude' => 20.9935, 'longitude' => 105.8106], $node['geo']);
        $this->assertSame('08:00', $node['openingHoursSpecification']['opens']);
        $this->assertSame('22:00', $node['openingHoursSpecification']['closes']);
        $this->assertCount(7, $node['openingHoursSpecification']['dayOfWeek']);
        $this->assertSame('https://maps.google.com/?q=1', $node['hasMap']);
        $this->assertArrayNotHasKey('image', $node);

        $bare = Store::factory()->create(['latitude' => null, 'longitude' => null, 'opening_hours' => 'Cả tuần, nghỉ trưa', 'province_code' => null, 'map_url' => null]);
        $node = Schema::localBusiness($bare);
        $this->assertArrayNotHasKey('geo', $node);
        $this->assertArrayNotHasKey('openingHoursSpecification', $node);
        $this->assertArrayNotHasKey('addressRegion', $node['address']);
        $this->assertArrayNotHasKey('hasMap', $node);
    }

    public function test_collection_page(): void
    {
        $this->assertSame([
            '@type' => 'CollectionPage',
            '@id' => 'https://shop.test/ghe-massage#webpage',
            'url' => 'https://shop.test/ghe-massage',
            'name' => 'Ghế massage',
            'description' => 'Ghế massage chính hãng.',
            'inLanguage' => 'vi-VN',
            'isPartOf' => ['@id' => 'https://shop.test/#website'],
        ], Schema::collectionPage('Ghế massage', '/ghe-massage', '<p>Ghế massage chính hãng.</p>'));

        $this->assertArrayNotHasKey('description', Schema::collectionPage('Tin tức', '/tin-tuc'));
    }

    public function test_url_helper(): void
    {
        $this->assertSame('https://shop.test/a/b', Schema::url('/a/b'));
        $this->assertSame('https://shop.test/a', Schema::url('a'));
        $this->assertSame('https://shop.test/', Schema::url('/'));
        $this->assertSame('http://x.test/y', Schema::url('http://x.test/y'));
        $this->assertSame('https://cdn.test/y.jpg', Schema::url('//cdn.test/y.jpg'));

        config(['app.url' => 'https://shop.test/']);
        $this->assertSame('https://shop.test/a', Schema::url('/a'));
    }
}
