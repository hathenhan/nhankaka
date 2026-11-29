<?php

namespace Tests\Feature\Content;

use App\Models\Category;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_lists_published_posts_with_featured_and_tabs(): void
    {
        $category = PostCategory::factory()->create(['name' => 'Góc sức khỏe', 'slug' => 'goc-suc-khoe']);
        $latest = Post::factory()->published()->create(['title' => 'Bài mới nhất', 'post_category_id' => $category->id, 'published_at' => now()->subHour()]);
        Post::factory()->published()->count(3)->create(['post_category_id' => $category->id, 'published_at' => now()->subDays(2)]);
        Post::factory()->create(['title' => 'Bản nháp bí mật']);
        Post::factory()->create(['title' => 'Bài hẹn giờ', 'is_published' => true, 'published_at' => now()->addDay()]);

        $response = $this->get('/tin-tuc')->assertOk();

        $response->assertSee('Tin tức và tư vấn')
            ->assertSee('Bài mới nhất')
            ->assertSee('Mới nhất')
            ->assertSee('/tin-tuc/goc-suc-khoe', false)
            ->assertDontSee('Bản nháp bí mật')
            ->assertDontSee('Bài hẹn giờ');
        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/tin-tuc').'"', $response->getContent());
        $this->assertNotNull($latest);
    }

    public function test_pagination_has_twelve_per_page_canonical_and_prev_next(): void
    {
        Post::factory()->published()->count(26)->sequence(fn ($s) => ['published_at' => now()->subMinutes($s->index + 1)])->create();

        // 26 posts: 1 featured + 25 in the grid => pages of 12, 12, 1.
        $page2 = $this->get('/tin-tuc?page=2')->assertOk();
        $html = $page2->getContent();

        $this->assertStringContainsString('<link rel="canonical" href="'.url('/tin-tuc?page=2').'"', $html);
        $this->assertStringContainsString('rel="prev"', $html);
        $this->assertStringContainsString('rel="next"', $html);
        $this->assertStringContainsString('Trang 2', $html);
        $this->assertSame(12, substr_count($html, 'group/post relative flex h-full'));

        $this->get('/tin-tuc?page=3')->assertOk();
        $this->get('/tin-tuc?page=9')->assertNotFound();
    }

    public function test_category_listing_resolves_before_post_with_same_slug(): void
    {
        $category = PostCategory::factory()->create(['name' => 'Khuyến mãi', 'slug' => 'khuyen-mai']);
        Post::factory()->published()->create(['title' => 'Bài trong chuyên mục', 'post_category_id' => $category->id]);
        Post::factory()->published()->create(['title' => 'Bài trùng slug', 'slug' => 'khuyen-mai']);

        $this->get('/tin-tuc/khuyen-mai')
            ->assertOk()
            ->assertSee('Bài trong chuyên mục')
            ->assertDontSee('Bài trùng slug');
    }

    public function test_inactive_category_falls_through_to_404(): void
    {
        PostCategory::factory()->inactive()->create(['slug' => 'an']);

        $this->get('/tin-tuc/an')->assertNotFound();
    }

    public function test_unpublished_and_future_posts_are_404(): void
    {
        Post::factory()->create(['slug' => 'ban-nhap']);
        Post::factory()->create(['slug' => 'tuong-lai', 'is_published' => true, 'published_at' => now()->addDay()]);

        $this->get('/tin-tuc/ban-nhap')->assertNotFound();
        $this->get('/tin-tuc/tuong-lai')->assertNotFound();
        $this->get('/tin-tuc/khong-co')->assertNotFound();
    }

    public function test_post_page_renders_toc_prose_faq_and_json_ld(): void
    {
        $category = PostCategory::factory()->create(['name' => 'Tư vấn ghế massage', 'slug' => 'tu-van-ghe-massage']);
        Post::factory()->published()->create([
            'slug' => 'chon-ghe',
            'title' => 'Chọn ghế massage',
            'post_category_id' => $category->id,
            'content' => '<h2>Tiêu chí chọn</h2><p>Nội dung</p><h3>Con lăn</h3><p>x</p><img src="https://example.com/a.jpg" alt="a">',
            'faqs' => [['q' => 'Ghế có bền không?', 'a' => 'Bền.']],
        ]);

        $response = $this->get('/tin-tuc/chon-ghe')->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('<h2 id="tieu-chi-chon">', $html);
        $this->assertStringContainsString('href="#con-lan"', $html);
        $this->assertStringContainsString('class="prose-content', $html);
        $this->assertStringContainsString('loading="lazy" decoding="async"', $html);
        $this->assertStringContainsString('Ghế có bền không?', $html);
        $this->assertStringContainsString('phút đọc', $html);
        $this->assertStringContainsString('facebook.com/sharer', $html);
        $this->assertStringContainsString('/yeu-cau-goi-lai', $html);
        $this->assertSame(1, substr_count($html, '<h1'));

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);
        $graph = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $types = array_column($graph, '@type');

        $this->assertContains('Article', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertContains('FAQPage', $types);
    }

    public function test_post_shows_related_posts_and_products_of_mapped_category(): void
    {
        $category = PostCategory::factory()->create(['slug' => 'tu-van-ghe-massage']);
        Post::factory()->published()->create(['slug' => 'a', 'post_category_id' => $category->id]);
        Post::factory()->published()->create(['title' => 'Bài cùng chuyên mục', 'post_category_id' => $category->id]);
        $root = Category::factory()->create(['slug' => 'ghe-massage', 'parent_id' => null]);
        Product::factory()->create(['category_id' => $root->id, 'name' => 'Ghế T90 thử nghiệm']);

        $this->get('/tin-tuc/a')
            ->assertOk()
            ->assertSee('Bài cùng chuyên mục')
            ->assertSee('Sản phẩm liên quan')
            ->assertSee('Ghế T90 thử nghiệm');
    }

    public function test_post_without_mapped_category_has_no_product_rail(): void
    {
        $category = PostCategory::factory()->create(['slug' => 'goc-suc-khoe']);
        Post::factory()->published()->create(['slug' => 'b', 'post_category_id' => $category->id]);

        $this->get('/tin-tuc/b')->assertOk()->assertDontSee('Sản phẩm liên quan');
    }

    public function test_stored_script_is_not_executable_when_sanitised_content_is_rendered(): void
    {
        // Content is sanitised on save; the page must print stored HTML only through the prose component
        // and escape every other field (title, author, excerpt).
        Post::factory()->published()->create([
            'slug' => 'xss',
            'title' => '<script>alert(1)</script>Tiêu đề',
            'author_name' => '<img src=x onerror=alert(2)>',
            'excerpt' => '<b onmouseover=alert(3)>tóm tắt</b>',
            'content' => '<p>ok</p>',
        ]);

        $html = $this->get('/tin-tuc/xss')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->assertStringNotContainsString('<b onmouseover', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_view_beacon_counts_published_posts_only_and_is_throttled(): void
    {
        $post = Post::factory()->published()->create(['slug' => 'dem']);
        $draft = Post::factory()->create(['slug' => 'nhap']);

        $this->post('/tin-tuc/dem/luot-xem')->assertNoContent();
        $this->post('/tin-tuc/dem/luot-xem')->assertNoContent();
        $this->post('/tin-tuc/nhap/luot-xem')->assertNoContent();

        $this->assertSame(2, $post->fresh()->view_count);
        $this->assertSame(0, $draft->fresh()->view_count);
        $this->post('/tin-tuc/khong-co/luot-xem')->assertNotFound();
    }
}
