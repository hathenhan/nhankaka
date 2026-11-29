<?php

namespace Tests\Feature\Seed;

use App\Services\Import\Toshiko\CategoryPageParser;
use App\Services\Import\Toshiko\ContentPageParser;
use App\Services\Import\Toshiko\HtmlSanitizer;
use App\Services\Import\Toshiko\Http\RobotsPolicy;
use App\Services\Import\Toshiko\PostListParser;
use App\Services\Import\Toshiko\PostPageParser;
use App\Services\Import\Toshiko\ProductPageParser;
use App\Services\Import\Toshiko\SitemapParser;
use App\Services\Import\Toshiko\SnapshotValidator;
use App\Services\Import\Toshiko\StoreListParser;
use App\Services\Import\Toshiko\StorePageParser;
use App\Services\Import\Toshiko\Support\Text;
use App\Services\Import\Toshiko\Support\Url;
use PHPUnit\Framework\TestCase;

/**
 * Parser tests against trimmed fixtures cut from saved toshiko.vn pages (tests/Fixtures/toshiko).
 * Plain PHPUnit test case on purpose: the importer needs no database and no application boot.
 */
class ToshikoSnapshotParsersTest extends TestCase
{
    private const T90_URL = 'https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t90';

    private const P1_URL = 'https://toshiko.vn/thiet-bi-ho-tro/ghe-nang-ha-da-nang-toshiko-p1';

    public function test_product_t90_core_fields_and_prices(): void
    {
        $product = $this->t90();

        $this->assertSame('Ghế massage trị liệu 4D Toshiko T90', $product['name']);
        $this->assertSame('ghe-massage-toshiko-t90', $product['slug']);
        $this->assertSame('ghe-massage', $product['category_slug']);
        $this->assertSame('GMST90BRN', $product['sku']);
        $this->assertSame('Toshiko T90', $product['model']);
        $this->assertSame('Toshiko', $product['brand']);
        $this->assertSame(42, $product['source_id']);

        $this->assertSame(27990000, $product['price']);
        $this->assertSame(39990000, $product['list_price']);
        $this->assertSame(30, $product['discount_percent']);
        $this->assertFalse($product['price_on_request']);
        $this->assertSame('in_stock', $product['stock_status']);
        $this->assertTrue($product['installment_available']);
        $this->assertSame([], $product['options']);

        $this->assertSame('Ghế massage trị liệu Toshiko T90, BH 20 năm, Trả góp 0%', $product['meta_title']);
        $this->assertStringStartsWith('Ghế massage 4D Toshiko T90 chính hãng tại Toshiko.', $product['meta_description']);
        $this->assertSame(self::T90_URL, $product['source_url']);
    }

    public function test_product_t90_marketing_blocks(): void
    {
        $product = $this->t90();

        $this->assertSame(['Con lăn 4D', 'Nhiệt hồng ngoại', 'Scan Body Ai', 'Khung SL'], $product['highlights']);
        $this->assertCount(3, $product['promotions']);
        $this->assertSame('Trả trước 6 triệu mang nghế về sử dụng', $product['promotions'][1]);
        $this->assertSame([
            'Miễn phí vận chuyển toàn quốc và lắp đặt tại nhà',
            'Bảo hành động cơ 20 năm',
            'Bảo trì trọn đời sản phẩm',
            'Lỗi 1 đổi 1 trong vòng 15 ngày đầu',
        ], $product['benefits']);
        $this->assertSame('Bảo hành động cơ 20 năm', $product['warranty_text']);
        $this->assertStringStartsWith('Ghế massage trị liệu Toshiko T90 là mẫu ghế bán chạy nhất tại Toshiko.', $product['short_description']);

        $this->assertCount(13, $product['features']);
        $this->assertSame('Con lăn massage 4D 360°TheraTouch', $product['features'][0]['name']);
        $this->assertSame(
            'https://toshiko.vn/storage/images/tinh-nang-ghe-massage/01-4d-360-theratouch-silicone.jpg',
            $product['features'][0]['icon'],
        );
    }

    public function test_product_t90_has_the_complete_specification_table(): void
    {
        $specs = $this->t90()['specs'];

        // The page shows 10 rows and hides the rest behind "Xem đầy đủ 27 thông số".
        $this->assertGreaterThanOrEqual(20, count($specs));
        $this->assertCount(27, $specs);
        $this->assertSame(['label' => 'Model', 'value' => 'Toshiko T90'], $specs[0]);
        $this->assertContains(['label' => 'Công suất', 'value' => '110W'], $specs);
        $this->assertContains(['label' => 'Động cơ', 'value' => 'MaxDrive-Elite'], $specs);
        $this->assertSame('Chứng nhận', $specs[26]['label']);

        foreach ($specs as $spec) {
            $this->assertNotSame('', $spec['label']);
            $this->assertNotSame('', $spec['value']);
        }
    }

