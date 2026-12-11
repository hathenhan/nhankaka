<?php

namespace Tests\Feature\Seed;

use App\Enums\BannerPlacement;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\InstallmentPlan;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\Store;
use App\Support\Routing\SlugResolver;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Support\Snapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * `migrate:fresh --seed` must give a complete, browsable store, and running it again must not
 * change anything. The seeders run once per test method (about ten seconds each), so every
 * method asserts a whole area.
 */
class StoreSeedTest extends TestCase
{
    use RefreshDatabase;

    private const ROOTS = [
        'ghe-massage', 'may-chay-bo', 'xe-dap-tap', 'may-massage', 'phong-xong-hoi', 'thiet-bi-ho-tro',
        'dung-cu-the-thao', 'may-lam-da', 'xe-nang-dien', 'pin-xe-nang',
    ];

    private const RENTAL_ROOTS = [
        'may-lam-da' => 'thue-may-lam-da',
        'xe-nang-dien' => 'thue-xe-nang-dien',
        'pin-xe-nang' => 'thue-pin-xe-nang',
    ];

    private string $rewriteDir;

    protected function setUp(): void
    {
        parent::setUp();

        // The rewrite overlays under database/seeders/data/rewrite are being written while this
        // suite runs: seed from the snapshot only (overlays have their own RewriteOverlaySeedTest).
        $this->rewriteDir = sys_get_temp_dir().'/store-seed-no-rewrite-'.bin2hex(random_bytes(6));
        mkdir($this->rewriteDir);
        config(['site.seed.rewrite_path' => $this->rewriteDir, 'site.seed.require_rewrite' => false]);
        Snapshot::flush();
    }

    protected function tearDown(): void
    {
        @rmdir($this->rewriteDir);
        Snapshot::flush();

        parent::tearDown();
    }

    public function test_seeding_an_empty_database_builds_the_whole_catalogue(): void
    {
        $this->seed(DatabaseSeeder::class);

        $roots = Category::query()->roots()->get()->keyBy('slug');
        $this->assertEqualsCanonicalizing(self::ROOTS, $roots->keys()->all());

        foreach ($roots as $root) {
            $count = Product::query()->active()->inCategory($root)->count();
            $this->assertGreaterThanOrEqual(3, $count, "{$root->slug} has only {$count} active products");
        }

        $this->assertSame(2, Product::query()->where('price_on_request', true)->count());

        foreach (Product::query()->with(['category.parent', 'images'])->get() as $product) {
            $this->assertNotNull($product->category, $product->slug.' has no category');
            $this->assertTrue($product->price > 0 || $product->price_on_request, $product->slug.' has no price');
            $this->assertGreaterThan(0, $product->images->count(), $product->slug.' has no image');
            $this->assertSame(1, $product->images->where('is_primary', true)->count(), $product->slug.' needs exactly one primary image');
            $this->assertNotEmpty(trim((string) $product->short_description), $product->slug.' has no short description');
            $description = (string) $product->short_description;
            $this->assertFalse(! preg_match('/[.!?](\s|$)/u', $description) && substr_count($description, ',') > 6, $product->slug.' still has a keyword-list description');
        }

        $this->assertSame(64, Product::query()->where('is_demo', false)->count());
        $this->assertSame(0, Product::query()->where('is_demo', false)->where('allows_rental', true)->count());

        foreach (self::RENTAL_ROOTS as $rootSlug => $rentalSlug) {
            $root = $roots[$rootSlug];
            $this->assertSame($rentalSlug, $root->rental_slug);
            $rentable = Product::query()->rentable()->inCategory($root)->count();
            $this->assertGreaterThanOrEqual(4, $rentable, "{$rootSlug} has only {$rentable} rentable products");
        }

        // Child categories: only those without products may be off.
        foreach (Category::query()->whereNotNull('parent_id')->get() as $child) {
            $has = Product::query()->active()->inCategory($child)->exists();
            $this->assertSame($has, $child->is_active, "{$child->slug}: is_active must follow its products");
        }

        // Filter groups exist for every root, options are attached to products.
        foreach ($roots as $root) {
            if ($root->slug !== 'dung-cu-the-thao') {
                $this->assertGreaterThan(0, $root->filterGroups()->count(), "{$root->slug} has no filter groups");
            }
        }

        $this->assertGreaterThan(0, DB::table('filter_option_product')->count());
        $this->assertGreaterThan(0, DB::table('category_product')->count());
        $this->assertSame(6, DB::table('product_variants')->count());
    }

