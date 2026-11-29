<?php

namespace Tests\Unit\Catalog\Product;

use App\Services\Catalog\ProductPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VideoEmbedUrlTest extends TestCase
{
    /**
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public static function urls(): array
    {
        $embed = 'https://www.youtube-nocookie.com/embed/pbtPODuQxcE?autoplay=1&rel=0&playsinline=1';

        return [
            'embed' => ['https://www.youtube.com/embed/pbtPODuQxcE', $embed],
            'watch' => ['https://www.youtube.com/watch?v=pbtPODuQxcE&t=10', $embed],
            'short link' => ['https://youtu.be/pbtPODuQxcE', $embed],
            'shorts' => ['https://youtube.com/shorts/pbtPODuQxcE', $embed],
            'other https player' => ['https://player.vimeo.com/video/123', 'https://player.vimeo.com/video/123'],
            'plain http is refused' => ['http://www.youtube.com/embed/pbtPODuQxcE', null],
            'javascript is refused' => ['javascript:alert(1)', null],
            'empty' => ['', null],
            'null' => [null, null],
        ];
    }

    #[DataProvider('urls')]
    public function test_video_urls_become_privacy_friendly_embeds(?string $url, ?string $expected): void
    {
        $this->assertSame($expected, ProductPage::videoEmbedUrl($url));
    }
}