    public function test_product_t90_faqs_gallery_and_video(): void
    {
        $product = $this->t90();

        $this->assertCount(5, $product['faqs']);
        $this->assertSame('Ghế massage Toshiko T90 có chính sách bảo hành, bảo trì như thế nào?', $product['faqs'][0]['question']);
        $this->assertStringContainsString('bảo hành động cơ là 20 năm', $product['faqs'][0]['answer']);
        $this->assertStringStartsWith('<p>', $product['faqs'][0]['answer_html']);

        $urls = array_column($product['images'], 'url');
        $this->assertCount(16, $urls);
        $this->assertSame($urls, array_values(array_unique($urls)), 'gallery images must be de-duplicated');
        $this->assertSame('https://toshiko.vn/storage/files/Images_product_2025/ghe-massage-toshiko-t90-0.jpeg', $urls[0]);
        $this->assertSame('https://toshiko.vn/storage/files/Images_product_2025/ghe-massage-toshiko-t90-1.jpeg', $urls[1]);
        $this->assertSame('Ghế massage trị liệu 4D Toshiko T90, ảnh 2', $product['images'][1]['alt']);

        foreach ($urls as $url) {
            $this->assertMatchesRegularExpression('#^https://toshiko\.vn/storage/files/.+\.jpe?g$#', $url, 'original file, absolute, no ?v= cache buster');
        }

        $this->assertSame('https://www.youtube.com/embed/pbtPODuQxcE', $product['video_url']);
    }

    public function test_product_description_is_sanitised_html(): void
    {
        $html = $this->t90()['description_html'];

        $this->assertStringStartsWith('<p>Sở hữu loạt công nghệ dẫn đầu', $html);
        $this->assertStringContainsString('<h2><strong>Công nghệ massage 4D 360°TheraTouch độc quyền', $html);
        // <picture><source><img> is reduced to the original image with an absolute URL.
        $this->assertStringContainsString(
            '<img src="https://toshiko.vn/storage/files/Images_product_2025/ghe-massage-toshiko-t90-1.jpeg" alt="Ghế massage trị liệu 4D Toshiko T90" width="1200" height="800">',
            $html,
        );
        // http://toshiko.vn links are normalised to https.
        $this->assertStringContainsString('<a href="https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t90">', $html);
        $this->assertNull(SnapshotValidator::htmlProblem($html, true));
        $this->assertDoesNotMatchRegularExpression('/<(picture|source|div|span)\b/', $html);
    }

    public function test_product_parser_never_exports_reviews_questions_or_ratings(): void
    {
        $fixture = $this->fixture('product-t90.html');

        // The fixture does contain (synthetic) review, Q&A and rating markup…
        $this->assertStringContainsString('Khách Hàng Mẫu', $fixture);
        $this->assertStringContainsString('Khách Hỏi Mẫu', $fixture);
        $this->assertStringContainsString('aggregateRating', $fixture);

        $product = (new ProductPageParser)->parse($fixture, self::T90_URL);
        $json = json_encode($product, JSON_UNESCAPED_UNICODE);

        // …but none of it reaches the output.
        foreach (['Khách Hàng Mẫu', 'Khách Hỏi Mẫu', 'Nội dung đánh giá mẫu', 'Câu hỏi mẫu', '0900 000 000', 'đánh giá'] as $needle) {
            $this->assertStringNotContainsString($needle, $json);
        }

        foreach (array_keys($product) as $key) {
            $this->assertDoesNotMatchRegularExpression('/review|rating|question|comment/i', $key);
        }
    }

    public function test_product_p1(): void
    {
        $product = (new ProductPageParser)->parse($this->fixture('product-p1.html'), self::P1_URL);

        $this->assertSame('Ghế nâng hạ đa năng Toshiko P1 cho người già, người bệnh, tai biến, khuyết tật khó di chuyển', $product['name']);
        $this->assertSame('ghe-nang-ha-da-nang-toshiko-p1', $product['slug']);
        $this->assertSame('thiet-bi-ho-tro', $product['category_slug']);
        $this->assertSame(6990000, $product['price']);
        $this->assertSame(8900000, $product['list_price']);
        $this->assertSame(21, $product['discount_percent']);
        $this->assertFalse($product['price_on_request']);
        $this->assertSame('GHTDNP1', $product['sku']);
        $this->assertSame([], $product['highlights']);
        $this->assertSame(['Miễn phí vận chuyển + lắp đặt toàn quốc', 'Tặng bô, giá đựng, bàn ăn'], $product['promotions']);
        $this->assertSame('Bảo hành 24 tháng', $product['warranty_text']);
        $this->assertCount(7, $product['specs']);
        $this->assertContains(['label' => 'Trọng tải', 'value' => '150 kg'], $product['specs']);
        $this->assertCount(7, $product['faqs']);
        $this->assertCount(7, $product['images']);
        // Non-ASCII folder names are percent-encoded so the URL is valid everywhere.
        $this->assertSame(
            'https://toshiko.vn/storage/files/%E1%BA%A2nh%20s%E1%BA%A3n%20ph%E1%BA%A9m/ghe-nang-ha-da-nang-toshiko-P1-01.jpg',
            $product['images'][0]['url'],
        );
        $this->assertSame('https://www.youtube.com/embed/XbN_ad2rqLc', $product['video_url']);
    }

