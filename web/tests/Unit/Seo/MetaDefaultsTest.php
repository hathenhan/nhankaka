<?php

namespace Tests\Unit\Seo;

use App\Enums\RentalUnit;
use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\RentalPlan;
use App\Models\Store;
use App\Services\Catalog\PriceQuote;
use App\Services\Seo\MetaDefaults;
use App\Services\Seo\MetaText;
use App\Support\Seo\SeoData;
use Tests\TestCase;

class MetaDefaultsTest extends TestCase
{
    private const LONG_NAME = 'Ghế massage toàn thân cao cấp Toshiko Imperial Ultra Premium 4D bảo hành chính hãng mười hai năm tại nhà khách hàng';

    private function product(string $name = 'Ghế massage Toshiko T90', array $attributes = []): Product
    {
        $product = Product::make([
            'name' => $name,
            'short_description' => 'Ghế massage trị liệu 4D, con lăn SL-track, túi khí toàn thân.',
            'price' => 27_990_000,
            ...$attributes,
        ]);
        $product->setRelation('category', Category::make(['name' => 'Ghế massage', 'free_shipping' => true]));

        return $product;
    }

    private function assertFits(MetaText $meta): void
    {
        $seo = SeoData::make($meta->title, $meta->description);

        $this->assertLessThanOrEqual(60, mb_strlen($seo->getTitle()), 'title with suffix: '.$seo->getTitle());
        $this->assertLessThanOrEqual(155, mb_strlen($meta->description), 'description: '.$meta->description);
        $this->assertNotSame('', $meta->title);
        $this->assertNotSame('', $meta->description);
        $this->assertDoesNotMatchRegularExpression('/(\s|^)(và|của|cho|với|để|là|–|-|\|)$/u', $meta->title);
        $this->assertDoesNotMatchRegularExpression('/\s$/u', $meta->title);
    }

    public function test_product_with_a_short_name_gets_the_price_in_the_title(): void
    {
        $meta = MetaDefaults::forProduct($this->product(), new PriceQuote(price: 27_990_000));

        $this->assertSame('Ghế massage Toshiko T90 – giá 27,99 triệu', $meta->title);
        $this->assertStringStartsWith('Mua Ghế massage Toshiko T90 chính hãng, giá 27.990.000đ.', $meta->description);
        $this->assertStringContainsString('Miễn phí giao hàng và lắp đặt.', $meta->description);
        $this->assertFits($meta);
    }

    public function test_discount_is_mentioned(): void
    {
        $quote = new PriceQuote(price: 20_000_000, listPrice: 25_000_000, discountPercent: 20);
        $meta = MetaDefaults::forProduct($this->product(), $quote);

        $this->assertStringContainsString('giảm 20%', $meta->description);
    }

    public function test_product_on_request_has_no_price(): void
    {
        $meta = MetaDefaults::forProduct($this->product('Xe nâng điện Toshiko F25', ['price' => 0, 'price_on_request' => true]), PriceQuote::onRequest());

        $this->assertSame('Xe nâng điện Toshiko F25 – liên hệ báo giá tốt', $meta->title);
        $this->assertDoesNotMatchRegularExpression('/\d\.\d{3}|\dđ/u', $meta->description);
        $this->assertStringContainsString('báo giá', $meta->description);
    }

    public function test_long_vietnamese_names_stay_within_limits_and_never_end_on_a_connector_or_number(): void
    {
        $names = [
            self::LONG_NAME,
            'Máy chạy bộ điện đa năng Toshiko Treadmill X99 Pro Max có màn hình cảm ứng 15 inch và 2024 chương trình tập',
            'Bộ pin lithium 48V 560Ah cho xe nâng điện ngồi lái 3 tấn và 2,5 tấn dùng cho kho lạnh',
            str_repeat('Toshiko ', 30),
        ];

        foreach ($names as $name) {
            $product = $this->product($name, ['short_description' => str_repeat('Thiết bị chăm sóc sức khỏe cao cấp, vận hành êm ái, bền bỉ với thời gian. ', 8)]);

            $this->assertFits(MetaDefaults::forProduct($product, new PriceQuote(price: 1_250_000_000)));
            $this->assertFits(MetaDefaults::forProduct($product, PriceQuote::onRequest()));
        }
    }

