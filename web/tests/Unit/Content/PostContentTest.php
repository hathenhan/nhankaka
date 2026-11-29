<?php

namespace Tests\Unit\Content;

use App\Services\Content\PostContent;
use PHPUnit\Framework\TestCase;

class PostContentTest extends TestCase
{
    public function test_injects_unique_ids_and_builds_toc(): void
    {
        $result = (new PostContent)->prepare('<h2>Ngủ trưa là gì?</h2><p>a</p><h3>Lợi ích</h3><h2>Ngủ trưa là gì?</h2><h4>bỏ qua</h4>');

        $this->assertStringContainsString('<h2 id="ngu-trua-la-gi">', $result['html']);
        $this->assertStringContainsString('<h2 id="ngu-trua-la-gi-2">', $result['html']);
        $this->assertSame([
            ['id' => 'ngu-trua-la-gi', 'text' => 'Ngủ trưa là gì?', 'level' => 2],
            ['id' => 'loi-ich', 'text' => 'Lợi ích', 'level' => 3],
            ['id' => 'ngu-trua-la-gi-2', 'text' => 'Ngủ trưa là gì?', 'level' => 2],
        ], $result['toc']);
    }

    public function test_keeps_existing_ids_and_lazy_loads_images(): void
    {
        $result = (new PostContent)->prepare('<h2 id="mo-dau" class="x">Mở đầu</h2><img src="/a.jpg" width="10" height="5"><img src="/b.jpg" loading="eager" alt="b">');

        $this->assertStringContainsString('id="mo-dau"', $result['html']);
        $this->assertSame('mo-dau', $result['toc'][0]['id']);
        $this->assertStringContainsString('<img src="/a.jpg" width="10" height="5" loading="lazy" decoding="async" alt="">', $result['html']);
        $this->assertStringContainsString('loading="eager"', $result['html']);
        $this->assertStringNotContainsString('loading="eager" loading', $result['html']);
    }

    public function test_reading_minutes(): void
    {
        $service = new PostContent;

        $this->assertSame(1, $service->readingMinutes('<p>ngắn</p>'));
        $this->assertSame(3, $service->readingMinutes('<p>'.str_repeat('từ ', 500).'</p>'));
    }
}