    public function test_product_without_a_price_is_flagged_price_on_request(): void
    {
        $html = <<<'HTML'
            <!DOCTYPE html><html><head><title>Xe nâng mẫu | Toshiko</title></head><body><main>
            <div class="buybox" data-buybox data-product="900" data-sku="XN01" data-price="0">
              <h1 class="buybox__title">Xe nâng mẫu</h1>
              <p class="buybox__meta"><span class="muted">Đã bán 1.250</span></p>
              <p class="price price--xl"><span class="price__now" data-price-now>Liên hệ</span><del class="price__old" data-price-old></del></p>
              <fieldset class="pick" data-option-group>
                <legend class="pick__title">Lựa chọn Màu sắc</legend>
                <div class="pick__list">
                  <label class="pick__opt"><input type="checkbox" value="5" data-option data-type="0" data-value="0"><span>Màu be</span></label>
                  <label class="pick__opt"><input type="checkbox" value="6" data-option data-type="0" data-value="500000"><span>Màu đen</span></label>
                </div>
              </fieldset>
            </div>
            </main></body></html>
            HTML;

        $product = (new ProductPageParser)->parse($html, 'https://toshiko.vn/xe-nang/xe-nang-mau?utm_source=test');

        $this->assertSame('Xe nâng mẫu', $product['name']);
        $this->assertSame(0, $product['price']);
        $this->assertNull($product['list_price']);
        $this->assertNull($product['discount_percent']);
        $this->assertTrue($product['price_on_request']);
        $this->assertSame('contact', $product['stock_status']);
        $this->assertSame(1250, $product['sold_count']);
        $this->assertSame('Xe nâng mẫu', $product['meta_title']);
        $this->assertSame('https://toshiko.vn/xe-nang/xe-nang-mau', $product['source_url']);
        $this->assertSame([], $product['specs']);
        $this->assertSame([], $product['images']);
        $this->assertSame([[
            'name' => 'Màu sắc',
            'values' => [
                ['label' => 'Màu be', 'value' => '5', 'price_delta' => 0],
                ['label' => 'Màu đen', 'value' => '6', 'price_delta' => 500000],
            ],
        ]], $product['options']);
    }

    public function test_category_listing(): void
    {
        $category = (new CategoryPageParser)->parse($this->fixture('category-ghe-massage.html'), 'https://toshiko.vn/ghe-massage');

        $this->assertSame('Ghế Massage', $category['name']);
        $this->assertSame('ghe-massage', $category['slug']);
        $this->assertNull($category['parent_slug']);
        $this->assertTrue($category['is_listing']);
        $this->assertStringStartsWith('Ghế massage toàn thân Toshiko chính hãng', $category['intro']);
        $this->assertSame('Ghế massage toàn thân chính hãng, giá tốt, trả góp 0%', $category['meta_title']);
        $this->assertStringStartsWith('Mua ghế massage toàn thân Toshiko', $category['meta_description']);
        $this->assertSame('https://toshiko.vn/storage/images/Blog/ghe-massage-loai-nao-tot-007.jpg', $category['image']);
        $this->assertSame(31, $category['product_count']);
        $this->assertSame('https://toshiko.vn/ghe-massage?page=2', $category['next_page_url']);

        $this->assertSame(
            ['ghe-massage-toshiko-t90', 'ghe-massage-toshiko-t95', 'ghe-massage-toshiko-t63', 'ghe-massage-toshiko-t21-new'],
            $category['hot_sale']['product_slugs'],
        );

        $this->assertCount(8, $category['faqs']);
        $this->assertSame('Ghế massage Toshiko giá bao nhiêu?', $category['faqs'][0]['question']);

        $this->assertStringContainsString('<h2>Chọn nhanh ghế massage Toshiko theo ngân sách</h2>', $category['content_html']);
        $this->assertStringContainsString('<table>', $category['content_html']);
        $this->assertNull(SnapshotValidator::htmlProblem($category['content_html'], true));
    }