    public function test_seeding_twice_changes_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $before = $this->rowCounts();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($before, $this->rowCounts());
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_every_url_resolves_and_no_slug_collides(): void
    {
        $this->seed(DatabaseSeeder::class);

        $resolver = app(SlugResolver::class);
        $seen = [];

        foreach (Category::query()->roots()->get() as $root) {
            $resolved = $resolver->resolveRoot($root->slug);
            $this->assertNotNull($resolved, "/{$root->slug} does not resolve");
            $this->assertSame('category', $resolved->type);
            $this->assertTrue($resolved->model->is($root));
            $this->assertSame('/'.$root->slug, $root->url);
            $this->assertFalse($resolver->isRootSlugTaken($root->slug, $root), "{$root->slug} collides with another root-level slug");
            $this->assertArrayNotHasKey($root->slug, $seen);
            $seen[$root->slug] = true;

            if ($root->rental_slug !== null) {
                $rental = $resolver->resolveRoot($root->rental_slug);
                $this->assertNotNull($rental, "/{$root->rental_slug} does not resolve");
                $this->assertSame('rental', $rental->type);
                $this->assertTrue($rental->model->is($root));
                $this->assertArrayNotHasKey($root->rental_slug, $seen);
                $seen[$root->rental_slug] = true;
            }
        }

        foreach (Page::query()->get() as $page) {
            $resolved = $resolver->resolveRoot($page->slug);
            $this->assertNotNull($resolved, "/{$page->slug} does not resolve");
            $this->assertSame('page', $resolved->type);
            $this->assertArrayNotHasKey($page->slug, $seen, "page {$page->slug} collides with a category");
            $seen[$page->slug] = true;
        }

        foreach (Category::query()->whereNotNull('parent_id')->with('parent')->get() as $child) {
            $this->assertSame('/'.$child->parent->slug.'/'.$child->slug, $child->url);
            $this->assertFalse($resolver->isChildSlugTaken($child->parent, $child->slug, $child), "child {$child->slug} collides with a product");
        }

        foreach (Product::query()->with('category.parent')->get() as $product) {
            $root = $product->category->parent ?? $product->category;
            $this->assertSame('/'.$root->slug.'/'.$product->slug, $product->url);
            $this->assertFalse($resolver->isChildSlugTaken($root, $product->slug, $product), "product {$product->slug} collides under /{$root->slug}");
            $this->assertMatchesRegularExpression('#^[a-z0-9-]+$#', $product->slug);

            if ($product->allows_rental && $product->activeRentalPlans()->exists()) {
                $this->assertSame('/'.$root->rental_slug.'/'.$product->slug, $product->rental_url);
            } else {
                $this->assertNull($product->rental_url);
            }
        }

        $postCategorySlugs = PostCategory::query()->pluck('slug')->all();

        foreach (Post::query()->get() as $post) {
            $this->assertNotContains($post->slug, $postCategorySlugs, "post {$post->slug} collides with a post category");
            $this->assertSame('/tin-tuc/'.$post->slug, $post->url);
        }

        $this->assertSame(Store::query()->count(), Store::query()->distinct()->count('slug'));

        foreach (Store::query()->get() as $store) {
            $this->assertSame('/cua-hang/'.$store->slug, $store->url);
        }
    }

