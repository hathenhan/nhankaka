<?php

namespace Tests\Unit\Kernel;

use App\Support\Media\ImageUrl;
use PHPUnit\Framework\TestCase;

class ImageUrlTest extends TestCase
{
    public function test_public_disk_paths_go_through_the_resize_route(): void
    {
        $this->assertSame('/img/800/products/t90/1.jpg', ImageUrl::for('products/t90/1.jpg'));
        $this->assertSame('/img/360/products/t90/1.jpg', ImageUrl::for('products/t90/1.jpg', 360));
        $this->assertSame('/img/640/products/t90/1.jpg', ImageUrl::for('products/t90/1.jpg', 600));
        $this->assertSame('/img/120/a.png', ImageUrl::for('a.png', 1));
        $this->assertSame('/img/1920/a.png', ImageUrl::for('a.png', 5000));
    }

    public function test_every_path_segment_is_url_encoded(): void
    {
        $this->assertSame(
            '/img/480/s%E1%BA%A3n%20ph%E1%BA%A9m/gh%E1%BA%BF%20massage%20%231%3Fx.jpg',
            ImageUrl::for('sản phẩm/ghế massage #1?x.jpg', 480),
        );
        $this->assertSame('/storage/a%20b/c%2Bd.jpg', ImageUrl::original('a b/c+d.jpg'));
    }

    public function test_dot_segments_cannot_escape_the_disk(): void
    {
        $this->assertSame('/img/800/etc/passwd.jpg', ImageUrl::for('../../etc//./passwd.jpg'));
        $this->assertSame('/storage/secret.jpg', ImageUrl::original('..\\..\\secret.jpg'));
    }

    public function test_absolute_urls_and_static_assets_pass_through(): void
    {
        $remote = 'https://toshiko.vn/storage/products/t90.webp?v=2';

        $this->assertSame($remote, ImageUrl::for($remote, 360));
        $this->assertSame('HTTP://cdn.example.com/a b.jpg', ImageUrl::for('HTTP://cdn.example.com/a b.jpg'));
        $this->assertSame('/images/demo/ghế.webp', ImageUrl::for('/images/demo/ghế.webp', 360));
        $this->assertSame('//cdn.example.com/a.jpg', ImageUrl::for('//cdn.example.com/a.jpg'));

        $this->assertSame($remote, ImageUrl::original($remote));
        $this->assertSame('/images/demo/a.webp', ImageUrl::original('/images/demo/a.webp'));

        $this->assertSame('', ImageUrl::srcset($remote));
        $this->assertSame('', ImageUrl::srcset('/images/demo/a.webp'));
        $this->assertFalse(ImageUrl::isResizable($remote));
        $this->assertFalse(ImageUrl::isResizable('/images/demo/a.webp'));
    }

    public function test_missing_images_give_the_placeholder(): void
    {
        $this->assertSame('/images/placeholder.svg', ImageUrl::placeholder());
        $this->assertSame('/images/placeholder.svg', ImageUrl::for(null));
        $this->assertSame('/images/placeholder.svg', ImageUrl::for('', 360));
        $this->assertSame('/images/placeholder.svg', ImageUrl::for('   '));
        $this->assertSame('/images/placeholder.svg', ImageUrl::original(null));
        $this->assertSame('', ImageUrl::srcset(null));
        $this->assertFalse(ImageUrl::isResizable(null));
        $this->assertFalse(ImageUrl::isResizable(''));
    }

    public function test_svg_and_gif_are_served_as_the_original_file(): void
    {
        $this->assertFalse(ImageUrl::isResizable('logos/toshiko.svg'));
        $this->assertFalse(ImageUrl::isResizable('banners/sale.GIF'));
        $this->assertTrue(ImageUrl::isResizable('banners/sale.jpeg'));
        $this->assertTrue(ImageUrl::isResizable('banners/sale.webp'));

        $this->assertSame('/storage/logos/toshiko.svg', ImageUrl::for('logos/toshiko.svg', 240));
        $this->assertSame('/storage/banners/sale.GIF', ImageUrl::for('banners/sale.GIF'));
        $this->assertSame('', ImageUrl::srcset('logos/toshiko.svg'));
    }

    public function test_srcset_lists_snapped_unique_ascending_widths(): void
    {
        $this->assertSame(
            '/img/360/p/a%20b.jpg 360w, /img/800/p/a%20b.jpg 800w',
            ImageUrl::srcset('p/a b.jpg', [800, 300, 360]),
        );

        $default = ImageUrl::srcset('p/a.jpg');
        $this->assertStringStartsWith('/img/240/p/a.jpg 240w, ', $default);
        $this->assertStringEndsWith('/img/1320/p/a.jpg 1320w', $default);
        $this->assertSame(count(ImageUrl::SRCSET_WIDTHS), substr_count($default, 'w,') + 1);
    }

    public function test_allowed_widths_are_the_single_source_of_truth(): void
    {
        $this->assertSame([120, 240, 360, 480, 640, 800, 1080, 1320, 1600, 1920], ImageUrl::ALLOWED_WIDTHS);
        $this->assertSame([], array_diff(ImageUrl::SRCSET_WIDTHS, ImageUrl::ALLOWED_WIDTHS));

        foreach (ImageUrl::ALLOWED_WIDTHS as $width) {
            $this->assertSame($width, ImageUrl::snap($width));
            $this->assertTrue(ImageUrl::isAllowedWidth($width));
        }

        $this->assertSame(1080, ImageUrl::snap(801));
        $this->assertSame(120, ImageUrl::snap(-5));
        $this->assertFalse(ImageUrl::isAllowedWidth(600));
    }

    public function test_the_placeholder_file_exists_and_is_small(): void
    {
        $file = dirname(__DIR__, 3).'/public'.ImageUrl::placeholder();

        $this->assertFileExists($file);
        $this->assertLessThan(1024, filesize($file));
        $this->assertStringContainsString('viewBox="0 0 800 600"', (string) file_get_contents($file));
    }
}