    public function test_category_product_cards(): void
    {
        $cards = (new CategoryPageParser)->parse($this->fixture('category-ghe-massage.html'), 'https://toshiko.vn/ghe-massage')['products'];

        $this->assertCount(6, $cards);
        $this->assertSame('ghe-massage-toshiko-t63', $cards[0]['slug']);
        $this->assertSame('ghe-massage', $cards[0]['category_slug']);
        $this->assertSame(['Hot Sale'], $cards[0]['badges']);
        $this->assertSame(49, $cards[0]['discount_percent']);
        $this->assertSame(5890000, $cards[0]['price']);
        $this->assertSame(11500000, $cards[0]['list_price']);
        $this->assertSame('https://toshiko.vn/storage/files/Images_product_2025/ghe-massage-toshiko-t63.jpg', $cards[0]['image']);

        $this->assertSame('ghe-massage-toshiko-t90', $cards[1]['slug']);
        $this->assertSame(['Trả góp 0%'], $cards[1]['badges']);
        $this->assertSame(['Con lăn 4D', 'Nhiệt hồng ngoại', 'Scan Body Ai'], $cards[1]['highlights']);
        $this->assertSame(27990000, $cards[1]['price']);

        // Star ratings shown on the cards are not recorded.
        foreach ($cards as $card) {
            $this->assertArrayNotHasKey('rating', $card);
        }
    }

    public function test_category_filter_sidebar(): void
    {
        $filters = (new CategoryPageParser)->parse($this->fixture('category-ghe-massage.html'), 'https://toshiko.vn/ghe-massage')['filters'];

        $this->assertSame(['Mức giá', 'Con lăn massage', 'Ray massage', 'Điều khiển', 'Thương hiệu'], array_column($filters, 'name'));
        $this->assertSame(['price_range', 'specification[]', 'specification[]', 'specification[]', 'brand[]'], array_column($filters, 'key'));
        $this->assertSame(['price_range', 'specification', 'specification', 'specification', 'brand'], array_column($filters, 'kind'));

        $this->assertTrue($filters[0]['derived_from_price']);
        $this->assertSame('radio', $filters[0]['type']);
        $this->assertSame(['label' => '5 – 10 triệu', 'value' => '5000000-10000000', 'min' => 5000000, 'max' => 10000000], $filters[0]['options'][1]);

        $this->assertFalse($filters[1]['derived_from_price']);
        $this->assertSame('checkbox', $filters[1]['type']);
        $this->assertSame([
            ['label' => 'Con lăn 3D', 'value' => '1'],
            ['label' => 'Con lăn 4D', 'value' => '2'],
            ['label' => 'Con lăn 5D', 'value' => '3'],
            ['label' => 'Con lăn 6D', 'value' => '4'],
            ['label' => 'Con lăn 3,5D', 'value' => '13'],
        ], $filters[1]['options']);

        $this->assertSame([['label' => 'Toshiko', 'value' => '1'], ['label' => 'Kagawa', 'value' => '2']], $filters[4]['options']);
    }

    public function test_sub_category_gets_its_parent_from_the_url(): void
    {
        $category = (new CategoryPageParser)->parse(
            $this->fixture('category-ghe-massage.html'),
            'https://toshiko.vn/ghe-massage/ghe-massage-cao-cap?page=2',
        );

        $this->assertSame('ghe-massage-cao-cap', $category['slug']);
        $this->assertSame('ghe-massage', $category['parent_slug']);
        $this->assertSame('https://toshiko.vn/ghe-massage/ghe-massage-cao-cap', $category['source_url']);
    }

    public function test_store_page(): void
    {
        $store = (new StorePageParser)->parse($this->fixture('store-nguyen-trai.html'), 'https://toshiko.vn/cua-hang/toshiko-nguyen-trai');

        $this->assertSame('Toshiko Nguyễn Trãi', $store['name']);
        $this->assertSame('toshiko-nguyen-trai', $store['slug']);
        $this->assertSame('showroom', $store['type']);
        $this->assertSame('Showroom chính hãng', $store['type_label']);
        $this->assertSame('Hà Nội', $store['province']);
        $this->assertSame('Thanh Xuân', $store['district']);
        $this->assertSame('565 Nguyễn Trãi, P.Thanh Xuân Nam, Q.Thanh Xuân, Hà Nội', $store['address']);
        $this->assertSame('0981580000', $store['phone']);
        $this->assertSame('08:00 – 22:00', $store['opening_hours']);
        $this->assertSame('https://www.google.com/maps?cid=9314974425738630605', $store['map_url']);
        $this->assertStringStartsWith('https://www.google.com/maps/embed?pb=', $store['map_embed_url']);
        $this->assertEqualsWithDelta(20.9830757, $store['latitude'], 0.0000001);
        $this->assertEqualsWithDelta(105.7595339, $store['longitude'], 0.0000001);
        $this->assertSame('https://toshiko.vn/storage/images/showroom/Showroom-toshiko-565-nguyen-trai.jpg', $store['image']);
        $this->assertCount(2, $store['images']);
        $this->assertStringStartsWith('Toshiko Nguyễn Trãi là showroom của Toshiko tại Thanh Xuân, Hà Nội', $store['description']);
        $this->assertSame(['Chỗ đỗ xe ô tô'], $store['amenities']);
        $this->assertSame('Showroom ghế massage Toshiko tại Thanh Xuân, Hà Nội', $store['meta_title']);
    }

