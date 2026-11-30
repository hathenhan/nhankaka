<?php

namespace Tests\Feature\Catalog\Product;

use App\Enums\StockStatus;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\InstallmentPlan;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\ProductVariant;
use App\Models\Review;
use Illuminate\Support\Facades\Cache;

class SalePageTest extends ProductPageTestCase
{
    public function test_a_normal_product_page_renders_everything_above_and_below_the_fold(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90');

        $response->assertOk();
        $html = (string) $response->getContent();

        $this->assertSame(1, substr_count($html, '<h1'), 'Exactly one h1.');
        $response->assertSee('Ghế massage Toshiko T90');
        $response->assertSee('27.990.000đ');
        $response->assertSee('39.990.000đ');
        $response->assertSee('-30%');
        $response->assertSee('Tặng xe đạp tập X9');
        $response->assertSee('Con lăn 4D');
        // Buy box: real form post per §12, plus the AJAX button.
        $response->assertSee('action="/gio-hang/them"', false);
        $response->assertSee('name="buy_now" value="1"', false);
        $response->assertSee('name="product_id" value="'.$product->getKey().'"', false);
        $response->assertSee('Mua ngay');
        $response->assertSee('Thêm vào giỏ');
        $response->assertSee('Yêu cầu tư vấn ngay');
        $response->assertSee('href="/cua-hang"', false);
        // Breadcrumb, tabs and sections.
        $response->assertSee('aria-label="Đường dẫn"', false);
        $response->assertSee('href="#thong-so"', false);
        $response->assertSee('Xem đầy đủ 12 thông số');
        $response->assertSee('Thông tin chung');
        $response->assertSee('Ghế bảo hành bao lâu?');
        $response->assertSee('Viết đánh giá');
        $response->assertSee('Hỏi và đáp');
        // Gallery: the first image is the LCP image, the others lazy; alt text from the image or the name.
        $this->assertMatchesRegularExpression('~<img[^>]+alt="Ghế massage T90 nhìn nghiêng"[^>]+loading="eager"[^>]+fetchpriority="high"~s', $html);
        $response->assertSee('alt="Ghế massage Toshiko T90 – ảnh 2"', false);
        $response->assertSee('Xem tất cả hình ảnh (4)');
        // No rating without reviews.
        $response->assertDontSee('đánh giá</span>', false);
        // Nothing visitor-specific and no lazy loading violations (strict mode would have thrown).
        $response->assertDontSee('Đánh giá của bạn đang chờ duyệt.', false);
    }

    public function test_seo_meta_is_built_from_the_product(): void
    {
        $this->fullProduct($this->healthRoot());

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90?utm_source=fb');

        $response->assertOk();
        $response->assertSee('<link rel="canonical" href="'.url('/ghe-massage/ghe-massage-toshiko-t90').'">', false);
        $response->assertSee('<meta property="og:type" content="product">', false);
        $response->assertSee('property="og:image"', false);
        $response->assertSee('<title>Ghế massage Toshiko T90', false);
        $response->assertSee('name="robots" content="index, follow', false);
    }

    public function test_meta_fields_override_the_defaults(): void
    {
        $this->fullProduct($this->healthRoot(), ['meta_title' => 'Tiêu đề riêng T90', 'meta_description' => 'Mô tả riêng cho T90.']);

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90');

        $response->assertSee('<title>Tiêu đề riêng T90', false);
        $response->assertSee('Mô tả riêng cho T90.', false);
    }

    public function test_a_product_under_a_child_category_has_the_child_in_its_breadcrumb(): void
    {
        $root = $this->healthRoot();
        $child = Category::factory()->childOf($root)->create(['name' => 'Ghế massage cao cấp', 'slug' => 'ghe-massage-cao-cap']);
        $this->fullProduct($child);

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90');

        $response->assertOk();
        $response->assertSeeInOrder(['Trang chủ', 'Ghế massage', 'Ghế massage cao cấp', 'Ghế massage Toshiko T90']);
        $response->assertSee('href="/ghe-massage/ghe-massage-cao-cap"', false);
    }