    public function test_truncate_never_cuts_a_number_from_its_unit(): void
    {
        $this->assertSame('Giá chỉ', MetaDefaults::truncate('Giá chỉ 27,99 triệu đồng', 14));
        $this->assertSame('Ghế massage', MetaDefaults::truncate('Ghế massage và máy chạy bộ', 16));
        $this->assertSame('Ghế massage T90', MetaDefaults::truncate('Ghế massage T90 Pro', 16));
        $this->assertSame('Ngắn', MetaDefaults::truncate('Ngắn', 10));
        $this->assertSame('', MetaDefaults::truncate('Dài', 0));
    }

    public function test_rental_product_title_and_description(): void
    {
        $product = $this->product('Xe nâng điện Toshiko CPD15', ['rental_summary' => 'Thuê theo tháng, giao lắp tận nơi.']);
        $product->setRelation('minRentalPlan', RentalPlan::make([
            'name' => 'Thuê theo tháng', 'unit' => RentalUnit::Month, 'price_per_unit' => 8_500_000, 'includes' => 'Bảo trì, thay pin miễn phí.',
        ]));

        $meta = MetaDefaults::forRentalProduct($product);

        $this->assertStringStartsWith('Cho thuê xe nâng điện Toshiko CPD15', $meta->title);
        $this->assertFits($meta);
        $this->assertStringContainsString('8,5 triệu/tháng', $meta->description);

        $short = $this->product('Máy làm đá T5');
        $short->setRelation('minRentalPlan', RentalPlan::make(['name' => 'Theo ngày', 'unit' => RentalUnit::Day, 'price_per_unit' => 650_000]));

        $this->assertSame('Cho thuê máy làm đá T5 – giá từ 650.000đ/ngày', MetaDefaults::forRentalProduct($short)->title);
    }

    public function test_rental_product_with_long_name_fits(): void
    {
        $product = $this->product(self::LONG_NAME);
        $product->setRelation('minRentalPlan', RentalPlan::make(['name' => 'Tháng', 'unit' => RentalUnit::Month, 'price_per_unit' => 12_000_000]));

        $this->assertFits(MetaDefaults::forRentalProduct($product));
    }

    public function test_category_titles_and_pagination(): void
    {
        $category = Category::make(['name' => 'Ghế massage', 'short_description' => 'Ghế massage toàn thân, 3D và 4D, bảo hành 6 năm.', 'free_shipping' => true]);

        $first = MetaDefaults::forCategory($category);
        $this->assertSame('Ghế massage chính hãng – giá tốt, trả góp 0%', $first->title);
        $this->assertFits($first);

        $third = MetaDefaults::forCategory($category, 3);
        $this->assertStringEndsWith(' – Trang 3', $third->title);
        $this->assertStringStartsWith('Trang 3:', $third->description);
        $this->assertFits($third);

        $long = Category::make(['name' => 'Thiết bị hỗ trợ chức năng cho người cao tuổi và người khuyết tật vận động', 'free_shipping' => false]);
        $this->assertFits(MetaDefaults::forCategory($long, 12));
    }

    public function test_rental_category(): void
    {
        $category = Category::make(['name' => 'Xe nâng điện', 'rental_name' => 'Thuê xe nâng điện', 'rental_short_description' => 'Xe nâng điện ngồi lái và đứng lái cho kho xưởng.']);

        $meta = MetaDefaults::forRentalCategory($category, 2);

        $this->assertStringStartsWith('Thuê xe nâng điện', $meta->title);
        $this->assertStringEndsWith(' – Trang 2', $meta->title);
        $this->assertFits($meta);

        $this->assertStringStartsWith('Thuê xe nâng', MetaDefaults::forRentalCategory(Category::make(['name' => 'Xe nâng']))->title);
    }