    public function test_store_type_is_dealer_unless_the_name_starts_with_toshiko(): void
    {
        $html = '<html><head><title>Đại lý</title></head><body><main><h1 class="shero__title">Đại lý Tưởng Thao</h1>'
            .'<p class="shero__addr"><span>Khánh Cư, Yên Khánh, tỉnh Ninh Bình</span></p>'
            .'<div class="store-map"><iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d29949.07!2d106.01286324999997!3d20.2324905!2m3"></iframe></div>'
            .'</main></body></html>';

        $store = (new StorePageParser)->parse($html, 'https://toshiko.vn/cua-hang/dai-ly-tuong-thao');

        $this->assertSame('dealer', $store['type']);
        $this->assertSame('Khánh Cư, Yên Khánh, tỉnh Ninh Bình', $store['address']);
        // No JSON-LD here: the coordinates come from the Google Maps embed (!2d<lng>!3d<lat>).
        $this->assertEqualsWithDelta(20.2324905, $store['latitude'], 0.000001);
        $this->assertEqualsWithDelta(106.012863, $store['longitude'], 0.000001);
        $this->assertNull($store['phone']);
    }

    public function test_store_locator_gives_the_region_of_each_store(): void
    {
        $list = (new StoreListParser)->parse($this->fixture('store-list.html'));

        $this->assertSame('north', $list['regions']['Hà Nội']);
        $this->assertSame('central', $list['regions']['Đà Nẵng']);
        $this->assertSame('south', $list['regions']['Bà Rịa - Vũng Tàu']);

        $stores = array_column($list['stores'], null, 'slug');
        $this->assertCount(3, $stores);
        $this->assertSame('north', $stores['toshiko-nguyen-trai']['region']);
        $this->assertSame('central', $stores['toshiko-da-nang']['region']);
        $this->assertSame('south', $stores['toshiko-vung-tau']['region']);
        $this->assertSame('Toshiko Vũng Tàu', $stores['toshiko-vung-tau']['name']);
        $this->assertSame('0981580000', $stores['toshiko-vung-tau']['phone']);
        $this->assertNotEmpty($stores['toshiko-vung-tau']['address']);
        $this->assertStringStartsWith('https://www.google.com/maps/embed?pb=', $stores['toshiko-vung-tau']['map_embed_url']);
    }

    public function test_content_page(): void
    {
        $page = (new ContentPageParser)->parse($this->fixture('page-huong-dan-dat-hang.html'), 'https://toshiko.vn/huong-dan-dat-hang');

        $this->assertSame('Hướng dẫn đặt hàng', $page['title']);
        $this->assertSame('huong-dan-dat-hang', $page['slug']);
        $this->assertSame('guide', $page['footer_group']);
        $this->assertSame('2025-06-18', $page['updated_at']);
        // The live <title> ends with " | Toshiko": the suffix is removed, the new layout adds its own.
        $this->assertSame('Hướng dẫn đặt hàng', $page['meta_title']);
        $this->assertStringStartsWith('<p>Để mua sản phẩm của Toshiko, quý khách có 3 cách', $page['content_html']);
        $this->assertStringContainsString('<a href="tel:098.158.0000">', $page['content_html']);
        $this->assertStringNotContainsString('Thông tin hữu ích', $page['content_html'], 'the sidebar is not part of the content');
        $this->assertNull(SnapshotValidator::htmlProblem($page['content_html'], true));

        $this->assertSame('policy', ContentPageParser::footerGroup('chinh-sach-bao-hanh'));
        $this->assertSame('about', ContentPageParser::footerGroup('gioi-thieu-toshiko-viet-nam'));
    }

    public function test_post_listing(): void
    {
        $listing = (new PostListParser)->parse($this->fixture('post-list.html'), 'https://toshiko.vn/tin-tuc');

        $this->assertSame('https://toshiko.vn/tin-tuc?page=2', $listing['next_page_url']);
        $this->assertCount(8, $listing['categories']);
        $this->assertSame(['name' => 'Góc sức khỏe', 'slug' => 'goc-suc-khoe', 'source_url' => 'https://toshiko.vn/tin-tuc/goc-suc-khoe'], $listing['categories'][0]);

        $posts = $listing['posts'];
        $this->assertCount(8, $posts);
        $this->assertSame('di-bo-nhanh-hay-chay-cham', $posts[0]['slug']);
        $this->assertSame('Đi bộ nhanh hay chạy chậm tốt hơn? Cường độ, thời lượng và cách chọn', $posts[0]['title']);
        $this->assertSame('Góc sức khỏe', $posts[0]['category_name']);
        $this->assertSame('2026-11-28T17:04:43+07:00', $posts[0]['published_at']);
        $this->assertSame('innocom', $posts[0]['author']);
        $this->assertSame('https://toshiko.vn/storage/images/Blog/di-bo-nhanh-hay-chay-cham.jpg', $posts[0]['image']);
        $this->assertSame(count($posts), count(array_unique(array_column($posts, 'slug'))));
    }

