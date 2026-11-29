<?php

namespace Tests\Feature\Seo;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Store;
use App\Support\Settings;

class RobotsAndLlmsTest extends SeoTestCase
{
    public function test_no_static_file_shadows_the_dynamic_endpoints(): void
    {
        foreach (['robots.txt', 'sitemap.xml', 'llms.txt'] as $file) {
            $this->assertFileDoesNotExist(public_path($file));
        }
    }

    public function test_robots_open_site(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();
        $this->assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));

        $body = $response->getContent();
        $groups = preg_split('/\n\n/', trim($body));

        $this->assertStringContainsString("User-agent: *\n", $body);
        foreach (['/backend/', '/gio-hang', '/thanh-toan', '/don-hang', '/tra-cuu-don-hang', '/tai-khoan', '/payment/', '/webhooks/', '/search', '/so-sanh', '/feed/'] as $path) {
            $this->assertStringContainsString("Disallow: {$path}\n", $body);
        }
        $this->assertStringContainsString("Allow: /img/\n", $body);
        $this->assertStringNotContainsString("Disallow: /\n", $body);
        $this->assertStringNotContainsString('sort=', $body);
        $this->assertStringContainsString('Sitemap: https://shop.test/sitemap.xml', $body);
        $this->assertStringEndsWith("\n", $body);

        foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'Google-Extended', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Applebot', 'Applebot-Extended', 'meta-externalagent', 'Amazonbot', 'MistralAI-User', 'DuckAssistBot', 'CCBot'] as $bot) {
            $this->assertStringContainsString("User-agent: {$bot}\n", $body, $bot);
        }

        // The AI group repeats exactly the rules of the "*" group.
        $starGroup = current(array_filter($groups, static fn (string $g): bool => str_contains($g, "User-agent: *\n")));
        $aiGroup = current(array_filter($groups, static fn (string $g): bool => str_contains($g, "User-agent: GPTBot\n")));
        $star = array_values(array_filter(explode("\n", $starGroup), static fn (string $l): bool => str_starts_with($l, 'Disallow') || str_starts_with($l, 'Allow')));
        $ai = array_values(array_filter(explode("\n", $aiGroup), static fn (string $l): bool => str_starts_with($l, 'Disallow') || str_starts_with($l, 'Allow')));
        $this->assertNotEmpty($star);
        $this->assertSame($star, $ai);
    }

    public function test_robots_closed_site(): void
    {
        Settings::set('seo.index_site', false);

        $body = $this->get('/robots.txt')->assertOk()->getContent();

        $this->assertStringContainsString("User-agent: *\nDisallow: /\n", $body);
        $this->assertStringNotContainsString('Allow:', $body);
        $this->assertStringNotContainsString('Sitemap:', $body);
        $this->assertStringNotContainsString('GPTBot', $body);
    }

    public function test_llms_txt_describes_the_site_from_data(): void
    {
        $root = Category::factory()->withRental()->create(['name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien', 'rental_name' => 'Thuê xe nâng điện', 'short_description' => 'Xe nâng điện <b>ngồi lái</b> cho kho xưởng.']);
        Category::factory()->childOf($root)->create(['name' => 'Xe nâng ngồi lái', 'slug' => 'ngoi-lai']);
        Category::factory()->inactive()->create(['name' => 'Danh mục ẩn', 'slug' => 'an', 'rental_slug' => null]);
        Page::factory()->create(['title' => 'Chính sách đổi trả', 'slug' => 'chinh-sach-doi-tra', 'footer_group' => 'policy']);
        Page::factory()->create(['title' => 'Trang không ở chân trang', 'slug' => 'khong-footer', 'footer_group' => null]);
        Post::factory()->published()->create(['title' => 'Nên thuê hay mua xe nâng', 'slug' => 'thue-hay-mua']);
        Post::factory()->create(['title' => 'Bài nháp bí mật', 'slug' => 'nhap']);
        Store::factory()->create(['name' => 'Showroom Hà Nội', 'slug' => 'ha-noi', 'type' => 'showroom']);
        Store::factory()->dealer()->create(['name' => 'Đại lý Bình Dương', 'slug' => 'binh-duong']);

        $response = $this->get('/llms.txt');
        $body = $response->assertOk()->getContent();

        $this->assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith("# Toshiko\n\n> ", $body);
        $this->assertStringContainsString('CÔNG TY TNHH ĐẦU TƯ VÀ THƯƠNG MẠI DỊCH VỤ NHÂN HÒA', $body);
        $this->assertStringContainsString('- [Xe nâng điện](https://shop.test/xe-nang-dien): Xe nâng điện ngồi lái cho kho xưởng.', $body);
        $this->assertStringContainsString('  - [Xe nâng ngồi lái](https://shop.test/xe-nang-dien/ngoi-lai)', $body);
        $this->assertStringContainsString('## Dịch vụ cho thuê', $body);
        $this->assertStringContainsString('- [Thuê xe nâng điện](https://shop.test/thue-xe-nang-dien)', $body);
        $this->assertStringContainsString('lỗi 1 đổi 1 trong vòng 15 ngày', $body);
        $this->assertStringContainsString('- [Chính sách đổi trả](https://shop.test/chinh-sach-doi-tra)', $body);
        $this->assertStringContainsString('- [Nên thuê hay mua xe nâng](https://shop.test/tin-tuc/thue-hay-mua)', $body);
        $this->assertStringContainsString('- [Showroom Hà Nội](https://shop.test/cua-hang/ha-noi)', $body);
        $this->assertStringContainsString('- Hệ thống 2 điểm bán toàn quốc: [Danh sách showroom và đại lý](https://shop.test/cua-hang)', $body);
        $this->assertStringNotContainsString('Đại lý Bình Dương', $body);
        $this->assertStringContainsString('Hotline bán hàng: 0981 580 000', $body);
        $this->assertStringContainsString('[Sitemap XML](https://shop.test/sitemap.xml)', $body);
        $this->assertStringNotContainsString('Danh mục ẩn', $body);
        $this->assertStringNotContainsString('Bài nháp bí mật', $body);
        $this->assertStringNotContainsString('không ở chân trang', $body);
        $this->assertStringNotContainsString('<b>', $body);
    }

    public function test_llms_txt_is_cached_until_the_content_changes(): void
    {
        $this->get('/llms.txt')->assertOk();
        $this->assertStringNotContainsString('Ghế mới', $this->get('/llms.txt')->getContent());

        Category::factory()->create(['name' => 'Ghế mới', 'slug' => 'ghe-moi', 'rental_slug' => null]);

        $this->assertStringContainsString('Ghế mới', $this->get('/llms.txt')->getContent());
    }

    public function test_llms_txt_works_on_an_empty_site(): void
    {
        $body = $this->get('/llms.txt')->assertOk()->getContent();

        $this->assertStringContainsString('## Liên hệ', $body);
        $this->assertStringNotContainsString('## Danh mục sản phẩm', $body);
    }
}
