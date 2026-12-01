<?php

namespace Tests\Feature\Kernel;

use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SeoDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://shop.test']);
    }

    public function test_title_gets_the_site_suffix_unless_raw(): void
    {
        $this->assertSame('Ghế massage Toshiko T90 | Toshiko', SeoData::make()->title('  Ghế massage   Toshiko T90 ')->getTitle());
        $this->assertSame('Ghế massage Toshiko T90', SeoData::make()->title('Ghế massage Toshiko T90')->rawTitle()->getTitle());
        $this->assertSame('Tiêu đề đầy đủ', SeoData::make()->rawTitle('Tiêu đề đầy đủ')->getTitle());
        $this->assertSame('Toshiko', SeoData::make()->getTitle());
        $this->assertSame('Toshiko', SeoData::make()->title('')->getTitle());

        // Not doubled when the title already ends with it; title() after rawTitle() re-enables it.
        $this->assertSame('Thiết bị chính hãng | Toshiko', SeoData::make()->title('Thiết bị chính hãng | Toshiko')->getTitle());
        $this->assertSame('B | Toshiko', SeoData::make()->rawTitle('A')->title('B')->getTitle());
    }

    public function test_title_suffix_comes_from_settings(): void
    {
        Settings::set('site.name', 'Toshiko Demo');
        $this->assertSame('Liên hệ | Toshiko Demo', SeoData::make('Liên hệ')->getTitle());
        $this->assertSame('Toshiko Demo', SeoData::make()->getSiteName());

        Settings::set('seo.title_suffix', 'Toshiko Việt Nam');
        $this->assertSame('Liên hệ | Toshiko Việt Nam', SeoData::make('Liên hệ')->getTitle());
    }

    public function test_description_is_plain_collapsed_and_truncated_at_a_word(): void
    {
        $seo = SeoData::make()->description("<p>Ghế massage&nbsp;4D</p><p>bảo hành   20 năm,\n trả góp 0%</p>");
        $this->assertSame('Ghế massage 4D bảo hành 20 năm, trả góp 0%', $seo->getDescription());

        $long = str_repeat('Ghế massage toàn thân công nghệ Nhật Bản. ', 10);
        $description = SeoData::make()->description($long)->getDescription();

        $this->assertLessThanOrEqual(155, mb_strlen($description));
        $this->assertGreaterThan(120, mb_strlen($description));
        $this->assertStringEndsWith('…', $description);
        $this->assertStringStartsWith('Ghế massage toàn thân công nghệ Nhật Bản. Ghế massage', $description);
        // Cut between words: what precedes the ellipsis is a whole word of the source.
        $this->assertMatchesRegularExpression('/ (Ghế|massage|toàn|thân|công|nghệ|Nhật|Bản)…$/u', $description);

        $exact = str_repeat('a', 155);
        $this->assertSame($exact, SeoData::make()->description($exact)->getDescription());
        $this->assertSame(155, mb_strlen(SeoData::make()->description(str_repeat('a', 400))->getDescription()));
    }

    public function test_description_falls_back_to_the_default(): void
    {
        $this->assertStringStartsWith('Toshiko – ghế massage', SeoData::make()->getDescription());
        $this->assertLessThanOrEqual(155, mb_strlen(SeoData::make()->description('   ')->getDescription()));

        Settings::set('seo.default_description', 'Mô tả mặc định.');
        $this->assertSame('Mô tả mặc định.', SeoData::make()->description(null)->getDescription());
    }

    public function test_canonical_is_absolute_and_free_of_tracking_parameters(): void
    {
        $this->assertSame('https://shop.test/ghe-massage', SeoData::make()->canonical('/ghe-massage')->getCanonical());
        $this->assertSame('https://shop.test/ghe-massage', SeoData::make()->canonical('ghe-massage')->getCanonical());
        $this->assertSame('https://shop.test/', SeoData::make()->canonical('/')->getCanonical());
        $this->assertSame('https://toshiko.vn/a?b=1', SeoData::make()->canonical('https://toshiko.vn/a?b=1')->getCanonical());

        $this->assertSame(
            'https://shop.test/ghe-massage?page=2&gia=duoi-30-trieu',
            SeoData::make()->canonical('/ghe-massage?utm_source=fb&page=2&gclid=abc&gia=duoi-30-trieu&fbclid=x&UTM_Medium=cpc#reviews')->getCanonical(),
        );
        $this->assertSame(
            'https://shop.test/ghe-massage',
            SeoData::make()->canonical('/ghe-massage?utm_campaign=tet&srsltid=1&_gl=2&msclkid=3&ttclid=4#top')->getCanonical(),
        );
    }

    public function test_canonical_defaults_to_the_current_path_without_query(): void
    {
        $this->app->instance('request', Request::create('http://other-host.test/may-chay-bo?page=3&utm_source=x'));

        $this->assertSame('https://shop.test/may-chay-bo', SeoData::make()->getCanonical());
    }

    public function test_robots(): void
    {
        $this->assertSame('index, follow, max-image-preview:large, max-snippet:-1', SeoData::make()->getRobots());
        $this->assertFalse(SeoData::make()->isNoindex());
        $this->assertSame('noindex, follow', SeoData::make()->noindex()->getRobots());
        $this->assertSame(SeoData::ROBOTS_INDEX, SeoData::make()->noindex()->noindex(false)->getRobots());
    }

    public function test_every_page_is_noindex_when_the_site_is_closed_to_robots(): void
    {
        Settings::set('seo.index_site', false);

        $this->assertTrue(SeoData::make()->isNoindex());
        $this->assertSame('noindex, follow', SeoData::make()->title('Trang chủ')->getRobots());
        $this->assertSame('noindex, follow', SeoData::make()->noindex(false)->toArray()['robots']);
    }

    public function test_image_type_and_pagination_links(): void
    {
        $seo = SeoData::make();
        $this->assertSame('https://shop.test/images/og-default.jpg', $seo->getImage());
        $this->assertSame('website', $seo->getType());
        $this->assertNull($seo->getPrev());
        $this->assertNull($seo->getNext());

        $seo->image('/images/og.jpg')->type('product')->prev('/tin-tuc')->next('/tin-tuc?page=3');
        $this->assertSame('https://shop.test/images/og.jpg', $seo->getImage());
        $this->assertSame('product', $seo->getType());
        $this->assertSame('https://shop.test/tin-tuc', $seo->getPrev());
        $this->assertSame('https://shop.test/tin-tuc?page=3', $seo->getNext());

        $this->assertSame('https://cdn.test/a.jpg', SeoData::make()->image('https://cdn.test/a.jpg')->getImage());
        $this->assertSame('https://shop.test/img/1320/products/a.jpg', SeoData::make()->image('products/a.jpg')->getImage());

        Settings::set('site.og_image_path', 'brand/og.png');
        $this->assertSame('https://shop.test/img/1320/brand/og.png', SeoData::make()->getImage());
    }

    public function test_schema_nodes_are_collected_and_empty_ones_skipped(): void
    {
        $seo = SeoData::make()
            ->schema(Schema::breadcrumb([['Trang chủ', '/']]))
            ->schema([], null, Schema::faq([]))
            ->schema(Schema::website(), ['@type' => 'Thing', 'name' => 'A'])
            ->schema([['@type' => 'Thing', 'name' => 'B'], ['@type' => 'Thing', 'name' => 'C']]);

        $types = array_column($seo->getSchema(), '@type');
        $this->assertSame(['BreadcrumbList', 'WebSite', 'Thing', 'Thing', 'Thing'], $types);

        $json = $seo->toJsonLd();
        $decoded = json_decode($json, true);
        $this->assertSame('https://schema.org', $decoded['@context']);
        $this->assertCount(5, $decoded['@graph']);
        $this->assertNull(SeoData::make()->toJsonLd());
    }

    public function test_json_ld_cannot_break_out_of_its_script_tag(): void
    {
        $json = SeoData::make()->schema(['@type' => 'Thing', 'name' => 'Ghế </script><script>alert(1)</script> & co'])->toJsonLd();

        $this->assertStringNotContainsString('</script>', $json);
        $this->assertStringNotContainsString('<', $json);
        $this->assertStringContainsString('Ghế', $json);
        $this->assertSame('Ghế </script><script>alert(1)</script> & co', json_decode($json, true)['@graph'][0]['name']);
    }

    public function test_to_array(): void
    {
        $array = SeoData::make('Tin tức', 'Tin mới nhất.')->canonical('/tin-tuc')->type('article')->toArray();

        $this->assertSame([
            'title' => 'Tin tức | Toshiko',
            'description' => 'Tin mới nhất.',
            'canonical' => 'https://shop.test/tin-tuc',
            'robots' => SeoData::ROBOTS_INDEX,
            'noindex' => false,
            'image' => 'https://shop.test/images/og-default.jpg',
            'type' => 'article',
            'site_name' => 'Toshiko',
            'prev' => null,
            'next' => null,
            'schema' => [],
        ], $array);
    }

    public function test_long_titles_are_kept_within_sixty_characters(): void
    {
        // Fits with the suffix: unchanged.
        $this->assertSame('Ghế massage Toshiko T63 chính hãng | Toshiko', SeoData::make('Ghế massage Toshiko T63 chính hãng')->getTitle());

        // Fits only without the suffix: the suffix is dropped, the page's words are kept.
        $title = 'Ghế massage Toshiko T81 chính hãng giá tốt, trả góp 0%';
        $this->assertSame($title, SeoData::make($title)->getTitle());

        // Too long on its own: trailing " | …" parts go first, then a cut at a word.
        $this->assertSame('Ghế Massage Toshiko T96 Chính Hãng, BH 20 Năm | Trả Góp 0%', SeoData::make('Ghế Massage Toshiko T96 Chính Hãng, BH 20 Năm | Trả Góp 0% | Ưu đãi lớn')->getTitle());
        $cut = SeoData::make('Ghế massage Toshiko T65 New chính hãng con lăn 3D chuyên sâu thư giãn toàn thân')->getTitle();
        $this->assertSame('Ghế massage Toshiko T65 New chính hãng con lăn 3D chuyên sâu', $cut);
        $this->assertLessThanOrEqual(SeoData::TITLE_LIMIT, mb_strlen(SeoData::make()->rawTitle(str_repeat('Toshiko ', 20))->getTitle()));
    }

    public function test_only_the_html_title_is_shortened_the_social_title_keeps_the_full_name(): void
    {
        $short = SeoData::make('Ghế massage Toshiko T90');
        $this->assertSame('Ghế massage Toshiko T90 | Toshiko', $short->getSocialTitle());

        // 55 characters: the suffix is dropped, nothing is cut, both titles agree.
        $fits = SeoData::make('Xe nâng điện ngồi lái Toshiko CPD20 tải trọng 2 tấn mới');
        $this->assertSame('Xe nâng điện ngồi lái Toshiko CPD20 tải trọng 2 tấn mới', $fits->getTitle());
        $this->assertSame($fits->getTitle(), $fits->getSocialTitle());

        $name = 'Bộ pin lithium 48V 560Ah cho xe nâng điện ngồi lái 3 tấn và 2,5 tấn dùng cho kho lạnh';
        $long = SeoData::make($name);
        $this->assertSame('Bộ pin lithium 48V 560Ah cho xe nâng điện ngồi lái 3 tấn', $long->getTitle());
        $this->assertSame($name, $long->getSocialTitle());
        $this->assertSame($name, $long->getBaseTitle());

        $this->assertSame('Toshiko', SeoData::make()->getSocialTitle());
    }

    public function test_a_rental_title_lower_cases_only_a_generic_word(): void
    {
        $this->assertSame('Cho thuê xe nâng điện 1,5 tấn | Toshiko', SeoData::make('Cho thuê Xe nâng điện 1,5 tấn')->getTitle());
        $this->assertSame('Thuê Toshiko T90 giá rẻ | Toshiko', SeoData::make('Thuê Toshiko T90 giá rẻ')->getTitle());
        $this->assertSame('Xe nâng điện | Toshiko', SeoData::make('Xe nâng điện')->getTitle());
    }
}