    public function test_post_page(): void
    {
        $post = (new PostPageParser)->parse($this->fixture('post.html'), 'https://toshiko.vn/tin-tuc/di-bo-nhanh-hay-chay-cham');

        $this->assertSame('Đi bộ nhanh hay chạy chậm tốt hơn? Cường độ, thời lượng và cách chọn', $post['title']);
        $this->assertSame('di-bo-nhanh-hay-chay-cham', $post['slug']);
        $this->assertSame('goc-suc-khoe', $post['category_slug']);
        $this->assertSame('innocom', $post['author']);
        $this->assertSame('2026-11-28T17:04:43+07:00', $post['published_at']);
        $this->assertSame('https://toshiko.vn/storage/images/Blog/di-bo-nhanh-hay-chay-cham.jpg', $post['cover_image']);
        $this->assertStringStartsWith('Đi bộ nhanh hay chạy chậm tốt hơn cho sức khỏe?', $post['excerpt']);
        $this->assertSame('Đi bộ nhanh hay chạy chậm tốt hơn cho sức khỏe?', $post['meta_title']);
        $this->assertStringStartsWith('<p><strong>Đi bộ nhanh hay chạy chậm</strong> tốt hơn cho sức khỏe', $post['content_html']);
        $this->assertStringContainsString('<figure><img src="https://toshiko.vn/storage/images/Blog/di-bo-nhanh-hay-chay-cham.jpg"', $post['content_html']);
        $this->assertStringContainsString('<figcaption>', $post['content_html']);
        $this->assertStringContainsString('<h2>Đi bộ nhanh và chạy chậm khác nhau thế nào về cường độ?</h2>', $post['content_html']);
        $this->assertStringContainsString('<a href="https://www.cdc.gov/physical-activity-basics/measuring/index.html">', $post['content_html']);
        $this->assertNull(SnapshotValidator::htmlProblem($post['content_html'], true));
    }

    public function test_sanitizer_keeps_only_whitelisted_markup(): void
    {
        $sanitizer = new HtmlSanitizer;

        $dirty = '<div class="box" style="color:red" id="x" onclick="steal()">'
            .'<h1 class="t">Tiêu đề</h1>'
            .'<p onmouseover="x()">Xin <a href="/ghe-massage?utm_source=fb&amp;page=2&amp;fbclid=abc" target="_blank" onclick="x()">chào</a> '
            .'<span style="font-weight:bold">bạn</span> <u>nhé</u></p>'
            .'<script>alert(1)</script><style>p{color:red}</style>'
            .'<iframe src="https://www.youtube.com/embed/x"></iframe>'
            .'<form action="/lien-he"><input name="phone"><button>Gửi</button></form>'
            .'<picture class="img"><source type="image/webp" srcset="/storage/webp/a-480w.webp 480w">'
            .'<img class="lazy" src="data:image/gif;base64,R0lGOD" data-src="/storage/files/Ảnh sản phẩm/a b.jpg?v=179" alt="Ảnh &quot;A&quot;" width="800" height="600" onerror="x()"></picture>'
            .'<img src="https://www.facebook.com/tr?id=1&ev=PageView" width="1" height="1">'
            .'<a href="javascript:alert(1)">nguy hiểm</a> <a href="#muc-luc">mục lục</a>'
            .'<table border="1" cellpadding="6"><thead><tr><th colspan="2" style="x">Bảng</th></tr></thead><tbody><tr><td>1</td><td></td></tr></tbody></table>'
            .'<ul><li>Một</li><li></li></ul><h5>Nhỏ</h5><p>&nbsp;</p><blockquote>Trích</blockquote>'
            .'</div>';

        $clean = $sanitizer->clean($dirty, 'https://toshiko.vn/tin-tuc/bai-viet');

        $this->assertSame(implode("\n", [
            '<h2>Tiêu đề</h2>',
            '<p>Xin <a href="https://toshiko.vn/ghe-massage?page=2">chào</a> bạn nhé</p>',
            '<p><img src="https://toshiko.vn/storage/files/%E1%BA%A2nh%20s%E1%BA%A3n%20ph%E1%BA%A9m/a%20b.jpg" alt="Ảnh &quot;A&quot;" width="800" height="600">nguy hiểm mục lục</p>',
            '<table><thead><tr><th colspan="2">Bảng</th></tr></thead><tbody><tr><td>1</td><td></td></tr></tbody></table>',
            '<ul><li>Một</li></ul>',
            '<h4>Nhỏ</h4>',
            '<blockquote>Trích</blockquote>',
        ]), $clean);

        $this->assertNull(SnapshotValidator::htmlProblem($clean, true));
        $this->assertSame('', $sanitizer->clean('   '));
        $this->assertSame('', $sanitizer->clean('<script>alert(1)</script><div><span> </span></div>'));
        $this->assertSame('<p>5 &lt; 6 &amp; 7 &gt; 2</p>', $sanitizer->clean('5 &lt; 6 &amp; 7 &gt; 2'));
        $this->assertSame('Một Hai', $sanitizer->plainText('<p>Một</p><p>Hai</p>'));
    }

