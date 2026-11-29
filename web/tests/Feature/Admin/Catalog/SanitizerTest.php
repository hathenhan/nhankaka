<?php

namespace Tests\Feature\Admin\Catalog;

use App\Support\Html\Sanitizer;
use Tests\TestCase;

class SanitizerTest extends TestCase
{
    public function test_it_keeps_the_markup_the_storefront_styles(): void
    {
        $html = '<h2 id="uu-diem">Ưu điểm</h2><p>Ghế <strong>massage</strong> <a href="/ghe-massage">xem thêm</a></p>'
            .'<ul><li>Con lăn 4D</li></ul><table><tbody><tr><td colspan="2">Bảo hành</td></tr></tbody></table>'
            .'<figure><img src="/storage/products/a.jpg" alt="Ảnh" width="600" height="400"><figcaption>Chú thích</figcaption></figure>';

        $clean = Sanitizer::clean($html);

        $this->assertStringContainsString('<h2 id="uu-diem">Ưu điểm</h2>', $clean);
        $this->assertStringContainsString('<a href="/ghe-massage">xem thêm</a>', $clean);
        $this->assertStringContainsString('<li>Con lăn 4D</li>', $clean);
        $this->assertStringContainsString('<td colspan="2">Bảo hành</td>', $clean);
        $this->assertStringContainsString('src="/storage/products/a.jpg"', $clean);
        $this->assertStringContainsString('<figcaption>Chú thích</figcaption>', $clean);
    }

    public function test_it_removes_scripts_handlers_and_dangerous_urls(): void
    {
        $clean = Sanitizer::clean(
            '<p onclick="alert(1)" style="position:fixed">Xin chào</p><script>alert(1)</script><style>p{}</style>'
            .'<a href="javascript:alert(1)">bấm</a><img src="x" onerror="alert(1)"><form action="/x"><input name="a"></form>'
            .'<h1>Tiêu đề</h1>'
        );

        $this->assertStringContainsString('<p>Xin chào</p>', $clean);
        $this->assertStringContainsString('Tiêu đề', $clean);

        foreach (['onclick', 'style', 'script', 'alert', 'javascript:', 'onerror', '<form', '<input', '<h1'] as $needle) {
            $this->assertStringNotContainsString($needle, $clean);
        }
    }

    public function test_iframes_are_limited_to_trusted_hosts(): void
    {
        $youtube = Sanitizer::clean('<iframe src="https://www.youtube.com/embed/abc" width="560" height="315"></iframe>');
        $evil = Sanitizer::clean('<p>a</p><iframe src="https://evil.example/x"></iframe>');

        $this->assertStringContainsString('src="https://www.youtube.com/embed/abc"', $youtube);
        $this->assertStringContainsString('loading="lazy"', $youtube);
        $this->assertStringNotContainsString('evil.example', $evil);
    }

    public function test_blank_input_gives_null(): void
    {
        $this->assertNull(Sanitizer::clean(null));
        $this->assertNull(Sanitizer::clean('   '));
        $this->assertNull(Sanitizer::clean('<p></p>'));
        $this->assertNull(Sanitizer::clean('<p><br></p>'));
    }
}
