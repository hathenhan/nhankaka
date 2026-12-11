<?php

namespace Tests\Feature\Seed;

use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\Store;
use App\Services\Content\DuplicateChecker;
use App\Support\Provinces;
use App\Support\Vn;
use Database\Seeders\ContentSeeder;
use Database\Seeders\Support\Snapshot;
use Database\Seeders\Support\StoreCopy;
use Database\Seeders\ToshikoCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

/**
 * Rewrite overlays (config site.seed.rewrite_path) replace the toshiko.vn text while seeding.
 * Every test uses its own temporary overlay directory, never database/seeders/data/rewrite.
 */
class RewriteOverlaySeedTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCT = 'xe-dap-tap-toshiko-x11';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/rewrite-seed-test-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->dir);
        config(['site.seed.rewrite_path' => $this->dir, 'site.seed.require_rewrite' => false]);
        Snapshot::flush();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        Snapshot::flush();

        parent::tearDown();
    }

    public function test_product_overlay_replaces_the_prose_and_keeps_the_snapshot_facts(): void
    {
        $this->overlay('products', self::PRODUCT, [
            'slug' => self::PRODUCT,
            'short_description' => 'Xe đạp tập X11 viết lại: gọn, êm và dễ chỉnh.',
            'description_html' => '<h2>Viết lại</h2><p>Xem <a href="https://toshiko.vn/xe-dap-tap/xe-dap-tap-toshiko-x11">trang X11</a>.</p>'
                .'<script>alert(1)</script><p style="color:red" onclick="x()">An toàn</p>',
            'highlights' => ['Điểm nổi bật mới'],
            'promotions' => ['Ưu đãi viết lại 1', 'Ưu đãi viết lại 2'],
            'benefits' => ['Không có cột riêng, bỏ qua'],
            'warranty_text' => 'Bảo hành 36 tháng (viết lại)',
            'faqs' => [['question' => 'Câu hỏi mới?', 'answer' => 'Câu trả lời mới.']],
            'meta_title' => 'Tiêu đề SEO mới X11',
            'meta_description' => 'Mô tả SEO mới cho X11.',
            'image_alts' => ['Xe đạp tập X11 nhìn nghiêng'],
        ]);

        $this->artisan('db:seed', ['--class' => ToshikoCatalogSeeder::class, '--force' => true])
            ->expectsOutputToContain('63/64 products chưa có bản viết lại')
            ->assertExitCode(0);

        $row = collect(Snapshot::read('products'))->firstWhere('slug', self::PRODUCT);
        $product = Product::query()->where('slug', self::PRODUCT)->with(['faqs', 'specs', 'images'])->firstOrFail();

        $this->assertSame('Xe đạp tập X11 viết lại: gọn, êm và dễ chỉnh.', $product->short_description);
        $this->assertStringContainsString('<h2>Viết lại</h2>', (string) $product->description);
        $this->assertStringContainsString('href="/xe-dap-tap/xe-dap-tap-toshiko-x11"', (string) $product->description);
        $this->assertStringContainsString('An toàn', (string) $product->description);
        $this->assertDoesNotMatchRegularExpression('/<script|style=|onclick/i', (string) $product->description);
        $this->assertSame(['Điểm nổi bật mới'], $product->highlights);
        $this->assertSame(['Ưu đãi viết lại 1', 'Ưu đãi viết lại 2'], $product->promotions);
        $this->assertSame('Bảo hành 36 tháng (viết lại)', $product->warranty_text);
        $this->assertSame([['Câu hỏi mới?', 'Câu trả lời mới.']], $product->faqs->map(fn ($f) => [$f->question, $f->answer])->all());
        $this->assertSame('Tiêu đề SEO mới X11', $product->meta_title);
        $this->assertSame('Mô tả SEO mới cho X11.', $product->meta_description);

        // Facts still come from the snapshot.
        $this->assertSame($row['name'], $product->name);
        $this->assertSame($row['price'], $product->price);
        $this->assertSame($row['sku'], $product->sku);
        $this->assertSame(count($row['specs']), $product->specs->count());
        $this->assertGreaterThan(0, $product->images->count());
        $this->assertSame('/xe-dap-tap/'.self::PRODUCT, $product->url);

        // Gallery alts never come from the snapshot: overlay alt, else name (+ position).
        $alts = $product->images->sortBy('sort_order')->pluck('alt')->values()->all();
        $this->assertSame('Xe đạp tập X11 nhìn nghiêng', $alts[0]);
        $this->assertSame($row['name'].' – ảnh 2', $alts[1]);
        $this->assertSame($row['name'].' – ảnh '.count($alts), end($alts));

        $t63 = collect(Snapshot::read('products'))->firstWhere('slug', 'ghe-massage-toshiko-t63');
        $t63Alts = Product::query()->where('slug', 'ghe-massage-toshiko-t63')->firstOrFail()->images()->orderBy('sort_order')->pluck('alt')->all();
        $this->assertSame($t63['name'], $t63Alts[0]);
        $snapshotAlts = array_filter(array_column($t63['images'], 'alt'), fn ($alt) => $alt !== $t63['name']);
        $this->assertSame([], array_values(array_intersect($t63Alts, $snapshotAlts)));

        // Without an overlay the old text stays.
        $other = collect(Snapshot::read('products'))->firstWhere('slug', 'ghe-massage-toshiko-t63');
        $this->assertSame($other['meta_title'], Product::query()->where('slug', 'ghe-massage-toshiko-t63')->value('meta_title'));

        // Idempotent: a second run changes nothing.
        $before = Product::query()->orderBy('id')->get(['id', 'short_description', 'description', 'meta_title'])->toArray();
        $faqs = $product->faqs()->count();
        $this->seed(ToshikoCatalogSeeder::class);
        $this->assertSame($before, Product::query()->orderBy('id')->get(['id', 'short_description', 'description', 'meta_title'])->toArray());
        $this->assertSame($faqs, $product->faqs()->count());
    }

    public function test_page_and_post_overlays_are_used_and_missing_ones_warned(): void
    {
        $post = Snapshot::read('posts')[0];

        $this->overlay('pages', 'chinh-sach-bao-hanh', [
            'slug' => 'chinh-sach-bao-hanh',
            'title' => 'Bảo hành tại Toshiko',
            'content_html' => '<h2>Điều kiện</h2><p>Nội dung viết lại, xem <a href="https://toshiko.vn/chinh-sach-doi-tra">đổi trả</a>.</p>',
            'meta_title' => 'Chính sách bảo hành Toshiko',
            'meta_description' => 'Điều kiện và thời hạn bảo hành, viết lại.',
        ]);
        $this->overlay('posts', $post['slug'], [
            'slug' => $post['slug'],
            'title' => 'Tiêu đề bài viết lại',
            'excerpt' => 'Tóm tắt mới.',
            'content_html' => '<p>Thân bài mới.</p>',
            'cover_image_alt' => 'Ảnh bìa',
            'meta_title' => 'SEO bài mới',
            'meta_description' => 'Mô tả SEO bài mới.',
        ]);

        $this->overlay('post_categories', 'tu-van-ghe-massage', [
            'slug' => 'tu-van-ghe-massage',
            'description' => 'Mô tả chuyên mục viết lại.',
            'meta_title' => 'Tư vấn ghế massage (viết lại)',
            'meta_description' => 'Mô tả SEO chuyên mục viết lại.',
        ]);

        $this->artisan('db:seed', ['--class' => ContentSeeder::class, '--force' => true])
            ->expectsOutputToContain('7/8 pages chưa có bản viết lại')
            ->expectsOutputToContain('23/24 posts chưa có bản viết lại')
            ->expectsOutputToContain('7/8 post_categories chưa có bản viết lại')
            ->assertExitCode(0);

        $category = PostCategory::query()->where('slug', 'tu-van-ghe-massage')->firstOrFail();
        $this->assertSame('Tư vấn ghế massage', $category->name);
        $this->assertSame('Mô tả chuyên mục viết lại.', $category->description);
        $this->assertSame('Tư vấn ghế massage (viết lại)', $category->meta_title);
        $this->assertSame('Mô tả SEO chuyên mục viết lại.', $category->meta_description);

        $page = Page::query()->where('slug', 'chinh-sach-bao-hanh')->firstOrFail();
        $this->assertSame('Bảo hành tại Toshiko', $page->title);
        $this->assertStringContainsString('href="/chinh-sach-doi-tra"', $page->content);
        $this->assertSame('Chính sách bảo hành Toshiko', $page->meta_title);
        $this->assertSame('policy', $page->footer_group?->value);

        $seeded = Post::query()->where('slug', $post['slug'])->firstOrFail();
        $this->assertSame('Tiêu đề bài viết lại', $seeded->title);
        $this->assertSame('Tóm tắt mới.', $seeded->excerpt);
        $this->assertSame('<p>Thân bài mới.</p>', $seeded->content);
        $this->assertSame('SEO bài mới', $seeded->meta_title);
        $this->assertNotNull($seeded->published_at);

        $untouched = Snapshot::read('posts')[1];
        $this->assertSame($untouched['title'], Post::query()->where('slug', $untouched['slug'])->value('title'));
    }

    public function test_require_rewrite_fails_before_writing_anything(): void
    {
        config(['site.seed.require_rewrite' => true]);
        $this->overlay('products', self::PRODUCT, ['slug' => self::PRODUCT]);

        try {
            $this->seed(ToshikoCatalogSeeder::class);
            $this->fail('Seeding must fail while products have no rewrite.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('63/64 products', $e->getMessage());
        }

        $this->assertSame(0, Product::query()->count());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('8/8 pages');
        $this->seed(ContentSeeder::class);
    }

    public function test_require_rewrite_passes_when_every_item_has_an_overlay(): void
    {
        config(['site.seed.require_rewrite' => true]);

        // Overlays that only carry the slug: every field falls back to the snapshot.
        foreach (['pages', 'posts', 'post_categories'] as $kind) {
            foreach (Snapshot::read($kind) as $row) {
                $this->overlay($kind, $row['slug'], ['slug' => $row['slug']]);
            }
        }

        $this->artisan('db:seed', ['--class' => ContentSeeder::class, '--force' => true])
            ->doesntExpectOutputToContain('chưa có bản viết lại')
            ->assertExitCode(0);

        $this->assertSame(24, Post::query()->count());
    }

    public function test_broken_overlays_are_reported_with_their_file(): void
    {
        File::ensureDirectoryExists($this->dir.'/pages');
        File::put($this->dir.'/pages/chinh-sach-bao-hanh.json', '{"slug": "chinh-sach-bao-hanh", ');

        try {
            $this->seed(ContentSeeder::class);
            $this->fail('A broken overlay must stop the seeder.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('chinh-sach-bao-hanh.json', $e->getMessage());
        }

        Snapshot::flush();
        $this->overlay('pages', 'chinh-sach-bao-hanh', ['slug' => 'chinh-sach-doi-tra']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('expected "chinh-sach-bao-hanh"');
        $this->seed(ContentSeeder::class);
    }

    public function test_store_descriptions_are_written_from_the_store_fields_and_pass_the_checker(): void
    {
        $this->seed(ContentSeeder::class);

        $snapshot = collect(Snapshot::read('stores'))->keyBy('slug');
        $checker = app(DuplicateChecker::class);
        $openings = [];

        $stores = Store::query()->get();
        $this->assertCount(127, $stores);

        foreach ($stores as $store) {
            $old = $snapshot[$store->slug];
            $description = (string) $store->description;

            $this->assertNotSame($old['description'], $description, $store->slug);
            $this->assertStringContainsString(rtrim(trim($old['address']), '.'), $description, $store->slug);
            $this->assertStringContainsString($store->name, $description, $store->slug);

            if ($store->phone !== null) {
                $this->assertStringContainsString(Vn::formatPhone($store->phone), $description, $store->slug);
            }

            $this->assertStringContainsString($store->type->value === 'showroom' ? 'showroom' : 'đại lý', mb_strtolower($description), $store->slug);

            $report = $checker->check([$description], [$store->name, $store->address, $store->phone, Vn::formatPhone($store->phone), $store->opening_hours, Provinces::name($store->province_code)]);
            $this->assertTrue($report->passes(), "{$store->slug}: {$report->containment()}% / run {$report->longestRun}: {$report->runText}");

            $openings[] = preg_replace('/\P{L}+/u', ' ', str_replace([$store->name, $old['address']], '', $description));
        }

        // Several templates are in use, and the text is stable between runs.
        $this->assertGreaterThan(60, count(array_unique($openings)));

        $first = $stores->first();
        $this->assertSame($first->description, StoreCopy::describe([
            'slug' => $first->slug,
            'name' => $snapshot[$first->slug]['name'],
            'type' => $snapshot[$first->slug]['type'],
            'address' => $snapshot[$first->slug]['address'],
            'province' => Provinces::name($first->province_code),
            'phone' => $first->phone,
            'opening_hours' => $snapshot[$first->slug]['opening_hours'],
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function overlay(string $kind, string $slug, array $data): void
    {
        File::ensureDirectoryExists($this->dir.'/'.$kind);
        File::put($this->dir.'/'.$kind.'/'.$slug.'.json', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
}