    public function test_validator_spots_dangerous_html(): void
    {
        $this->assertSame('a <script> tag', SnapshotValidator::htmlProblem('<p>x</p><script>alert(1)</script>', true));
        $this->assertSame('an inline event handler', SnapshotValidator::htmlProblem('<p onclick="x()">x</p>', true));
        $this->assertSame('an inline event handler', SnapshotValidator::htmlProblem('<img src="a.jpg" onerror=alert(1)>', false));
        $this->assertSame('a javascript: URL', SnapshotValidator::htmlProblem('<a href="javascript:alert(1)">x</a>', true));
        $this->assertSame('a style/class/id attribute', SnapshotValidator::htmlProblem('<p class="x">x</p>', true));
        $this->assertSame('a relative URL', SnapshotValidator::htmlProblem('<img src="/storage/a.jpg" alt="">', true));
        $this->assertSame('a tracking parameter', SnapshotValidator::htmlProblem('<a href="https://toshiko.vn/?utm_source=x">x</a>', true));
        // Plain text that merely talks about "online = …" is fine.
        $this->assertNull(SnapshotValidator::htmlProblem('Giá mua online = giá tại showroom, 5 < 6', false));
        $this->assertNull(SnapshotValidator::htmlProblem('<p>Giá <strong>online</strong> = giá showroom</p>', true));
        $this->assertNull(SnapshotValidator::htmlProblem('<img src="https://toshiko.vn/a.jpg" alt="Mua online = giá tốt, class = cao cấp">', true));
        $this->assertSame('an inline event handler', SnapshotValidator::htmlProblem('<img src="https://toshiko.vn/a.jpg" alt="x" onload="x()">', true));
    }

    public function test_url_helpers(): void
    {
        $this->assertSame('https://toshiko.vn/ghe-massage', Url::absolute('/ghe-massage'));
        $this->assertSame('https://toshiko.vn/ghe-massage/t90', Url::absolute('http://www.toshiko.vn/ghe-massage/t90'));
        $this->assertSame('https://toshiko.vn/tin-tuc/khac', Url::absolute('khac', 'https://toshiko.vn/tin-tuc/bai-viet'));
        $this->assertSame('https://toshiko.vn/ghe-massage?page=2', Url::absolute('?page=2', 'https://toshiko.vn/ghe-massage'));
        $this->assertSame('https://i.ytimg.com/vi/x/max.jpg', Url::absolute('//i.ytimg.com/vi/x/max.jpg'));
        $this->assertSame('tel:0981580000', Url::absolute('tel:0981580000'));
        $this->assertNull(Url::absolute('javascript:void(0)'));
        $this->assertNull(Url::absolute('data:image/png;base64,AAAA'));
        $this->assertNull(Url::absolute('#danh-gia'));
        $this->assertNull(Url::absolute(''));

        $this->assertSame('https://toshiko.vn/storage/a(1).jpg', Url::asset('/storage/a(1).jpg?v=1790951911'));
        $this->assertSame('https://toshiko.vn/storage/%E1%BA%A2nh%20Blog/a.jpg', Url::asset('/storage/Ảnh Blog/a.jpg'));
        $this->assertSame('https://toshiko.vn/storage/%E1%BA%A2nh%20Blog/a.jpg', Url::asset('https://toshiko.vn/storage/%e1%ba%a2nh%20Blog/a.jpg'));
        $this->assertSame('https://www.youtube.com/embed/abc', Url::link('https://www.youtube.com/embed/abc?si=XwNv7daEkQt'));
        $this->assertSame('https://example.com/a?b=1&v=2', Url::link('https://example.com/a?utm_medium=x&b=1&gclid=z&v=2'));

        $this->assertSame('ghe-massage-toshiko-t90', Url::slug('https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t90/?x=1'));
        $this->assertSame(['ghe-massage', 'ghe-massage-cao-cap'], Url::segments('https://toshiko.vn/ghe-massage/ghe-massage-cao-cap'));
        $this->assertSame('/', Url::path('https://toshiko.vn'));
        $this->assertSame(
            'https://toshiko.vn/ghe-massage?specification%5B%5D=2&page=3',
            Url::withQuery('https://toshiko.vn/ghe-massage', [['specification[]', '2'], ['page', '3']]),
        );
    }