    public function test_html_fields_carry_no_script_and_internal_links_are_relative(): void
    {
        $this->seed(DatabaseSeeder::class);

        $html = [
            'products.description' => Product::query()->pluck('description'),
            'products.rental_terms' => Product::query()->pluck('rental_terms'),
            'categories.content' => Category::query()->pluck('content'),
            'categories.rental_content' => Category::query()->pluck('rental_content'),
            'pages.content' => Page::query()->pluck('content'),
            'posts.content' => Post::query()->pluck('content'),
        ];

        foreach ($html as $field => $values) {
            foreach ($values as $value) {
                $this->assertDoesNotMatchRegularExpression('/<\s*(script|iframe|style)\b|\son[a-z]+\s*=|javascript:/i', (string) $value, "{$field} holds active content");
            }
        }

        // Links to a product, category, post, page or store of the new store are not absolute any more.
        foreach (Product::query()->pluck('description') as $value) {
            $this->assertDoesNotMatchRegularExpression('#href="https?://(www\.)?toshiko\.vn/(ghe-massage|may-chay-bo|xe-dap-tap|thiet-bi-ho-tro|phong-xong-hoi)(/[a-z0-9-]+)?"#', (string) $value);
        }

        // Local copies of imported images are referenced without the host of the seeding machine.
        $appUrl = preg_quote(rtrim((string) config('app.url'), '/'), '#');
        $local = 0;

        foreach (Product::query()->pluck('description') as $value) {
            $this->assertDoesNotMatchRegularExpression('#src="'.$appUrl.'/#', (string) $value, 'description image carries the APP_URL host');
            $local += preg_match_all('#src="/storage/import/toshiko/#', (string) $value);
        }

        if (is_dir(storage_path('app/public/import/toshiko'))) {
            $this->assertGreaterThan(0, $local, 'downloaded images are used in descriptions');
        }

        $p = Product::query()->where('slug', 'xe-dap-tap-toshiko-x11')->firstOrFail();
        $this->assertStringContainsString('href="/xe-dap-tap/xe-dap-tap-toshiko-x11"', (string) $p->description);
        $this->assertStringNotContainsString(', xe đạp tập thể dục tại nhà, xe đạp trong nhà', (string) $p->short_description);
    }

    public function test_root_categories_carry_seo_copy(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (Category::query()->roots()->get() as $root) {
            $this->assertNotEmpty($root->short_description, $root->slug);
            $this->assertMatchesRegularExpression('#<h2>.*<p>#s', (string) $root->content);
            $this->assertBetween(350, 600, $this->words($root->content), "{$root->slug} content word count");
            $this->assertBetween(4, 6, count($root->faqs ?? []), "{$root->slug} faqs");
            $this->assertLessThanOrEqual(60, mb_strlen((string) $root->meta_title), "{$root->slug} meta_title");
            $this->assertLessThanOrEqual(155, mb_strlen((string) $root->meta_description), "{$root->slug} meta_description");
            $this->assertNotEmpty($root->meta_title);
            $this->assertNotEmpty($root->meta_description);

            foreach ($root->faqs as $faq) {
                $this->assertNotEmpty($faq['q']);
                $this->assertNotEmpty($faq['a']);
            }

            if ($root->rental_slug !== null) {
                $this->assertNotEmpty($root->rental_name);
                $this->assertNotEmpty($root->rental_short_description);
                $this->assertBetween(300, 500, $this->words($root->rental_content), "{$root->slug} rental content word count");
                $this->assertGreaterThanOrEqual(4, count($root->rental_faqs ?? []));
                $this->assertLessThanOrEqual(60, mb_strlen((string) $root->rental_meta_title));
                $this->assertLessThanOrEqual(155, mb_strlen((string) $root->rental_meta_description));
            } else {
                $this->assertNull($root->rental_content);
            }
        }

        // Home tiles: every health root has its own cut-out artwork (not a product's banner image).
        foreach (Category::query()->roots()->where('nav_group', 'health')->get() as $root) {
            $this->assertNotEmpty($root->image_path, "{$root->slug} has no tile image");
        }

        // Cards use the live site's thumbnail (a clean cut-out), not the first gallery banner.
        $t63 = Product::query()->where('slug', 'ghe-massage-toshiko-t63')->firstOrFail();
        $this->assertStringContainsString('ghe-massage-toshiko-t63.jpg', $this->sourceOf((string) $t63->primaryImagePath()));

        foreach (Category::query()->whereNotNull('parent_id')->get() as $child) {
            $this->assertNotEmpty($child->short_description, $child->slug);
            $this->assertLessThanOrEqual(60, mb_strlen((string) $child->meta_title), $child->slug);
            $this->assertLessThanOrEqual(155, mb_strlen((string) $child->meta_description), $child->slug);
        }
    }

