<?php

namespace Tests\Feature\Content;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\Store;
use App\Services\Content\DuplicateChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * `content:check-duplicates` against a tiny fixture corpus (bound in the container), so the
 * result does not depend on the real toshiko.vn snapshot.
 */
class CheckDuplicatesCommandTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'Toshiko cam kết giao hàng tận nơi và lắp đặt miễn phí cho mọi khách hàng trên toàn quốc trong vòng ba ngày làm việc';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/dupcmd-test-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->dir.'/corpus');
        File::put($this->dir.'/corpus/pages.json', json_encode([
            ['slug' => 'chinh-sach', 'title' => 'Chính sách', 'content_html' => '<p>'.self::OLD.'.</p>'],
            ['slug' => 'cua-hang', 'address' => '12 Nguyễn Trãi, phường Bến Thành, quận Một, Hồ Chí Minh'],
        ], JSON_UNESCAPED_UNICODE));

        $this->app->instance(DuplicateChecker::class, new DuplicateChecker($this->dir.'/corpus', $this->dir.'/cache', ['pages']));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_clean_content_passes(): void
    {
        Page::factory()->create(['slug' => 'gioi-thieu', 'title' => 'Giới thiệu', 'content' => '<p>Một đoạn giới thiệu hoàn toàn mới, viết riêng cho cửa hàng trực tuyến.</p>']);
        Store::factory()->create([
            'slug' => 'toshiko-ben-thanh',
            'name' => 'Toshiko Bến Thành',
            'address' => '12 Nguyễn Trãi, phường Bến Thành, quận Một, Hồ Chí Minh',
            // The store's own address is a fact: quoting it is not copying.
            'description' => 'Showroom Toshiko Bến Thành nằm tại 12 Nguyễn Trãi, phường Bến Thành, quận Một, Hồ Chí Minh. Bạn nên gọi trước khi ghé xem sản phẩm.',
        ]);

        $this->artisan('content:check-duplicates')
            ->expectsOutputToContain('stores/toshiko-ben-thanh')
            ->expectsOutputToContain('pages/gioi-thieu')
            ->expectsOutputToContain('Không có mục nào trùng nội dung với toshiko.vn')
            ->assertExitCode(0);
    }

    public function test_copied_content_fails_with_the_longest_run(): void
    {
        Page::factory()->create(['slug' => 'chinh-sach-giao-hang', 'title' => 'Giao hàng', 'content' => '<p>'.self::OLD.'.</p>']);
        $product = Product::factory()->create(['slug' => 'ghe-a', 'short_description' => 'Mẫu ghế mới.', 'description' => '<p>Mô tả mới hoàn toàn của chiếc ghế này.</p>', 'highlights' => [], 'promotions' => [], 'warranty_text' => null, 'meta_title' => null, 'meta_description' => null]);
        $product->faqs()->create(['question' => 'Giao hàng thế nào?', 'answer' => self::OLD, 'sort_order' => 0]);

        $this->artisan('content:check-duplicates', ['--type' => 'pages'])
            ->expectsOutputToContain('pages/chinh-sach-giao-hang')
            ->expectsOutputToContain('đoạn trùng dài nhất: "toshiko cam kết giao hàng')
            ->expectsOutputToContain('1 mục còn trùng nội dung với toshiko.vn')
            ->assertExitCode(1);

        // FAQs count with their product.
        $this->artisan('content:check-duplicates', ['--type' => 'products'])
            ->expectsOutputToContain('products/ghe-a')
            ->assertExitCode(1);

        // Looser limits let it through.
        $this->artisan('content:check-duplicates', ['--type' => 'pages', '--max-containment' => 100, '--max-run' => 100])
            ->assertExitCode(0);
    }

    public function test_json_report_covers_every_type(): void
    {
        Post::factory()->create(['slug' => 'bai-moi', 'title' => 'Bài mới', 'excerpt' => null, 'content' => '<p>'.self::OLD.'</p>', 'meta_title' => null, 'meta_description' => null]);
        Category::factory()->create(['slug' => 'danh-muc-moi', 'short_description' => 'Một mô tả ngắn hoàn toàn mới cho danh mục.', 'content' => null, 'faqs' => [['q' => 'Hỏi gì?', 'a' => self::OLD]]]);

        PostCategory::factory()->create(['slug' => 'tu-van', 'name' => 'Tư vấn', 'description' => self::OLD, 'meta_title' => null, 'meta_description' => null]);

        $exit = Artisan::call('content:check-duplicates', ['--json' => true]);
        $report = json_decode(Artisan::output(), true);

        $this->assertSame(1, $exit);
        $this->assertSame(['products', 'posts', 'post-categories', 'pages', 'categories', 'stores'], array_keys($report['summary']));
        $this->assertSame(['items' => 1, 'passed' => 0, 'failed' => 1], $report['summary']['post-categories']);
        $this->assertSame(['items' => 1, 'passed' => 0, 'failed' => 1], $report['summary']['posts']);
        $this->assertSame(1, $report['summary']['categories']['failed']);

        $post = collect($report['items'])->firstWhere('key', 'bai-moi');
        $this->assertFalse($post['pass']);
        $this->assertSame(100.0, (float) $post['containment']);
        $this->assertSame(count(DuplicateChecker::words(self::OLD)), $post['longest_run']);
        $this->assertEquals(['max_containment' => 10.0, 'max_run' => 12], $report['limits']);
    }

    public function test_product_image_alts_are_checked(): void
    {
        $product = Product::factory()->create(['slug' => 'ghe-b', 'name' => 'Ghế B', 'short_description' => 'Mẫu ghế mới.', 'description' => '<p>Mô tả mới hoàn toàn của chiếc ghế này.</p>', 'highlights' => [], 'promotions' => [], 'warranty_text' => null, 'meta_title' => null, 'meta_description' => null]);
        $product->images()->create(['path' => 'a.jpg', 'alt' => 'Ghế B – ảnh 2', 'sort_order' => 0, 'is_primary' => true]);

        $this->artisan('content:check-duplicates', ['--type' => 'products'])->assertExitCode(0);

        $product->images()->create(['path' => 'b.jpg', 'alt' => self::OLD, 'sort_order' => 1, 'is_primary' => false]);

        $this->artisan('content:check-duplicates', ['--type' => 'products'])
            ->expectsOutputToContain('products/ghe-b')
            ->assertExitCode(1);
    }

    public function test_invalid_options_are_rejected(): void
    {
        $this->artisan('content:check-duplicates', ['--type' => 'banners'])->assertExitCode(2);
        $this->artisan('content:check-duplicates', ['--max-containment' => 'abc'])->assertExitCode(2);
        $this->artisan('content:check-duplicates', ['--max-run' => '2'])->assertExitCode(2);
    }
}
