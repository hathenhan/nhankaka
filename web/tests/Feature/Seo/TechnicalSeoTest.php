<?php

namespace Tests\Feature\Seo;

use App\Models\Category;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;

/**
 * Findings of the technical SEO review: one URL per page, headings in order, share image,
 * CMS images that do not shift the layout or stay broken.
 */
class TechnicalSeoTest extends SeoTestCase
{
    public function test_a_trailing_slash_is_sent_to_the_url_without_it(): void
    {
        Category::factory()->create(['slug' => 'ghe-massage']);

        // The test client strips a trailing slash itself, so the kernel gets raw requests here.
        $send = fn (string $method, string $url) => $this->app->make(HttpKernel::class)->handle(Request::create($url, $method));

        $response = $send('GET', 'https://shop.test/ghe-massage/');
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('https://shop.test/ghe-massage', $response->headers->get('Location'));

        $response = $send('GET', 'https://shop.test/ghe-massage/?page=2&utm_source=zalo');
        $this->assertSame('https://shop.test/ghe-massage?page=2&utm_source=zalo', $response->headers->get('Location'));

        $this->assertSame(200, $send('GET', 'https://shop.test/ghe-massage')->getStatusCode());
        $this->assertSame(200, $send('GET', 'https://shop.test/')->getStatusCode());

        // Only reads are redirected: a form post is never turned into a GET.
        $this->assertNotSame(301, $send('POST', 'https://shop.test/yeu-cau-goi-lai/')->getStatusCode());
    }

    public function test_an_upper_case_url_that_would_be_a_404_is_sent_to_lower_case(): void
    {
        $root = Category::factory()->create(['slug' => 'ghe-massage']);
        Product::factory()->for($root)->create(['slug' => 'toshiko-t90']);

        $this->get('/Ghe-Massage/Toshiko-T90?ref=1')->assertMovedPermanently()
            ->assertRedirect('/ghe-massage/toshiko-t90?ref=1');
        $this->get('/GHE-MASSAGE')->assertMovedPermanently()->assertRedirect('/ghe-massage');

        $this->get('/Tin-Tuc')->assertMovedPermanently()->assertRedirect('/tin-tuc');

        // Codes and tokens are case-sensitive: never rewritten.
        $this->assertNotSame(301, $this->get('/don-hang/TSK-NOPE')->getStatusCode());
        $this->assertNotSame(301, $this->get('/tai-khoan/don-hang/TSK-NOPE')->getStatusCode());
        $this->get('/XYZ-Khong-Co')->assertNotFound();

        // Percent escapes are not letters; files are not rewritten; lower case 404s stay 404.
        $this->get('/gh%E1%BA%BF')->assertNotFound();
        $this->get('/build/assets/App-X1.css')->assertNotFound();
        $this->get('/khong-co')->assertNotFound();
    }

    public function test_every_page_has_a_raster_share_image(): void
    {
        $this->assertFileExists(public_path('images/og-default.jpg'));
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path('images/og-default.jpg')) ?: [], 0, 2));

        $html = $this->get('/tin-tuc')->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:image" content="https://shop.test/images/og-default.jpg">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
    }

    public function test_post_cards_of_a_category_page_are_h2_under_the_h1(): void
    {
        $category = PostCategory::factory()->create(['slug' => 'goc-suc-khoe']);
        Post::factory()->published()->count(2)->create(['post_category_id' => $category->id]);

        $html = $this->get('/tin-tuc/goc-suc-khoe')->assertOk()->getContent();
        preg_match_all('/<h([1-6])\b/', $html, $matches);
        $levels = array_map('intval', $matches[1]);

        $this->assertSame(1, $levels[0]);
        foreach (array_slice($levels, 1) as $i => $level) {
            $this->assertLessThanOrEqual($levels[$i] + 1, $level, 'Heading level skipped: '.implode(',', $levels));
        }
    }

    public function test_cms_images_are_lazy_and_fall_back_to_the_placeholder(): void
    {
        $html = Blade::render('<x-ui.prose :html="$html" />', ['html' => '<p>A</p><img src="https://toshiko.vn/a.jpg" alt="Ảnh A" width="900" height="506"><img src="/b.jpg" alt="B" loading="eager"/>']);

        $this->assertStringContainsString('<img src="https://toshiko.vn/a.jpg" alt="Ảnh A" width="900" height="506" loading="lazy" decoding="async" data-fallback="/images/placeholder.svg">', $html);
        // An explicit choice is kept, and the self-closing form stays valid.
        $this->assertStringContainsString('<img src="/b.jpg" alt="B" loading="eager" decoding="async" data-fallback="/images/placeholder.svg"/>', $html);
        $this->assertSame(1, substr_count($html, 'loading="lazy"'));
    }

    public function test_cms_images_of_the_public_disk_are_served_resized(): void
    {
        $html = Blade::render('<x-ui.prose :html="$html" />', ['html' => '<img src="/storage/import/toshiko/a%20b.jpg" alt="A" width="1200" height="800"><img src="/storage/logo.svg" alt="L">']);

        $this->assertStringContainsString('src="/img/800/import/toshiko/a%20b.jpg"', $html);
        $this->assertStringContainsString('srcset="/img/480/import/toshiko/a%20b.jpg 480w, /img/640/import/toshiko/a%20b.jpg 640w, /img/800/import/toshiko/a%20b.jpg 800w, /img/1080/import/toshiko/a%20b.jpg 1080w, /img/1320/import/toshiko/a%20b.jpg 1320w"', $html);
        $this->assertStringContainsString('sizes="(min-width: 840px) 800px, 100vw"', $html);
        // SVG is not resized.
        $this->assertStringContainsString('<img src="/storage/logo.svg" alt="L" loading="lazy"', $html);
    }

    public function test_a_remote_lcp_image_opens_its_connection_early(): void
    {
        $html = Blade::render('<x-img src="https://toshiko.vn/a.jpg" alt="A" :width="800" :height="500" fetchpriority="high" /><x-img src="https://toshiko.vn/b.jpg" alt="B" :width="800" :height="500" fetchpriority="high" /><x-img src="https://cdn.example/c.jpg" alt="C" :width="80" :height="80" />@stack(\'head\')');

        $this->assertSame(1, substr_count($html, '<link rel="preconnect" href="https://toshiko.vn">'));
        $this->assertStringNotContainsString('cdn.example">', $html);
    }
}