    public function test_text_helpers(): void
    {
        $this->assertSame(27990000, Text::money('27.990.000đ'));
        $this->assertNull(Text::money('Liên hệ'));
        $this->assertSame(30, Text::percent('-30%'));
        $this->assertSame(11450, Text::soldCount('Đã bán 11.450'));
        $this->assertSame(11500, Text::soldCount('Đã bán 11,5k'));
        $this->assertSame(883, Text::soldCount('Đã bán 883'));
        $this->assertNull(Text::soldCount('Chưa có lượt bán'));
        $this->assertSame('2025-06-18', Text::vnDate('Cập nhật 18/06/2025'));
        $this->assertNull(Text::vnDate('Cập nhật 31/02/2025'));
        $this->assertSame(31, Text::firstInt('31 sản phẩm'));
        $this->assertSame('a b c', Text::clean("  a\u{00A0} b\n\tc "));
    }

    public function test_robots_policy(): void
    {
        $robots = RobotsPolicy::fromRobotsTxt(<<<'TXT'
            # comment
            User-agent: *
            Disallow: /feed/
            Disallow: /backend/
            Disallow: /gio-hang
            Disallow: /private/
            Allow: /private/public-file.html
            Allow: /public/assets/

            User-agent: GPTBot
            User-agent: ClaudeBot
            Disallow: /only-for-named-bots

            Sitemap: https://toshiko.vn/sitemap_index.xml
            TXT, 'ToshikoStoreImporter/1.0');

        foreach (['/', '/ghe-massage', '/ghe-massage?specification%5B%5D=2', '/cua-hang/toshiko-nguyen-trai', '/storage/files/a.jpg', '/sitemap.xml', '/only-for-named-bots', '/private/public-file.html'] as $path) {
            $this->assertTrue($robots->isAllowed('https://toshiko.vn'.$path), $path.' should be allowed');
        }

        foreach (['/gio-hang', '/gio-hang/them', '/backend', '/backend/login', '/feed/google-merchant.xml', '/private/x', '/tai-khoan/dang-nhap', '/order-index', '/api/products', '/return-url?x=1'] as $path) {
            $this->assertFalse($robots->isAllowed('https://toshiko.vn'.$path), $path.' should be disallowed');
        }

        // The built-in deny list applies even with an empty robots.txt.
        $this->assertFalse((new RobotsPolicy)->isAllowed('https://toshiko.vn/tai-khoan'));
        $this->assertTrue((new RobotsPolicy)->isAllowed('https://toshiko.vn/tin-tuc'));
    }

    public function test_sitemap_parser(): void
    {
        $parser = new SitemapParser;

        $index = $parser->parseIndex(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
                <sitemap><loc>https://toshiko.vn/sitemap/sitemap-product-0.xml</loc><lastmod>2026-11-28T23:38:54+07:00</lastmod></sitemap>
                <sitemap><loc>https://toshiko.vn/sitemap/sitemap-stores.xml</loc></sitemap>
            </sitemapindex>
            XML);

        $this->assertSame([
            ['loc' => 'https://toshiko.vn/sitemap/sitemap-product-0.xml', 'lastmod' => '2026-11-28T23:38:54+07:00'],
            ['loc' => 'https://toshiko.vn/sitemap/sitemap-stores.xml', 'lastmod' => null],
        ], $index);

        $entries = $parser->parseUrlSet(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
                <url>
                    <loc>https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t90</loc>
                    <lastmod>2026-11-27T10:00:00+07:00</lastmod>
                    <image:image><image:loc>https://toshiko.vn/storage/files/%E1%BA%A2nh/t90.jpeg</image:loc></image:image>
                </url>
                <url><loc>https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t63</loc></url>
                <url><loc>https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t63</loc></url>
            </urlset>
            XML);

        $this->assertCount(2, $entries, 'duplicated <loc> entries are merged');
        $this->assertSame('https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t90', $entries[0]['loc']);
        $this->assertSame('2026-11-27T10:00:00+07:00', $entries[0]['lastmod']);
        $this->assertSame(['https://toshiko.vn/storage/files/%E1%BA%A2nh/t90.jpeg'], $entries[0]['images']);
        $this->assertSame([], $entries[1]['images']);

        $this->expectException(\InvalidArgumentException::class);
        $parser->parseUrlSet('<html><body>not a sitemap');
    }

    /** @return array<string, mixed> */
    private function t90(): array
    {
        return (new ProductPageParser)->parse($this->fixture('product-t90.html'), self::T90_URL);
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/../../Fixtures/toshiko/'.$name);
    }
}