    public function test_production_seed_without_demo_products(): void
    {
        // Read from config('site.seed.demo'), not env(): env() is blind to .env after config:cache.
        config(['site.seed.demo' => false]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, Product::query()->where('is_demo', true)->count());
        $this->assertGreaterThan(50, Product::query()->count());
    }

    public function test_demo_products_are_marked_and_complete(): void
    {
        $this->seed(DatabaseSeeder::class);

        $demo = Product::query()->where('is_demo', true)->with(['category', 'specs', 'rentalPlans', 'filterOptions', 'images'])->get();
        $this->assertCount(37, $demo);

        $this->assertSame(8, $demo->filter(fn (Product $p) => str_starts_with($p->slug, 'may-lam-da'))->count());

        foreach ($demo as $product) {
            $this->assertStringEndsWith('(Sản phẩm mẫu – cập nhật thông số thực tế trước khi mở bán.)', (string) $product->short_description);
            $this->assertNull($product->brand_id);
            $this->assertBetween(10, 15, $product->specs->count(), $product->slug.' spec rows');
            $this->assertStringStartsWith('/images/demo/', $product->images->first()->path);
            $this->assertFileExists(public_path($product->images->first()->path));
            $this->assertLessThan(6 * 1024, filesize(public_path($product->images->first()->path)));
            $this->assertGreaterThanOrEqual(3, $product->faqs()->count());
            $this->assertNotEmpty($product->highlights);

            if ($product->category->slug !== 'dung-cu-the-thao') {
                $this->assertGreaterThan(0, $product->filterOptions->count(), $product->slug.' has no filter option');
            }

            if ($product->allows_rental) {
                $this->assertGreaterThan(0, $product->rentalPlans->where('is_active', true)->count());
                $this->assertNotNull($product->rental_summary);

                foreach ($product->rentalPlans as $plan) {
                    $this->assertGreaterThan(0, $plan->price_per_unit);
                    $this->assertGreaterThan(0, $plan->deposit_amount);
                    $this->assertNull($plan->delivery_fee);
                }
            }
        }

        $forklifts = $demo->filter(fn (Product $p) => str_starts_with($p->slug, 'xe-nang-'));
        $this->assertCount(9, $forklifts);
        $this->assertSame(2, $forklifts->where('price_on_request', true)->count());

        foreach ($forklifts as $forklift) {
            $units = $forklift->rentalPlans->pluck('unit')->map->value->all();
            $this->assertContains('day', $units);
            $this->assertContains('month', $units);
        }

        $ice = $demo->filter(fn (Product $p) => str_starts_with($p->slug, 'may-lam-da'));

        foreach ($ice as $machine) {
            $this->assertSame(['month'], $machine->rentalPlans->pluck('unit')->map->value->unique()->values()->all());
        }

        // Batteries are compatible with forklifts of the same voltage only.
        $battery = Product::query()->where('slug', 'pin-lithium-xe-nang-80v-400ah-bat-l80-400')->with('compatibleProducts')->firstOrFail();
        $this->assertSame(['xe-nang-dien-ngoi-lai-3-5-tan-flt-sd35'], $battery->compatibleProducts->pluck('slug')->all());

        $lead = Product::query()->where('slug', 'binh-ac-quy-xe-nang-48v-500ah-bat-a48-500')->with('compatibleProducts')->firstOrFail();
        $this->assertGreaterThanOrEqual(4, $lead->compatibleProducts->count());
    }