    public function test_variants_render_with_their_own_prices(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        ProductVariant::factory()->create(['product_id' => $product->getKey(), 'name' => 'Màu nâu', 'price' => 27_990_000, 'list_price' => 39_990_000, 'is_default' => true, 'sort_order' => 1]);
        $black = ProductVariant::factory()->create(['product_id' => $product->getKey(), 'name' => 'Màu đen', 'price' => 28_990_000, 'list_price' => null, 'sort_order' => 2]);
        ProductVariant::factory()->create(['product_id' => $product->getKey(), 'name' => 'Bản ẩn', 'price' => 1_000_000, 'is_active' => false]);

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90');

        $response->assertOk();
        $response->assertSee('Màu nâu');
        $response->assertSee('Màu đen');
        $response->assertSee('28.990.000đ');
        $response->assertDontSee('Bản ẩn');
        $this->assertMatchesRegularExpression('~name="variant_id"\s+value="'.$black->getKey().'"~', (string) $response->getContent());
        // The default variant is preselected and its price shown first.
        $this->assertMatchesRegularExpression('~value="\d+"\s+class="sr-only"\s+x-model.number="variantId"\s+checked~', (string) $response->getContent());
    }

    public function test_a_flash_sale_product_shows_the_flash_price_countdown_and_remaining_quantity(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        $sale = FlashSale::factory()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addDays(2)]);
        FlashSaleItem::factory()->create([
            'flash_sale_id' => $sale->getKey(),
            'product_id' => $product->getKey(),
            'sale_price' => 25_750_000,
            'quantity_limit' => 10,
            'sold_count' => 4,
        ]);

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90');

        $response->assertOk();
        $response->assertSee('25.750.000đ');
        $response->assertSee('Flash sale');
        $response->assertSee('countdown(', false);
        $response->assertSee($sale->ends_at->toIso8601String(), false);
        $response->assertSee('Còn 6/10 suất');
    }

    public function test_a_price_on_request_product_hides_prices_and_asks_for_a_quote(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        Product::factory()->onRequest()->create([
            'category_id' => $root->getKey(),
            'name' => 'Xe nâng reach truck 2 tấn',
            'slug' => 'xe-nang-reach-truck-2-tan',
        ]);

        $response = $this->get('/xe-nang-dien/xe-nang-reach-truck-2-tan');

        $response->assertOk();
        $response->assertSee('Liên hệ báo giá');
        $response->assertSee('Yêu cầu báo giá');
        $response->assertSee('href="/bao-gia?product=xe-nang-reach-truck-2-tan"', false);
        $response->assertDontSee('name="buy_now"', false);
        $response->assertDontSee('Thêm vào giỏ');
        $response->assertDontSee('0đ<', false);
    }

    public function test_a_demo_product_is_clearly_marked_as_a_sample(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        Product::factory()->create([
            'category_id' => $root->getKey(),
            'name' => 'Xe nâng stacker 1 tấn',
            'slug' => 'xe-nang-stacker-1-tan',
            'is_demo' => true,
        ]);

        $this->get('/xe-nang-dien/xe-nang-stacker-1-tan')->assertOk()->assertSee('Sản phẩm mẫu – thông số minh họa');
    }

    public function test_an_out_of_stock_product_disables_purchase_and_offers_the_callback_form(): void
    {
        $this->fullProduct($this->healthRoot(), ['stock_status' => StockStatus::OutOfStock]);

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90');

        $response->assertOk();
        $response->assertSee('Tạm hết hàng');
        $response->assertSee('Nhận thông báo khi có hàng');
        $response->assertSee('action="/yeu-cau-goi-lai"', false);
        $response->assertDontSee('Thêm vào giỏ');
        $response->assertDontSee('Mua ngay');
    }

    public function test_an_inactive_or_scheduled_product_is_not_found(): void
    {
        $root = $this->healthRoot();
        $this->fullProduct($root, ['is_active' => false]);
        Product::factory()->scheduled()->create(['category_id' => $root->getKey(), 'slug' => 'sap-ra-mat']);

        $this->get('/ghe-massage/ghe-massage-toshiko-t90')->assertNotFound();
        $this->get('/ghe-massage/sap-ra-mat')->assertNotFound();
    }

    public function test_a_product_requested_under_another_root_is_redirected_to_its_canonical_url(): void
    {
        $this->fullProduct($this->healthRoot());
        Category::factory()->create(['name' => 'Máy chạy bộ', 'slug' => 'may-chay-bo']);

        $this->get('/may-chay-bo/ghe-massage-toshiko-t90?utm_source=zalo')
            ->assertStatus(301)
            ->assertRedirect('/ghe-massage/ghe-massage-toshiko-t90?utm_source=zalo');
    }

    public function test_the_instalment_link_shows_the_cheapest_zero_interest_monthly_amount(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        InstallmentPlan::factory()->create(['provider' => 'Thẻ tín dụng', 'tenor_months' => 12, 'interest_rate_percent' => 0, 'fee_percent' => 0, 'min_amount' => 3_000_000, 'min_down_payment_percent' => 0]);
        InstallmentPlan::factory()->create(['provider' => 'Thẻ tín dụng', 'tenor_months' => 6, 'interest_rate_percent' => 0, 'fee_percent' => 0, 'min_amount' => 3_000_000, 'min_down_payment_percent' => 0]);
        // Lower monthly amount but with interest: not advertised under "Trả góp 0%".
        InstallmentPlan::factory()->create(['provider' => 'HD SAISON', 'tenor_months' => 24, 'interest_rate_percent' => 1.5, 'fee_percent' => 0, 'min_amount' => 3_000_000, 'min_down_payment_percent' => 30]);

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90');

        $response->assertSee('href="/tra-gop/'.$product->slug.'"', false);
        $response->assertSee('Trả góp 0%');
        // 27.990.000 / 12 = 2.332.500
        $response->assertSee('2.332.500đ');
    }

    public function test_no_instalment_link_when_the_price_does_not_qualify(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        InstallmentPlan::factory()->create(['min_amount' => 50_000_000, 'max_amount' => null]);

        $this->get('/ghe-massage/ghe-massage-toshiko-t90')->assertDontSee('href="/tra-gop/'.$product->slug.'"', false);
    }

    public function test_a_rentable_product_links_to_its_rental_page(): void
    {
        $root = $this->industrialRoot('Xe nâng điện', 'xe-nang-dien', 'thue-xe-nang-dien');
        $this->rentableProduct($root);

        $response = $this->get('/xe-nang-dien/xe-nang-dien-ngoi-lai-1-5-tan');

        $response->assertOk();
        $response->assertSee('href="/thue-xe-nang-dien/xe-nang-dien-ngoi-lai-1-5-tan"', false);
        $response->assertSee('Thuê từ 650.000đ/ngày');
        $response->assertSee('Mua ngay');
    }

    public function test_approved_reviews_and_questions_are_shown_with_staff_replies(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        Review::factory()->approved()->rating(5)->create(['product_id' => $product->getKey(), 'author_name' => 'Nguyễn Bình Minh', 'content' => 'Ghế rất êm, cả nhà đều thích.', 'admin_reply' => 'Cảm ơn anh Minh đã tin tưởng.', 'replied_at' => now()]);
        Review::factory()->approved()->rating(4)->create(['product_id' => $product->getKey(), 'author_name' => 'Trần Thu Hà']);
        Review::factory()->rating(1)->create(['product_id' => $product->getKey(), 'author_name' => 'Người chưa duyệt']);
        $question = ProductQuestion::factory()->approved()->create(['product_id' => $product->getKey(), 'content' => 'Ghế có hợp người cao 1m85 không?']);
        ProductQuestion::factory()->approved()->staffReplyTo($question)->create(['content' => 'Dạ phù hợp người cao đến 1m85 ạ.']);
        ProductQuestion::factory()->create(['product_id' => $product->getKey(), 'content' => 'Câu hỏi chưa duyệt bị ẩn']);

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90');

        $response->assertOk();
        $response->assertSee('Nguyễn Bình Minh');
        $response->assertSee('Cảm ơn anh Minh đã tin tưởng.');
        $response->assertSee('Trần Thu Hà');
        $response->assertDontSee('Người chưa duyệt');
        $response->assertSee('Đánh giá (2)');
        $response->assertSee('4,5');
        $response->assertSee('Ghế có hợp người cao 1m85 không?');
        $response->assertSee('Dạ phù hợp người cao đến 1m85 ạ.');
        $response->assertDontSee('Câu hỏi chưa duyệt bị ẩn');
    }

    public function test_more_reviews_come_as_a_json_html_fragment(): void
    {
        $product = $this->fullProduct($this->healthRoot());
        Review::factory()->approved()->count(7)->create(['product_id' => $product->getKey()]);

        $page = $this->get('/ghe-massage/ghe-massage-toshiko-t90');
        $page->assertSee('Xem thêm đánh giá (2)');

        $response = $this->getJson('/ghe-massage/ghe-massage-toshiko-t90?reviews_page=2');

        $response->assertOk()->assertJson(['count' => 2, 'next_page' => null]);
        $this->assertSame(2, substr_count($response->json('html'), '<li'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function test_related_products_exclude_the_current_one_and_prefer_the_same_category(): void
    {
        $root = $this->healthRoot();
        $child = Category::factory()->childOf($root)->create(['slug' => 'ghe-massage-cao-cap']);
        $product = $this->fullProduct($child);
        Product::factory()->create(['category_id' => $child->getKey(), 'name' => 'Ghế cùng danh mục con']);
        Product::factory()->create(['category_id' => $root->getKey(), 'name' => 'Ghế cùng danh mục gốc']);
        Product::factory()->create(['category_id' => Category::factory()->create()->getKey(), 'name' => 'Sản phẩm khác ngành']);
        Product::factory()->inactive()->create(['category_id' => $child->getKey(), 'name' => 'Ghế đã ẩn']);
        $hiddenChild = Category::factory()->childOf(Category::factory()->inactive()->create())->create();
        Product::factory()->create(['category_id' => $hiddenChild->getKey(), 'name' => 'Ghế thuộc danh mục ẩn']);

        $response = $this->get($product->url);

        $response->assertSee('Sản phẩm tương tự');
        $response->assertSeeInOrder(['Ghế cùng danh mục con', 'Ghế cùng danh mục gốc']);
        $response->assertDontSee('Sản phẩm khác ngành');
        $response->assertDontSee('Ghế đã ẩn');
        $response->assertDontSee('Ghế thuộc danh mục ẩn');
        // The current product is not in its own rail: its name only appears outside the cards.
        $this->assertStringNotContainsString('data-product-id="'.$product->getKey().'"', (string) $response->getContent());
    }

    public function test_the_page_carries_the_beacon_tracking_and_recently_viewed_config(): void
    {
        $product = $this->fullProduct($this->healthRoot());

        $response = $this->get('/ghe-massage/ghe-massage-toshiko-t90');

        $response->assertSee('productPage(', false);
        $response->assertSee('luot-xem', false);
        $response->assertSee('recentlyViewed(', false);
        $response->assertSee('item_name', false);
        $response->assertSee('27990000', false);
    }

    public function test_the_page_is_cacheable_and_visitor_independent(): void
    {
        config(['perf.page_cache.enabled' => true]);
        $this->fullProduct($this->healthRoot());

        $first = $this->get('/ghe-massage/ghe-massage-toshiko-t90');
        $first->assertOk();
        $this->assertSame('MISS', $first->headers->get('X-Page-Cache'));

        $second = $this->get('/ghe-massage/ghe-massage-toshiko-t90');
        $this->assertSame('HIT', $second->headers->get('X-Page-Cache'));
    }

    public function test_a_page_without_images_specs_or_faqs_still_renders(): void
    {
        $root = $this->healthRoot();
        Product::factory()->create(['category_id' => $root->getKey(), 'slug' => 'san-pham-toi-gian', 'description' => null, 'highlights' => [], 'promotions' => []]);

        $response = $this->get('/ghe-massage/san-pham-toi-gian');

        $response->assertOk();
        $response->assertSee('/images/placeholder.svg', false);
        $response->assertDontSee('href="#thong-so"', false);
        $response->assertDontSee('Câu hỏi thường gặp</h2>', false);
    }

    public function test_the_page_works_with_a_cache_store_that_serializes_values(): void
    {
        // Like the database / redis stores: values are serialized and objects are not allowed back.
        config(['cache.stores.array.serialize' => true, 'cache.serializable_classes' => false]);
        Cache::purge('array');
        $root = $this->healthRoot();
        $child = Category::factory()->childOf($root)->create();
        $product = $this->fullProduct($child);
        InstallmentPlan::factory()->create(['interest_rate_percent' => 0, 'min_amount' => 1_000_000]);
        Product::factory()->create(['category_id' => $child->getKey(), 'name' => 'Ghế cùng danh mục con']);

        // The second request reads everything back from the cache.
        $this->get($product->url)->assertOk();
        $this->get($product->url)->assertOk()->assertSee('Ghế cùng danh mục con')->assertSee('href="/tra-gop/'.$product->slug.'"', false);
    }
}
