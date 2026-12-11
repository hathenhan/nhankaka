<?php

namespace Database\Seeders;

use App\Enums\BannerPlacement;
use App\Enums\CouponScope;
use App\Enums\CouponType;
use App\Enums\InstallmentType;
use App\Models\Banner;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\InstallmentPlan;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\Store;
use App\Support\Provinces;
use App\Support\Vn;
use Database\Seeders\Support\Snapshot;
use Database\Seeders\Support\StoreCopy;
use Illuminate\Database\Seeder;

/**
 * Stores, CMS pages, blog, banners, a running flash sale, sample coupons and the instalment
 * conversion table. Stores, pages and posts come from the toshiko.vn snapshot; the text of
 * pages, posts and blog categories from their rewrite overlays (Snapshot::rewrite) when present, and store
 * descriptions are written from each store's own fields (StoreCopy), so the new store does not
 * repeat toshiko.vn's text.
 */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        // Before any write: validates every overlay and fails when SEED_REQUIRE_REWRITE is on.
        $missing = [
            'pages' => Snapshot::missingRewrites('pages', array_column(Snapshot::read('pages'), 'slug')),
            'posts' => Snapshot::missingRewrites('posts', array_column(Snapshot::read('posts'), 'slug')),
            'post_categories' => Snapshot::missingRewrites('post_categories', array_column(Snapshot::read('post_categories'), 'slug')),
        ];

        $unmapped = $this->stores();
        $this->pages();
        $this->blog();
        $this->banners();
        $this->flashSale();
        $this->coupons();
        $this->installments();

        $this->command?->info('Đã nạp nội dung: cửa hàng, trang, bài viết, banner, flash sale, mã giảm giá, trả góp.');

        Snapshot::warnMissingRewrites($this->command, 'pages', $missing['pages'], count(Snapshot::read('pages')));
        Snapshot::warnMissingRewrites($this->command, 'posts', $missing['posts'], count(Snapshot::read('posts')));
        Snapshot::warnMissingRewrites($this->command, 'post_categories', $missing['post_categories'], count(Snapshot::read('post_categories')));

        if ($unmapped > 0) {
            $this->command?->warn("{$unmapped} cửa hàng chưa xác định được tỉnh/thành (province_code để trống).");
        }
    }

    /**
     * @return int number of stores whose province could not be mapped
     */
    private function stores(): int
    {
        $unmapped = 0;

        foreach (Snapshot::read('stores') as $index => $row) {
            $province = Provinces::fromLegacyName($row['province'] ?? null);
            $unmapped += $province === null ? 1 : 0;
            $phone = Vn::normalizePhone($row['phone'] ?? null) ?? ($row['phone'] ?: null);

            Store::query()->updateOrCreate(['slug' => $row['slug']], [
                'name' => $row['name'],
                'type' => $row['type'] === 'showroom' ? 'showroom' : 'dealer',
                'region' => $row['region'],
                'province_code' => $province,
                'address' => $row['address'],
                'phone' => $phone,
                'opening_hours' => $row['opening_hours'] ?: null,
                'latitude' => $row['latitude'],
                'longitude' => $row['longitude'],
                'map_url' => $row['map_url'] ?: null,
                'image_path' => Snapshot::image($row['image'] ?? null),
                // Written from the store's own fields: the snapshot description is toshiko.vn's text.
                'description' => StoreCopy::describe([
                    'slug' => $row['slug'],
                    'name' => $row['name'],
                    'type' => $row['type'],
                    'address' => $row['address'],
                    'province' => Provinces::name($province),
                    'phone' => $phone,
                    'opening_hours' => $row['opening_hours'] ?: null,
                ]),
                'is_active' => true,
                'sort_order' => $row['sort_order'] ?? $index,
            ]);
        }

        return $unmapped;
    }

    private function pages(): void
    {
        $slugs = [];

        foreach (Snapshot::read('pages') as $index => $row) {
            $slugs[] = $row['slug'];
            $rewrite = Snapshot::rewrite('pages', $row['slug']);

            Page::query()->updateOrCreate(['slug' => $row['slug']], [
                'title' => Snapshot::rewriteText($rewrite, 'title', $row['title']) ?? $row['title'],
                'content' => $this->rewrittenHtml($rewrite, $row['content_html']),
                'footer_group' => $row['footer_group'] ?: null,
                'meta_title' => Snapshot::rewriteText($rewrite, 'meta_title', $row['meta_title'] ?: null),
                'meta_description' => Snapshot::rewriteText($rewrite, 'meta_description', $row['meta_description'] ?: null),
                'is_active' => true,
                'sort_order' => $row['sort_order'] ?? ($index + 1) * 10,
            ]);
        }

        $hasAbout = in_array('gioi-thieu', $slugs, true) || in_array('gioi-thieu-toshiko-viet-nam', $slugs, true);

        foreach (require database_path('seeders/data/content/pages.php') as $page) {
            if ($page['slug'] === 'gioi-thieu' && $hasAbout) {
                continue;
            }

            Page::query()->updateOrCreate(['slug' => $page['slug']], [
                'title' => $page['title'],
                'content' => $page['content'],
                'footer_group' => $page['footer_group'],
                'meta_title' => $page['meta_title'],
                'meta_description' => $page['meta_description'],
                'is_active' => true,
                'sort_order' => $page['sort_order'],
            ]);
        }
    }

    private function blog(): void
    {
        $categories = [];

        foreach (Snapshot::read('post_categories') as $index => $row) {
            $rewrite = Snapshot::rewrite('post_categories', $row['slug']);

            $categories[$row['slug']] = PostCategory::query()->updateOrCreate(['slug' => $row['slug']], [
                'name' => $row['name'],
                'description' => Snapshot::rewriteText($rewrite, 'description', $row['description'] ?: null),
                'meta_title' => Snapshot::rewriteText($rewrite, 'meta_title', $row['meta_title'] ?: null),
                'meta_description' => Snapshot::rewriteText($rewrite, 'meta_description', $row['meta_description'] ?: null),
                'sort_order' => $row['sort_order'] ?? ($index + 1) * 10,
                'is_active' => true,
            ]);
        }

        foreach (Snapshot::read('posts') as $row) {
            $rewrite = Snapshot::rewrite('posts', $row['slug']);

            Post::query()->updateOrCreate(['slug' => $row['slug']], [
                'post_category_id' => ($categories[$row['category_slug']] ?? null)?->id,
                'title' => Snapshot::rewriteText($rewrite, 'title', $row['title']) ?? $row['title'],
                'excerpt' => Snapshot::rewriteText($rewrite, 'excerpt', $row['excerpt'] ?: null),
                'content' => $this->rewrittenHtml($rewrite, $row['content_html']),
                'image_path' => Snapshot::image($row['cover_image'] ?? null),
                'author_name' => 'Toshiko',
                'is_published' => true,
                'published_at' => $row['published_at'],
                'meta_title' => Snapshot::rewriteText($rewrite, 'meta_title', $row['meta_title'] ?: null),
                'meta_description' => Snapshot::rewriteText($rewrite, 'meta_description', $row['meta_description'] ?: null),
                'source_url' => $row['source_url'] ?? null,
            ]);
        }
    }

    /**
     * The overlay's content_html when it has one, else the snapshot HTML. The column is not
     * nullable: an emptied overlay falls back to the snapshot.
     *
     * @param  array<string, mixed>|null  $rewrite
     */
    private function rewrittenHtml(?array $rewrite, ?string $snapshotHtml): string
    {
        $html = Snapshot::rewriteText($rewrite, 'content_html', null);

        return (string) ($html !== null ? Snapshot::rewriteHtml($html) : null) ?: (string) Snapshot::html($snapshotHtml);
    }

    private function banners(): void
    {
        $banners = [
            [BannerPlacement::HomeHero, 'Ghế massage Toshiko', 'Trả góp 0% – Giao lắp miễn phí toàn quốc', 'hero-ghe-massage', '/ghe-massage'],
            [BannerPlacement::HomeHero, 'Thuê thiết bị kho xưởng', 'Xe nâng điện, máy làm đá, pin xe nâng theo tháng', 'hero-cho-thue-thiet-bi', '/thue-xe-nang-dien'],
            [BannerPlacement::HomeHero, 'Máy chạy bộ tại nhà', 'Chạy êm, bền, bảo hành dài hạn', 'hero-may-chay-bo', '/may-chay-bo'],
            [BannerPlacement::HomeMid, 'Ưu đãi máy massage', 'Dụng cụ tập, đai massage từ 299.000đ', 'mid-uu-dai', '/may-massage'],
        ];

        foreach ($banners as $index => [$placement, $title, $subtitle, $file, $link]) {
            Banner::query()->updateOrCreate(['placement' => $placement->value, 'title' => $title], [
                'subtitle' => $subtitle,
                'image_path' => "/images/demo/banners/{$file}.webp",
                'mobile_image_path' => "/images/demo/banners/{$file}-mobile.webp",
                'link_url' => $link,
                'is_active' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
        }
    }

    /**
     * An active flash sale on six imported products, ending a week after seeding.
     */
    private function flashSale(): void
    {
        $sale = FlashSale::query()->updateOrCreate(['name' => 'Flash Sale tuần này'], [
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(7),
            'is_active' => true,
        ]);

        $products = Product::query()
            ->where('is_demo', false)
            ->where('price_on_request', false)
            ->where('price', '>=', 3_000_000)
            ->orderByDesc('is_hot_sale')
            ->orderBy('id')
            ->limit(6)
            ->get();

        foreach ($products as $product) {
            $salePrice = (int) (floor($product->price * 0.92 / 10_000) * 10_000);

            $sale->items()->updateOrCreate(['product_id' => $product->id], [
                'sale_price' => $salePrice,
                'quantity_limit' => 30,
            ]);
        }
    }

    private function coupons(): void
    {
        Coupon::query()->updateOrCreate(['code' => 'CHAOMUNG'], [
            'description' => 'Giảm 5% (tối đa 500.000đ) cho đơn hàng từ 5.000.000đ',
            'type' => CouponType::Percent->value,
            'value' => 5,
            'max_discount' => 500_000,
            'min_order_amount' => 5_000_000,
            'scope' => CouponScope::All->value,
            'is_active' => true,
        ]);

        Coupon::query()->updateOrCreate(['code' => 'FREESHIP200'], [
            'description' => 'Giảm 200.000đ phí vận chuyển cho đơn hàng từ 2.000.000đ',
            'type' => CouponType::Fixed->value,
            'value' => 200_000,
            'min_order_amount' => 2_000_000,
            'scope' => CouponScope::All->value,
            'is_active' => true,
        ]);
    }

    private function installments(): void
    {
        $plans = [
            ['Thẻ tín dụng', InstallmentType::CreditCard, 3, 0, 0.0, 0],
            ['Thẻ tín dụng', InstallmentType::CreditCard, 6, 0, 1.5, 0],
            ['Thẻ tín dụng', InstallmentType::CreditCard, 9, 0, 3.0, 0],
            ['Thẻ tín dụng', InstallmentType::CreditCard, 12, 0, 4.5, 0],
            ['HD SAISON', InstallmentType::FinanceCompany, 6, 1.1, 0.0, 20],
            ['HD SAISON', InstallmentType::FinanceCompany, 12, 1.3, 0.0, 20],
            ['Home Credit', InstallmentType::FinanceCompany, 6, 1.2, 0.0, 20],
        ];

        foreach ($plans as $index => [$provider, $type, $tenor, $interest, $fee, $down]) {
            InstallmentPlan::query()->updateOrCreate(['provider' => $provider, 'tenor_months' => $tenor], [
                'type' => $type->value,
                'interest_rate_percent' => $interest,
                'fee_percent' => $fee,
                'min_amount' => 3_000_000,
                'max_amount' => null,
                'min_down_payment_percent' => $down,
                'is_active' => true,
                'sort_order' => ($index + 1) * 10,
            ]);
        }
    }
}
