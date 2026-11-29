<?php

namespace Tests\Feature\Seed;

use App\Services\Import\Toshiko\ImageCollector;
use App\Services\Import\Toshiko\SnapshotStore;
use App\Services\Import\Toshiko\SnapshotValidator;
use PHPUnit\Framework\TestCase;

/**
 * Quality gate for the committed snapshot in database/seeders/data/toshiko and for the validator itself.
 * Structural checks only: prices and texts change every time the snapshot is refreshed.
 */
class ToshikoSnapshotDataTest extends TestCase
{
    private const DATA_DIR = __DIR__.'/../../../database/seeders/data/toshiko';

    /** @var list<string> */
    private array $temporaryDirectories = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            array_map('unlink', glob($directory.'/*') ?: []);
            @rmdir($directory);
        }

        parent::tearDown();
    }

    public function test_committed_snapshot_passes_validation(): void
    {
        $store = $this->committedStore();
        $result = (new SnapshotValidator($store))->validate();

        $this->assertSame([], $result['errors'], "Snapshot errors:\n".implode("\n", $result['errors']));
    }

    public function test_committed_product_count_matches_the_sitemap_and_every_product_is_sellable(): void
    {
        $store = $this->committedStore();
        $meta = $store->read('meta');
        $products = $store->read('products');
        $categorySlugs = array_column($store->read('categories'), 'slug');

        $this->assertGreaterThanOrEqual(60, count($products));
        $this->assertSame($meta['sitemap_counts']['products'], count($products));
        $this->assertSame(count($products), count(array_unique(array_column($products, 'slug'))));

        $withSpecs = $withImages = 0;

        foreach ($products as $product) {
            $this->assertNotSame('', trim((string) $product['name']));
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $product['slug']);
            $this->assertContains($product['category_slug'], $categorySlugs, $product['slug']);
            $this->assertIsInt($product['price']);
            $this->assertTrue($product['price'] > 0 || $product['price_on_request'] === true, $product['slug'].' needs a price or the price_on_request flag');
            $this->assertStringStartsWith('https://toshiko.vn/'.$product['category_slug'].'/'.$product['slug'], $product['source_url']);

            if ($product['list_price'] !== null) {
                $this->assertGreaterThan($product['price'], $product['list_price']);
                $this->assertGreaterThan(0, $product['discount_percent']);
                $this->assertLessThan(100, $product['discount_percent']);
            }

            $withSpecs += $product['specs'] !== [] ? 1 : 0;
            $withImages += $product['images'] !== [] ? 1 : 0;

            foreach ($product['images'] as $image) {
                $this->assertStringStartsWith('https://', $image['url']);
            }
        }

        $this->assertGreaterThanOrEqual(0.9, $withSpecs / count($products), 'at least 90% of the products need specifications');
        $this->assertGreaterThanOrEqual(0.9, $withImages / count($products), 'at least 90% of the products need images');
    }

    public function test_committed_stores_match_the_sitemap_and_have_a_region(): void
    {
        $store = $this->committedStore();
        $stores = $store->read('stores');

        $this->assertGreaterThanOrEqual(100, count($stores));
        $this->assertSame($store->read('meta')['sitemap_counts']['stores'], count($stores));

        foreach ($stores as $row) {
            $this->assertContains($row['region'], ['north', 'central', 'south'], $row['slug']);
            $this->assertSame(str_starts_with(mb_strtolower($row['name']), 'toshiko') ? 'showroom' : 'dealer', $row['type'], $row['slug']);
            $this->assertNotSame('', trim((string) $row['address']), $row['slug']);
        }

        $this->assertSame(['central', 'north', 'south'], $this->sortedUnique(array_column($stores, 'region')));
    }

    public function test_committed_html_fields_are_clean_and_no_personal_data_is_exported(): void
    {
        $store = $this->committedStore();
        $htmlFields = 0;

        foreach (['categories', 'products', 'stores', 'pages', 'post_categories', 'posts'] as $file) {
            $rows = $store->read($file);
            $this->assertNotNull($rows, $file.'.json is missing');

            array_walk_recursive($rows, function (mixed $value, int|string $key) use ($file, &$htmlFields): void {
                $this->assertDoesNotMatchRegularExpression('/^(reviews?|ratings?|rating_(avg|count)|questions|comments|reviewer(_name)?)$/i', (string) $key, $file);

                if (! is_string($value) || $value === '') {
                    return;
                }

                $isHtml = is_string($key) && str_ends_with($key, '_html');
                $htmlFields += $isHtml ? 1 : 0;
                $this->assertNull(SnapshotValidator::htmlProblem($value, $isHtml), $file.'.'.$key.': '.mb_substr($value, 0, 120));
            });
        }

        $this->assertGreaterThan(100, $htmlFields);
    }

    public function test_committed_content_sections_are_complete(): void
    {
        $store = $this->committedStore();

        $this->assertCount(8, $store->read('pages'));
        $this->assertGreaterThanOrEqual(5, count($store->read('categories')));
        $this->assertGreaterThanOrEqual(1, count($store->read('post_categories')));

        $posts = $store->read('posts');
        $this->assertNotEmpty($posts);
        $dates = array_map(static fn (array $post): int => (int) strtotime($post['published_at']), $posts);
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates, 'posts are stored newest first');

        $images = (new ImageCollector($store))->collect();
        $this->assertGreaterThan(count($store->read('products')), count($images));
        $this->assertSame(0, $images[0]['tier'], 'main images come first');
    }

    public function test_validator_accepts_a_minimal_valid_snapshot(): void
    {
        $store = $this->temporaryStore();
        $result = (new SnapshotValidator($store))->validate();

        $this->assertSame([], $result['errors']);
        $this->assertSame(2, $result['stats']['products']['count']);
        $this->assertSame(1, $result['stats']['products']['price_on_request']);
        $this->assertSame(1, $result['stats']['stores']['showrooms']);
    }

    public function test_validator_reports_count_price_and_coverage_problems(): void
    {
        $store = $this->temporaryStore(function (array $data): array {
            $data['meta']['sitemap_counts'] = ['products' => 5, 'stores' => 3];
            $data['products'][0]['price'] = 0;                 // no price and no flag
            $data['products'][0]['specs'] = [];
            $data['products'][0]['images'] = [];
            $data['products'][1]['category_slug'] = 'khong-co';
            $data['products'][1]['list_price'] = 0;
            $data['stores'][0]['region'] = 'west';
            $data['posts'][0]['published_at'] = 'hôm qua';
            $data['pages'] = array_slice($data['pages'], 0, 7);

            return $data;
        });

        $errors = implode("\n", (new SnapshotValidator($store))->validate()['errors']);

        foreach ([
            'products.json holds 2 products but the product sitemap lists 5.',
            'stores.json holds 1 stores but the store sitemap lists 3.',
            'Product san-pham-a has neither a positive price nor the price_on_request flag.',
            'Product san-pham-b points to the unknown category khong-co.',
            'Product san-pham-b has a list price that is not above the selling price.',
            'Only 1 of 2 products have specs (minimum 90%).',
            'Only 1 of 2 products have images (minimum 90%).',
            'Store toshiko-mau has an invalid region.',
            'Post bai-viet has no valid published_at date.',
            'pages.json is missing: gioi-thieu-toshiko-viet-nam.',
        ] as $expected) {
            $this->assertStringContainsString($expected, $errors);
        }
    }

    public function test_validator_reports_unsafe_html_and_personal_data_keys(): void
    {
        $store = $this->temporaryStore(function (array $data): array {
            $data['products'][0]['description_html'] = '<p onclick="steal()">x</p>';
            $data['products'][0]['faqs'] = [['question' => 'q', 'answer' => 'a', 'answer_html' => '<p>a</p><script>alert(1)</script>']];
            $data['products'][1]['reviews'] = [['author' => 'Ai đó', 'content' => '…']];
            $data['posts'][0]['content_html'] = '<p class="lead">x</p>';
            $data['categories'][0]['content_html'] = '<iframe src="https://example.com"></iframe>';

            return $data;
        });

        $errors = implode("\n", (new SnapshotValidator($store))->validate()['errors']);

        $this->assertStringContainsString('products: 0.description_html holds an inline event handler.', $errors);
        $this->assertStringContainsString('products: 0.faqs.0.answer_html holds a <script> tag.', $errors);
        $this->assertStringContainsString('products: key "1.reviews" must not be exported', $errors);
        $this->assertStringContainsString('posts: 0.content_html holds a style/class/id attribute.', $errors);
        $this->assertStringContainsString('categories: 0.content_html holds an <iframe>.', $errors);
    }

    public function test_validator_reports_missing_files_only_for_the_requested_sections(): void
    {
        $store = $this->temporaryStore();
        unlink($store->path('stores'));

        $all = (new SnapshotValidator($store))->validate();
        $this->assertContains('stores.json is missing.', $all['errors']);

        $partial = (new SnapshotValidator($store))->validate(['products']);
        $this->assertSame([], $partial['errors']);
        $this->assertContains('stores.json is missing.', $partial['warnings']);
    }

    private function committedStore(): SnapshotStore
    {
        $store = new SnapshotStore(self::DATA_DIR);

        if (! $store->exists('products') || ! $store->exists('meta')) {
            $this->markTestSkipped('No snapshot in database/seeders/data/toshiko: run php artisan toshiko:snapshot.');
        }

        return $store;
    }

    /**
     * @param  (callable(array<string, mixed>): array<string, mixed>)|null  $mutate
     */
    private function temporaryStore(?callable $mutate = null): SnapshotStore
    {
        $directory = sys_get_temp_dir().'/toshiko-data-'.bin2hex(random_bytes(6));
        $this->temporaryDirectories[] = $directory;
        $store = new SnapshotStore($directory);

        $product = [
            'name' => 'Sản phẩm A', 'slug' => 'san-pham-a', 'category_slug' => 'ghe-massage', 'price' => 1000000,
            'list_price' => 1500000, 'discount_percent' => 33, 'price_on_request' => false,
            'description_html' => '<p>Mô tả</p>', 'specs' => [['label' => 'Model', 'value' => 'A']], 'faqs' => [],
            'images' => [['url' => 'https://toshiko.vn/storage/a.jpg', 'alt' => 'A']],
            'source_url' => 'https://toshiko.vn/ghe-massage/san-pham-a',
        ];

        $data = [
            'meta' => ['sitemap_counts' => ['products' => 2, 'stores' => 1]],
            'categories' => [[
                'name' => 'Ghế massage', 'slug' => 'ghe-massage', 'parent_slug' => null, 'content_html' => '<p>Nội dung</p>',
                'product_slugs' => ['san-pham-a', 'san-pham-b'], 'filters' => [],
            ]],
            'products' => [
                $product,
                ['name' => 'Sản phẩm B', 'slug' => 'san-pham-b', 'price' => 0, 'list_price' => null, 'price_on_request' => true,
                    'source_url' => 'https://toshiko.vn/ghe-massage/san-pham-b'] + $product,
            ],
            'stores' => [[
                'name' => 'Toshiko Mẫu', 'slug' => 'toshiko-mau', 'type' => 'showroom', 'region' => 'north',
                'address' => '1 Đường Mẫu, Hà Nội', 'latitude' => 21.0, 'longitude' => 105.8,
            ]],
            'pages' => array_map(static fn (string $slug): array => [
                'title' => 'Trang '.$slug, 'slug' => $slug, 'content_html' => '<p>Nội dung</p>',
            ], [
                'chinh-sach-van-chuyen', 'chinh-sach-bao-hanh', 'chinh-sach-doi-tra', 'chinh-sach-bao-mat',
                'huong-dan-dat-hang', 'huong-dan-thanh-toan', 'huong-dan-tra-gop', 'gioi-thieu-toshiko-viet-nam',
            ]),
            'post_categories' => [['name' => 'Tin tức', 'slug' => 'tin-tuc']],
            'posts' => [[
                'title' => 'Bài viết', 'slug' => 'bai-viet', 'category_slug' => 'tin-tuc', 'content_html' => '<p>Nội dung</p>',
                'published_at' => '2026-11-28T17:04:43+07:00', 'source_url' => 'https://toshiko.vn/tin-tuc/bai-viet',
            ]],
        ];

        foreach ($mutate === null ? $data : $mutate($data) as $name => $rows) {
            $store->write($name, $rows);
        }

        return $store;
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function sortedUnique(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values);

        return $values;
    }
}
