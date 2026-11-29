<?php

namespace Tests\Feature\Seed;

use App\Services\Import\Toshiko\ImageDownloader;
use App\Services\Import\Toshiko\SnapshotStore;
use App\Services\Import\Toshiko\SnapshotValidator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * End-to-end run of both commands against a small fake copy of toshiko.vn built from the fixtures.
 * No real network access and no real sleeping.
 */
class ToshikoSnapshotCommandTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private string $workDir;

    private string $dataDir;

    private string $cacheDir;

    /** @var array<string, mixed> path prefix → response that replaces the fake site's answer */
    private array $overrides = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->workDir = sys_get_temp_dir().'/toshiko-command-'.bin2hex(random_bytes(6));
        $this->dataDir = $this->workDir.'/data';
        $this->cacheDir = $this->workDir.'/cache';

        Sleep::fake();
        Http::preventStrayRequests();
        $this->fakeSite();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->workDir);

        parent::tearDown();
    }

    public function test_snapshot_writes_valid_seed_files(): void
    {
        $this->artisan('toshiko:snapshot', ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--posts' => 2])
            ->expectsOutputToContain('Snapshot is valid.')
            ->assertSuccessful();

        $store = new SnapshotStore($this->dataDir);

        foreach (['categories', 'products', 'stores', 'pages', 'post_categories', 'posts', 'meta'] as $file) {
            $this->assertTrue($store->exists($file), $file.' was not written');
        }

        // Pretty-printed UTF-8 with unescaped unicode and slashes.
        $raw = (string) file_get_contents($store->path('products'));
        $this->assertStringContainsString("\n    {\n        \"name\": \"Ghế massage trị liệu 4D Toshiko T90\"", $raw);
        $this->assertStringContainsString('"source_url": "https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t90"', $raw);
        $this->assertStringNotContainsString('\u', $raw);
        $this->assertStringNotContainsString('\/', $raw);

        $this->assertSame(['errors' => []], array_intersect_key((new SnapshotValidator($store))->validate(), ['errors' => true]));

        // Never fetched: cart, account, admin, API, feeds.
        Http::assertNotSent(fn (Request $request): bool => (bool) preg_match('#toshiko\.vn/(backend|gio-hang|tai-khoan|order-index|api|feed)#', $request->url()));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://toshiko.vn/robots.txt');
    }

    public function test_snapshot_products_are_enriched_from_the_listings(): void
    {
        $this->artisan('toshiko:snapshot', ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--posts' => 2])->assertSuccessful();

        $store = new SnapshotStore($this->dataDir);
        $products = array_column($store->read('products'), null, 'slug');

        $this->assertSame(['ghe-massage-toshiko-t90', 'ghe-nang-ha-da-nang-toshiko-p1'], array_keys($products));

        $t90 = $products['ghe-massage-toshiko-t90'];
        $this->assertSame(27990000, $t90['price']);
        $this->assertSame(39990000, $t90['list_price']);
        $this->assertSame('ghe-massage', $t90['category_slug']);
        $this->assertSame(['ghe-massage-cao-cap'], $t90['subcategory_slugs']);
        $this->assertContains('ghe-massage', $t90['listed_in']);
        $this->assertSame(['Trả góp 0%'], $t90['badges']);
        $this->assertTrue($t90['is_hot_sale'], 'T90 is in the Hot Sale rail of its category');
        $this->assertSame(2, $t90['sort_order'], 'second card of the /ghe-massage listing');
        $this->assertSame('https://toshiko.vn/storage/files/Images_product_2025/ghe-massage-toshiko-t90(1).jpg', $t90['thumbnail']);
        $this->assertSame('Toshiko', $t90['brand']);
        $this->assertSame('2026-11-27T10:00:00+07:00', $t90['lastmod']);
        $this->assertCount(27, $t90['specs']);
        $this->assertCount(16, $t90['images']);

        $this->assertContains([
            'category_slug' => 'ghe-massage',
            'group' => 'Con lăn massage',
            'code' => 'con-lan-massage',
            'key' => 'specification[]',
            'kind' => 'specification',
            'value' => '2',
            'label' => 'Con lăn 4D',
        ], $t90['filter_options']);
        $this->assertNotContains('Con lăn 3D', array_column($t90['filter_options'], 'label'));

        $p1 = $products['ghe-nang-ha-da-nang-toshiko-p1'];
        $this->assertSame(6990000, $p1['price']);
        $this->assertSame('thiet-bi-ho-tro', $p1['category_slug']);
        $this->assertSame([], $p1['subcategory_slugs']);

        foreach ($products as $product) {
            foreach (['reviews', 'rating', 'rating_avg', 'rating_count', 'questions'] as $forbidden) {
                $this->assertArrayNotHasKey($forbidden, $product);
            }
        }
    }

    public function test_snapshot_categories_follow_pagination_and_record_filter_matches(): void
    {
        $this->artisan('toshiko:snapshot', ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--only' => 'categories'])->assertSuccessful();

        $store = new SnapshotStore($this->dataDir);
        $categories = array_column($store->read('categories'), null, 'slug');

        // Menu categories first (in menu order), then sub-categories; /phong-xong-hoi is only in the menu.
        $this->assertSame(
            ['ghe-massage', 'may-chay-bo', 'xe-dap-tap', 'phong-xong-hoi', 'thiet-bi-ho-tro', 'ghe-massage-cao-cap'],
            array_keys($categories),
        );
        $this->assertFalse($categories['phong-xong-hoi']['in_sitemap']);
        $this->assertTrue($categories['ghe-massage']['in_sitemap']);
        $this->assertSame('ghe-massage', $categories['ghe-massage-cao-cap']['parent_slug']);
        $this->assertSame('Ghế massage', $categories['ghe-massage']['menu_label']);
        $this->assertSame([1, 2, 3, 4, 5, 6], array_column($categories, 'sort_order'));

        $root = $categories['ghe-massage'];
        $this->assertSame('Ghế Massage', $root['name']);
        $this->assertSame(7, $root['product_count'], '6 cards on page 1 + 1 card on page 2');
        $this->assertSame('ghe-massage-toshiko-t63', $root['product_slugs'][0]);
        $this->assertSame('ghe-massage-toshiko-t98', $root['product_slugs'][6]);
        $this->assertArrayNotHasKey('_cards', $root);
        $this->assertCount(8, $root['faqs']);

        $filters = array_column($root['filters'], null, 'name');
        $this->assertSame('con-lan-massage', $filters['Con lăn massage']['code']);

        $options = array_column($filters['Con lăn massage']['options'], null, 'label');
        $this->assertSame(['ghe-massage-toshiko-t90'], $options['Con lăn 4D']['product_slugs']);
        $this->assertSame(1, $options['Con lăn 4D']['product_count']);
        $this->assertSame([], $options['Con lăn 3D']['product_slugs']);

        // Price ranges are recorded but never crawled.
        foreach ($filters['Mức giá']['options'] as $option) {
            $this->assertArrayNotHasKey('product_slugs', $option);
        }

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'price_range'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://toshiko.vn/ghe-massage?specification%5B%5D=2');

        // A category that is still in the sitemap but answers 404 is skipped with a warning, not a failure.
        $this->assertArrayNotHasKey('ghe-massage-nhat-ban', $categories);
        $meta = $store->read('meta');
        $this->assertSame([], $meta['failures']);
        $this->assertSame([[
            'section' => 'categories',
            'url' => 'https://toshiko.vn/ghe-massage/ghe-massage-nhat-ban',
            'reason' => 'HTTP 404 on the live site (stale sitemap / menu entry)',
        ]], $meta['skipped']);
        $this->assertStringContainsString('ghe-massage-nhat-ban is skipped', implode("\n", $meta['warnings']));

        // Sub-categories keep their filter definitions but are not crawled per option.
        foreach ($categories['ghe-massage-cao-cap']['filters'] as $group) {
            foreach ($group['options'] as $option) {
                $this->assertArrayNotHasKey('product_slugs', $option);
            }
        }

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'ghe-massage-cao-cap?'));
    }

    public function test_snapshot_stores_pages_and_posts(): void
    {
        $this->artisan('toshiko:snapshot', ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--only' => 'stores,pages,posts', '--posts' => 2])->assertSuccessful();

        $store = new SnapshotStore($this->dataDir);

        $stores = $store->read('stores');
        $this->assertCount(1, $stores);
        $this->assertSame('toshiko-nguyen-trai', $stores[0]['slug']);
        $this->assertSame('showroom', $stores[0]['type']);
        $this->assertSame('north', $stores[0]['region'], 'the region comes from the /cua-hang grouping');
        $this->assertSame('0981580000', $stores[0]['phone']);
        $this->assertEqualsWithDelta(20.9830757, $stores[0]['latitude'], 0.000001);

        $pages = $store->read('pages');
        $this->assertSame([
            'chinh-sach-van-chuyen', 'chinh-sach-bao-hanh', 'chinh-sach-doi-tra', 'chinh-sach-bao-mat',
            'huong-dan-dat-hang', 'huong-dan-thanh-toan', 'huong-dan-tra-gop', 'gioi-thieu-toshiko-viet-nam',
        ], array_column($pages, 'slug'));
        $this->assertSame('policy', $pages[0]['footer_group']);

        $postCategories = $store->read('post_categories');
        $this->assertCount(8, $postCategories);
        $this->assertSame('goc-suc-khoe', $postCategories[0]['slug']);
        $this->assertSame('Góc sức khỏe', $postCategories[0]['name']);

        $posts = $store->read('posts');
        $this->assertCount(2, $posts, '--posts=2 keeps the two newest posts');
        $this->assertSame('di-bo-nhanh-hay-chay-cham', $posts[0]['slug']);
        $this->assertSame('xe-dap-tap-w15-hay-may-chay-bo-genz', $posts[1]['slug']);
        $this->assertSame('goc-suc-khoe', $posts[0]['category_slug']);
        $this->assertSame('innocom', $posts[0]['author']);
        $this->assertArrayNotHasKey('category_name', $posts[0]);

        $meta = $store->read('meta');
        $this->assertSame('https://toshiko.vn', $meta['source']);
        $this->assertSame(['categories' => 3, 'products' => 2, 'stores' => 1, 'post_categories' => 1, 'posts' => 1], $meta['sitemap_counts']);
        $this->assertSame(1, $meta['sections']['stores']['count']);
        $this->assertContains('https://toshiko.vn/cua-hang/toshiko-nguyen-trai', $meta['sections']['stores']['source_urls']);
        $this->assertSame([], $meta['failures']);
        $this->assertNotFalse(strtotime($meta['generated_at']));
    }

    public function test_second_run_uses_the_cache_and_refresh_downloads_again(): void
    {
        $arguments = ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--only' => 'pages'];

        $this->artisan('toshiko:snapshot', $arguments)->assertSuccessful();
        $afterFirstRun = Http::recorded()->count();
        $this->assertGreaterThan(8, $afterFirstRun);

        $this->artisan('toshiko:snapshot', $arguments)->assertSuccessful();
        $this->assertSame($afterFirstRun, Http::recorded()->count(), 'the second run must be served from the disk cache');

        $this->artisan('toshiko:snapshot', $arguments + ['--refresh' => true])->assertSuccessful();
        $this->assertSame($afterFirstRun * 2, Http::recorded()->count());
    }

    public function test_a_broken_product_page_fails_the_run_and_is_reported(): void
    {
        $this->overrides = ['/ghe-massage/ghe-massage-toshiko-t90' => Http::response('gone', 404)];

        $this->artisan('toshiko:snapshot', ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--only' => 'products'])
            ->expectsOutputToContain('FAILED [products] https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t90')
            ->expectsOutputToContain('products.json holds 1 products but the product sitemap lists 2.')
            ->assertFailed();

        $meta = (new SnapshotStore($this->dataDir))->read('meta');
        $this->assertCount(1, $meta['failures']);
        $this->assertSame('products', $meta['failures'][0]['section']);
    }

    public function test_unknown_section_is_rejected(): void
    {
        $this->artisan('toshiko:snapshot', ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--only' => 'products,orders'])
            ->expectsOutputToContain('Unknown section(s): orders')
            ->assertExitCode(2);

        Http::assertNothingSent();
    }

    public function test_download_images_stores_files_on_the_public_disk_and_writes_the_map(): void
    {
        Storage::fake('public');
        $this->artisan('toshiko:snapshot', ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--posts' => 2])->assertSuccessful();

        $arguments = ['--path' => $this->dataDir, '--cache' => $this->cacheDir];

        $this->artisan('toshiko:download-images', $arguments + ['--limit' => 3, '--only' => 'products'])->assertSuccessful();

        $store = new SnapshotStore($this->dataDir);
        $map = $store->read('image_map');
        $this->assertCount(3, $map);

        // Main images first: the card thumbnail of each product.
        $thumbnail = 'https://toshiko.vn/storage/files/Images_product_2025/ghe-massage-toshiko-t90(1).jpg';
        $this->assertArrayHasKey($thumbnail, $map);
        $this->assertSame(ImageDownloader::DIRECTORY.'/'.sha1($thumbnail).'.png', $map[$thumbnail], 'the extension follows the real content type');

        foreach ($map as $url => $path) {
            $this->assertStringStartsWith('https://toshiko.vn/storage/', $url);
            Storage::disk('public')->assertExists($path);
            $this->assertSame(base64_decode(self::PNG), Storage::disk('public')->get($path));
        }

        // Existing files are skipped: the next run only adds new ones.
        $imageRequests = fn (): int => Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/storage/'))->count();
        $this->assertSame(3, $imageRequests());

        $this->artisan('toshiko:download-images', $arguments + ['--limit' => 2])->assertSuccessful();
        $this->assertSame(5, $imageRequests());
        $this->assertCount(5, $store->read('image_map'));
        $this->assertCount(5, Storage::disk('public')->files(ImageDownloader::DIRECTORY));
    }

    public function test_download_images_refuses_payloads_that_are_not_images(): void
    {
        Storage::fake('public');
        $this->artisan('toshiko:snapshot', ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--only' => 'stores'])->assertSuccessful();

        // The server answers with an HTML page although the Content-Type claims an image.
        $this->overrides = ['/storage/' => Http::response('<html><script>alert(1)</script></html>', 200, ['Content-Type' => 'image/jpeg'])];

        $this->artisan('toshiko:download-images', ['--path' => $this->dataDir, '--cache' => $this->cacheDir, '--only' => 'stores'])
            ->expectsOutputToContain('is not an accepted image')
            ->assertFailed();

        $this->assertSame([], Storage::disk('public')->files(ImageDownloader::DIRECTORY));
        $this->assertSame([], (new SnapshotStore($this->dataDir))->read('image_map'));
    }

    public function test_download_images_needs_a_snapshot(): void
    {
        Storage::fake('public');

        $this->artisan('toshiko:download-images', ['--path' => $this->dataDir, '--cache' => $this->cacheDir])
            ->expectsOutputToContain('Run php artisan toshiko:snapshot first')
            ->assertFailed();

        $this->artisan('toshiko:download-images', ['--path' => $this->dataDir, '--only' => 'videos'])->assertExitCode(2);
        $this->artisan('toshiko:download-images', ['--path' => $this->dataDir, '--limit' => 'abc'])->assertExitCode(2);
    }

    /**
     * A miniature toshiko.vn: 2 products, 5 menu categories + 1 sub-category, 1 store, 8 pages, a blog.
     */
    private function fakeSite(): void
    {
        $fixture = fn (string $name): string => (string) file_get_contents(__DIR__.'/../../Fixtures/toshiko/'.$name);
        $xml = fn (string $body): string => '<?xml version="1.0" encoding="UTF-8"?>'."\n".$body;
        $urlset = fn (array $urls): string => $xml(
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(fn (string $url): string => '<url><loc>'.$url.'</loc><lastmod>2026-11-27T10:00:00+07:00</lastmod></url>', $urls))
            .'</urlset>',
        );

        $listing = fn (array $slugs): string => '<html><head><title>Lọc</title></head><body><main><section id="san-pham">'
            .'<p class="toolbar__count muted">'.count($slugs).' sản phẩm</p><div class="grid grid--products">'
            .implode('', array_map(fn (string $slug): string => '<article class="pcard"><h3 class="pcard__name"><a class="pcard__link" href="https://toshiko.vn/ghe-massage/'.$slug.'">'.$slug.'</a></h3></article>', $slugs))
            .'</div></section></main></body></html>';

        $sitemaps = ['sitemap-pages', 'sitemap-category-product', 'sitemap-category-blog', 'sitemap-product-0', 'sitemap-blog-0', 'sitemap-stores'];

        $documents = [
            '/robots.txt' => "User-agent: *\nDisallow: /feed/\nDisallow: /backend/\nDisallow: /gio-hang\nDisallow: /tai-khoan\nDisallow: /api/\n",
            '/sitemap.xml' => $xml('<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
                .implode('', array_map(fn (string $name): string => '<sitemap><loc>https://toshiko.vn/sitemap/'.$name.'.xml</loc></sitemap>', $sitemaps))
                .'</sitemapindex>'),
            '/sitemap/sitemap-pages.xml' => $urlset(['https://toshiko.vn/', 'https://toshiko.vn/cua-hang']),
            '/sitemap/sitemap-category-product.xml' => $urlset([
                'https://toshiko.vn/ghe-massage',
                'https://toshiko.vn/ghe-massage/ghe-massage-cao-cap',
                // Stale sitemap entry: the live site answers 404 for it.
                'https://toshiko.vn/ghe-massage/ghe-massage-nhat-ban',
            ]),
            '/sitemap/sitemap-category-blog.xml' => $urlset(['https://toshiko.vn/tin-tuc/goc-suc-khoe']),
            '/sitemap/sitemap-product-0.xml' => $urlset([
                'https://toshiko.vn/ghe-massage/ghe-massage-toshiko-t90',
                'https://toshiko.vn/thiet-bi-ho-tro/ghe-nang-ha-da-nang-toshiko-p1',
            ]),
            '/sitemap/sitemap-blog-0.xml' => $urlset(['https://toshiko.vn/tin-tuc/di-bo-nhanh-hay-chay-cham']),
            '/sitemap/sitemap-stores.xml' => $urlset(['https://toshiko.vn/cua-hang/toshiko-nguyen-trai']),
            '/' => $fixture('home.html'),
            '/ghe-massage/ghe-massage-toshiko-t90' => $fixture('product-t90.html'),
            '/thiet-bi-ho-tro/ghe-nang-ha-da-nang-toshiko-p1' => $fixture('product-p1.html'),
            '/cua-hang' => $fixture('store-list.html'),
            '/cua-hang/toshiko-nguyen-trai' => $fixture('store-nguyen-trai.html'),
            '/tin-tuc' => $fixture('post-list.html'),
        ];

        foreach (['chinh-sach-van-chuyen', 'chinh-sach-bao-hanh', 'chinh-sach-doi-tra', 'chinh-sach-bao-mat', 'huong-dan-dat-hang', 'huong-dan-thanh-toan', 'huong-dan-tra-gop', 'gioi-thieu-toshiko-viet-nam'] as $slug) {
            $documents['/'.$slug] = $fixture('page-huong-dan-dat-hang.html');
        }

        $categoryPaths = ['/ghe-massage', '/may-chay-bo', '/xe-dap-tap', '/phong-xong-hoi', '/thiet-bi-ho-tro', '/ghe-massage/ghe-massage-cao-cap'];
        $postCategories = ['goc-suc-khoe', 'khuyen-mai', 'tin-noi-bat', 'tu-van-ghe-massage', 'tu-van-may-chay-bo', 'tu-van-xe-dap-tap', 'tin-tuc', 'tuyen-dung'];
        $categoryPage = $fixture('category-ghe-massage.html');
        $postPage = $fixture('post.html');
        $postList = $fixture('post-list.html');

        Http::fake(function (Request $request) use ($documents, $categoryPaths, $postCategories, $categoryPage, $postPage, $postList, $listing) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH) ?: '/';
            $query = rawurldecode((string) parse_url($request->url(), PHP_URL_QUERY));

            if (parse_url($request->url(), PHP_URL_HOST) !== 'toshiko.vn') {
                return Http::response('unexpected host', 500);
            }

            foreach ($this->overrides as $prefix => $response) {
                if (str_starts_with($path, $prefix)) {
                    return $response;
                }
            }

            if (str_starts_with($path, '/storage/')) {
                return Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png']);
            }

            if (in_array($path, $categoryPaths, true)) {
                return Http::response(match (true) {
                    $query === '' => $categoryPage,
                    // Page 2 of the plain listing has one more product and no "next" link.
                    $query === 'page=2' => $listing(['ghe-massage-toshiko-t98']),
                    // Only "Con lăn 4D" (specification 2) and the brand Toshiko (brand 1) match the T90.
                    $query === 'specification[]=2', $query === 'brand[]=1' => $listing(['ghe-massage-toshiko-t90']),
                    default => $listing([]),
                });
            }

            if (isset($documents[$path]) && ($query === '' || $path === '/tin-tuc')) {
                return Http::response($documents[$path]);
            }

            if (preg_match('#^/tin-tuc/([a-z0-9-]+)$#', $path, $match)) {
                return Http::response(in_array($match[1], $postCategories, true) ? $postList : $postPage);
            }

            return Http::response('not found', 404);
        });
    }
}
