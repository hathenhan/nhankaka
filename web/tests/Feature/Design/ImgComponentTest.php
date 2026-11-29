<?php

namespace Tests\Feature\Design;

use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use Tests\TestCase;

class ImgComponentTest extends TestCase
{
    public function test_a_public_disk_path_gets_src_srcset_sizes_and_dimensions(): void
    {
        $html = Blade::render('<x-img src="products/t90/ghe massage.jpg" alt="Ghế massage T90" width="480" height="360" class="rounded-md" />');

        $this->assertStringContainsString('src="/img/480/products/t90/ghe%20massage.jpg"', $html);
        $this->assertStringContainsString('/img/240/products/t90/ghe%20massage.jpg 240w', $html);
        $this->assertStringContainsString('/img/480/products/t90/ghe%20massage.jpg 480w', $html);
        $this->assertStringContainsString('/img/1080/products/t90/ghe%20massage.jpg 1080w', $html);
        $this->assertStringNotContainsString('1320w', $html, 'No step far beyond twice the display width.');
        $this->assertStringContainsString('sizes="(max-width: 480px) 100vw, 480px"', $html);
        $this->assertStringContainsString('width="480"', $html);
        $this->assertStringContainsString('height="360"', $html);
        $this->assertStringContainsString('alt="Ghế massage T90"', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('decoding="async"', $html);
        $this->assertStringContainsString('class="rounded-md"', $html);
        $this->assertStringNotContainsString('fetchpriority', $html);
    }

    public function test_custom_sizes_and_widths_are_used(): void
    {
        $html = Blade::render('<x-img src="banners/hero.webp" alt="" width="1320" height="440" sizes="100vw" :widths="[640, 1320, 1920]" />');

        $this->assertStringContainsString('sizes="100vw"', $html);
        $this->assertStringContainsString('/img/640/banners/hero.webp 640w', $html);
        $this->assertStringContainsString('/img/1920/banners/hero.webp 1920w', $html);
        $this->assertStringContainsString('alt=""', $html);
    }

    public function test_static_and_absolute_paths_pass_through_without_srcset(): void
    {
        $static = Blade::render('<x-img src="/images/demo/t90.webp" alt="T90" width="600" height="600" />');

        $this->assertStringContainsString('src="/images/demo/t90.webp"', $static);
        $this->assertStringNotContainsString('srcset', $static);
        $this->assertStringNotContainsString('sizes=', $static);
        $this->assertStringContainsString('width="600"', $static);
        $this->assertStringContainsString('height="600"', $static);

        $absolute = Blade::render('<x-img src="https://toshiko.vn/storage/files/t90.jpg" alt="T90" width="600" height="400" />');

        $this->assertStringContainsString('src="https://toshiko.vn/storage/files/t90.jpg"', $absolute);
        $this->assertStringNotContainsString('srcset', $absolute);
    }

    public function test_svg_on_the_public_disk_is_served_as_the_original_file(): void
    {
        $html = Blade::render('<x-img src="brands/toshiko.svg" alt="Toshiko" width="120" height="40" />');

        $this->assertStringContainsString('src="/storage/brands/toshiko.svg"', $html);
        $this->assertStringNotContainsString('srcset', $html);
    }

    public function test_a_missing_image_falls_back_to_the_placeholder(): void
    {
        foreach (['<x-img alt="" width="300" height="300" />', '<x-img :src="null" alt="" width="300" height="300" />', '<x-img src="" alt="" width="300" height="300" />'] as $template) {
            $html = Blade::render($template);

            $this->assertStringContainsString('src="/images/placeholder.svg"', $html);
            $this->assertStringNotContainsString('srcset', $html);
        }

        $this->assertFileExists(public_path('images/placeholder.svg'));
        $this->assertStringContainsString('data-fallback="/images/placeholder.svg"', Blade::render('<x-img src="a/b.jpg" alt="" width="10" height="10" />'));
    }

    public function test_the_lcp_image_is_eager_with_high_fetch_priority(): void
    {
        $html = Blade::render('<x-img src="products/t90/1.jpg" alt="T90" width="800" height="800" fetchpriority="high" />');

        $this->assertStringContainsString('fetchpriority="high"', $html);
        $this->assertStringContainsString('loading="eager"', $html);
        $this->assertStringNotContainsString('loading="lazy"', $html);

        $eager = Blade::render('<x-img src="products/t90/1.jpg" alt="T90" width="800" height="800" loading="eager" />');

        $this->assertStringContainsString('loading="eager"', $eager);
    }

    public function test_width_and_height_are_required(): void
    {
        $this->expectException(ViewException::class);

        Blade::render('<x-img src="products/t90/1.jpg" alt="T90" />');
    }
}