    public function test_post_store_page_search_and_home(): void
    {
        $post = Post::make(['title' => 'Hướng dẫn chọn ghế massage phù hợp cho người trên 60 tuổi và người hay đau lưng mỏi cổ', 'excerpt' => '<p>'.str_repeat('Nội dung bài viết hữu ích. ', 12).'</p>']);
        $this->assertFits(MetaDefaults::forPost($post));

        $store = Store::make(['name' => 'Showroom Toshiko Hà Nội', 'address' => '745-747 Quang Trung, Hà Nội', 'phone' => '0981 580 000']);
        $meta = MetaDefaults::forStore($store);
        $this->assertSame('Showroom Toshiko Hà Nội – địa chỉ, giờ mở cửa', $meta->title);
        $this->assertStringContainsString('Hotline 0981 580 000.', $meta->description);
        $this->assertFits($meta);

        $page = Page::make(['title' => 'Chính sách bảo hành', 'content' => '<p>Bảo hành chính hãng tại nhà trên toàn quốc.</p>']);
        $this->assertSame('Chính sách bảo hành', MetaDefaults::forPage($page)->title);
        $this->assertFits(MetaDefaults::forPage($page));

        $search = MetaDefaults::forSearch('  ghế   massage <b>4D</b> '.str_repeat('x', 100));
        $this->assertFits($search);
        $this->assertStringNotContainsString('<b>', $search->description);
        $this->assertSame('Tìm kiếm sản phẩm', MetaDefaults::forSearch('   ')->title);

        $home = MetaDefaults::home();
        $this->assertFits($home);
        $this->assertSame('Ghế massage, máy chạy bộ, xe nâng điện chính hãng', $home->title);
    }

    public function test_a_name_too_long_for_the_suffix_drops_the_suffix_instead_of_words(): void
    {
        // 54 characters: no candidate fits with " | Toshiko", the name alone fits in 60.
        $name = 'Ghế massage toàn thân Toshiko Imperial 4D Premium 2025';
        $meta = MetaDefaults::forProduct($this->product($name), new PriceQuote(price: 89_000_000));

        $this->assertSame($name, $meta->title);
        $this->assertSame($name, SeoData::make($meta->title)->getTitle());

        // Longer than 60 on its own: the full name is kept for og:title, the <title> is cut cleanly.
        $long = 'Bộ pin lithium 48V 560Ah cho xe nâng điện ngồi lái 3 tấn và 2,5 tấn dùng cho kho lạnh';
        $meta = MetaDefaults::forProduct($this->product($long), PriceQuote::onRequest());
        $seo = SeoData::make($meta->title);

        $this->assertSame($long, $meta->title);
        $this->assertSame('Bộ pin lithium 48V 560Ah cho xe nâng điện ngồi lái 3 tấn', $seo->getTitle());
        $this->assertSame($long, $seo->getSocialTitle());

        // A long post title: same rule.
        $post = Post::make(['title' => 'Nghỉ ngơi giữa các buổi tập: Cách xếp lịch và nhận biết tập quá sức', 'excerpt' => 'Nội dung.']);
        $this->assertSame('Nghỉ ngơi giữa các buổi tập: Cách xếp lịch', SeoData::make(MetaDefaults::forPost($post)->title)->getTitle());
    }

    public function test_rental_titles_keep_brands_and_models_capitalised(): void
    {
        $plan = RentalPlan::make(['name' => 'Tháng', 'unit' => RentalUnit::Month, 'price_per_unit' => 9_500_000]);

        $generic = $this->product('Xe nâng tay điện 2 tấn');
        $generic->setRelation('minRentalPlan', $plan);
        $this->assertMatchesRegularExpression('/^(Cho t|T)huê xe nâng tay điện 2 tấn/u', MetaDefaults::forRentalProduct($generic)->title);

        $brand = $this->product('Heli CPD20 xe nâng điện');
        $brand->setRelation('minRentalPlan', $plan);
        $this->assertMatchesRegularExpression('/^(Cho t|T)huê Heli CPD20/u', MetaDefaults::forRentalProduct($brand)->title);

        // The category's first word counts as generic too.
        $robot = $this->product('Robot vệ sinh sàn công nghiệp');
        $robot->setRelation('category', Category::make(['name' => 'Robot vệ sinh']));
        $robot->setRelation('minRentalPlan', $plan);
        $this->assertMatchesRegularExpression('/^(Cho t|T)huê robot vệ sinh sàn/u', MetaDefaults::forRentalProduct($robot)->title);

        $category = Category::make(['name' => 'Xe nâng Toshiko']);
        $this->assertStringStartsWith('Thuê xe nâng Toshiko', MetaDefaults::forRentalCategory($category)->title);
    }
}