    public function test_content_stores_blog_banners_and_promotions(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(127, Store::query()->count());
        $this->assertSame(0, Store::query()->whereNull('province_code')->count());
        $this->assertSame(3, Store::query()->whereNull('latitude')->count());
        $this->assertSame('ho-chi-minh', Store::query()->where('slug', 'toshiko-vung-tau')->value('province_code'));

        $pages = Page::query()->pluck('footer_group', 'slug');
        foreach (['chinh-sach-cho-thue', 'dieu-khoan-su-dung', 'chinh-sach-bao-hanh', 'huong-dan-tra-gop'] as $slug) {
            $this->assertTrue($pages->has($slug), "page {$slug} missing");
            $this->assertNotNull($pages[$slug], "page {$slug} has no footer group");
        }

        $this->assertSame(24, Post::query()->where('is_published', true)->count());
        $this->assertSame(8, PostCategory::query()->count());

        $hero = Banner::query()->where('placement', BannerPlacement::HomeHero->value)->get();
        $this->assertCount(3, $hero);
        $this->assertCount(1, Banner::query()->where('placement', BannerPlacement::HomeMid->value)->get());

        foreach (Banner::query()->get() as $banner) {
            $this->assertFileExists(public_path($banner->image_path));
            $this->assertFileExists(public_path($banner->mobile_image_path));
        }

        $sale = FlashSale::query()->with('items')->firstOrFail();
        $this->assertTrue($sale->is_active);
        $this->assertCount(6, $sale->items);
        $this->assertTrue($sale->ends_at->between(now()->addDays(6), now()->addDays(8)));

        foreach ($sale->items as $item) {
            $this->assertLessThan(Product::query()->findOrFail($item->product_id)->price, $item->sale_price);
        }

        $welcome = Coupon::query()->where('code', 'CHAOMUNG')->firstOrFail();
        $this->assertSame(5, $welcome->value);
        $this->assertSame(500_000, $welcome->max_discount);
        $this->assertSame(5_000_000, $welcome->min_order_amount);
        $this->assertSame(200_000, Coupon::query()->where('code', 'FREESHIP200')->value('value'));

        $plans = InstallmentPlan::query()->get();
        $this->assertCount(7, $plans);
        $this->assertSame([0.0, 1.5, 3.0, 4.5], $plans->where('provider', 'Thẻ tín dụng')->sortBy('tenor_months')->pluck('fee_percent')->all());
        $this->assertSame([3, 6, 9, 12], $plans->where('provider', 'Thẻ tín dụng')->pluck('tenor_months')->sort()->values()->all());
        $this->assertSame(3_000_000, $plans->min('min_amount'));
    }

    private function words(?string $html): int
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) preg_replace('#</?(p|li|ul|h\d)>#', ' ', (string) $html))));

        return count(explode(' ', $text));
    }

    /** The remote URL of a stored image path (downloaded files are mapped back through image-map.json). */
    private function sourceOf(string $path): string
    {
        $map = json_decode((string) file_get_contents(database_path('seeders/data/toshiko/image-map.json')), true);

        return (string) (array_search($path, (array) $map, true) ?: $path);
    }

    private function assertBetween(int $min, int $max, int $actual, string $message = ''): void
    {
        $this->assertGreaterThanOrEqual($min, $actual, $message);
        $this->assertLessThanOrEqual($max, $actual, $message);
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];

        // Portable table list (the suite also runs on MariaDB).
        $tables = array_diff(array_column(Schema::getTables(), 'name'), ['migrations', 'sqlite_sequence', 'cache', 'cache_locks']);
        sort($tables);

        foreach ($tables as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
