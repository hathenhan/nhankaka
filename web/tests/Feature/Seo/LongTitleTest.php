<?php

namespace Tests\Feature\Seo;

use App\Models\Post;
use Tests\Feature\Catalog\Product\ProductPageTestCase;

/**
 * Imported product and post names are often longer than a search result shows: only the
 * <title> is shortened (suffix dropped first, then a clean word cut); the h1 and og:title keep
 * the whole name.
 */
class LongTitleTest extends ProductPageTestCase
{
    private const NAME = 'Ghế massage toàn thân Toshiko Imperial 4D Premium chính hãng, bảo hành động cơ 20 năm';

    private function title(string $html): string
    {
        preg_match('#<title>(.*?)</title>#s', $html, $match);

        return html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function test_a_long_product_name_is_cut_only_in_the_title(): void
    {
        $this->fullProduct($this->healthRoot(), ['name' => self::NAME]);

        $html = (string) $this->get('/ghe-massage/ghe-massage-toshiko-t90')->assertOk()->getContent();
        $title = $this->title($html);

        $this->assertSame('Ghế massage toàn thân Toshiko Imperial 4D Premium chính hãng', $title);
        $this->assertLessThanOrEqual(60, mb_strlen($title));
        $this->assertStringContainsString('>'.self::NAME.'</h1>', $html);
        $this->assertStringContainsString('<meta property="og:title" content="'.self::NAME.'">', $html);
    }

    public function test_a_stored_meta_title_follows_the_same_rule(): void
    {
        $meta = 'Ghế massage Toshiko T98 chính hãng, BH động cơ 20 năm, góp 0%';
        $this->fullProduct($this->healthRoot(), ['meta_title' => $meta]);

        $html = (string) $this->get('/ghe-massage/ghe-massage-toshiko-t90')->getContent();

        $this->assertSame('Ghế massage Toshiko T98 chính hãng, BH động cơ 20 năm', $this->title($html));
        $this->assertStringContainsString('<meta property="og:title" content="'.$meta.'">', $html);
    }

    public function test_a_long_post_title_drops_the_suffix_and_a_cut_clause(): void
    {
        $post = Post::factory()->published()->create([
            'title' => 'Nghỉ ngơi giữa các buổi tập: Cách xếp lịch và nhận biết tập quá sức',
            'slug' => 'nghi-ngoi-giua-cac-buoi-tap',
            'meta_title' => null,
        ]);

        $html = (string) $this->get($post->url)->assertOk()->getContent();

        $this->assertSame('Nghỉ ngơi giữa các buổi tập: Cách xếp lịch', $this->title($html));
        $this->assertStringContainsString('Nghỉ ngơi giữa các buổi tập: Cách xếp lịch và nhận biết tập quá sức</h1>', $html);
        $this->assertStringContainsString('<meta property="og:title" content="Nghỉ ngơi giữa các buổi tập: Cách xếp lịch và nhận biết tập quá sức">', $html);
    }
}
