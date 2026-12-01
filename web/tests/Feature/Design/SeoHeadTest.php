<?php

namespace Tests\Feature\Design;

use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeoHeadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://toshiko.test']);
    }

    private function renderHead(?SeoData $seo): string
    {
        return Blade::render('<x-seo.head :seo="$seo" />', ['seo' => $seo]);
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonLd(string $html): array
    {
        $this->assertSame(1, preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $matches), 'Exactly one JSON-LD script.');

        return json_decode($matches[1][0], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_it_prints_title_description_canonical_and_social_tags(): void
    {
        $seo = SeoData::make('Ghế massage Toshiko T90', 'Ghế massage trị liệu 4D, bảo hành 6 năm.')
            ->canonical('/ghe-massage/ghe-massage-toshiko-t90?utm_source=fb')
            ->image('/images/demo/t90.webp')
            ->type('product');

        $html = $this->renderHead($seo);

        $this->assertStringContainsString('<title>Ghế massage Toshiko T90 | Toshiko</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="Ghế massage trị liệu 4D, bảo hành 6 năm.">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://toshiko.test/ghe-massage/ghe-massage-toshiko-t90">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="product">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="Ghế massage Toshiko T90 | Toshiko">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="https://toshiko.test/ghe-massage/ghe-massage-toshiko-t90">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://toshiko.test/images/demo/t90.webp">', $html);
        $this->assertStringContainsString('<meta property="og:locale" content="vi_VN">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        $this->assertStringContainsString('<meta name="twitter:image" content="https://toshiko.test/images/demo/t90.webp">', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#4C2A92">', $html);
        $this->assertStringContainsString('<link rel="icon" href="/favicon.svg" type="image/svg+xml">', $html);
        $this->assertFileExists(public_path('favicon.svg'));
        $this->assertStringNotContainsString('rel="prev"', $html);
        $this->assertStringNotContainsString('google-site-verification', $html);
    }

    public function test_the_json_ld_graph_holds_organization_website_and_the_page_nodes(): void
    {
        $seo = SeoData::make('Ghế massage')
            ->schema(
                Schema::breadcrumb([['Trang chủ', '/'], ['Ghế massage', '/ghe-massage']]),
                Schema::faq([['Giao hàng bao lâu?', 'Từ 1 đến 3 ngày </script><b>nhanh</b>.']]),
            );

        $html = $this->renderHead($seo);
        $document = $this->jsonLd($html);

        $this->assertSame('https://schema.org', $document['@context']);
        $this->assertSame(['Organization', 'WebSite', 'BreadcrumbList', 'FAQPage'], array_column($document['@graph'], '@type'));
        $this->assertSame('Toshiko', $document['@graph'][0]['name']);
        $this->assertSame('https://toshiko.test/ghe-massage', $document['@graph'][2]['itemListElement'][1]['item']);

        // Unicode and slashes stay readable; nothing can close the script element early.
        $this->assertStringContainsString('Ghế massage', $html);
        $this->assertStringContainsString('"https://schema.org"', $html);
        $this->assertSame(1, substr_count($html, '</script>'));
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function test_noindex_is_printed_when_asked(): void
    {
        $html = $this->renderHead(SeoData::make('Kết quả tìm kiếm')->noindex());

        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $html);
        $this->assertStringNotContainsString('index, follow, max-image-preview', $html);
    }

    public function test_the_whole_site_can_be_closed_to_robots(): void
    {
        Settings::set('seo.index_site', false);

        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $this->renderHead(SeoData::make('Ghế massage')));
    }

    public function test_pagination_links_are_printed(): void
    {
        $html = $this->renderHead(SeoData::make('Ghế massage – trang 2')->canonical('/ghe-massage?page=2')->prev('/ghe-massage')->next('/ghe-massage?page=3'));

        $this->assertStringContainsString('<link rel="canonical" href="https://toshiko.test/ghe-massage?page=2">', $html);
        $this->assertStringContainsString('<link rel="prev" href="https://toshiko.test/ghe-massage">', $html);
        $this->assertStringContainsString('<link rel="next" href="https://toshiko.test/ghe-massage?page=3">', $html);
    }

    public function test_it_works_without_seo_data(): void
    {
        $html = $this->get('/__styleguide')->assertOk()->getContent();
        $bare = $this->renderHead(null);

        $this->assertStringContainsString('<title>Toshiko</title>', $bare);
        $this->assertStringContainsString('<meta name="description" content="Toshiko –', $bare);
        $this->assertStringContainsString('<link rel="canonical" href="https://toshiko.test', $bare);
        // Without a page image the bundled 1200×630 share image is used.
        $this->assertStringContainsString('<meta property="og:image" content="https://toshiko.test/images/og-default.jpg">', $bare);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $bare);
        $this->assertSame(['Organization', 'WebSite'], array_column($this->jsonLd($bare)['@graph'], '@type'));

        // The styleguide passes a SeoData; its canonical is the page itself.
        $this->assertStringContainsString('<link rel="canonical" href="https://toshiko.test/__styleguide">', $html);
    }

    public function test_google_site_verification_is_printed_when_set(): void
    {
        Settings::set('seo.google_site_verification', 'abc123-XYZ');

        $this->assertStringContainsString('<meta name="google-site-verification" content="abc123-XYZ">', $this->renderHead(null));
    }

    public function test_values_are_escaped(): void
    {
        $html = $this->renderHead(SeoData::make('Ghế "êm" <script>alert(1)</script>', 'Mô tả "có nháy" & ký tự <b>lạ</b>'));

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('content="Mô tả &quot;có nháy&quot; &amp; ký tự lạ"', $html);
    }

    public function test_the_static_variant_uses_no_database_and_is_noindex(): void
    {
        Settings::set('site.name', 'Tên từ cơ sở dữ liệu');
        $this->app->forgetInstance('kernel.settings.memo');
        cache()->flush();

        DB::enableQueryLog();

        $html = Blade::render('<x-seo.head static title="Lỗi máy chủ" />');

        $this->assertCount(0, DB::getQueryLog());
        $this->assertStringContainsString('<title>Lỗi máy chủ | Toshiko</title>', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $html);
        $this->assertStringNotContainsString('ld+json', $html);
        $this->assertStringNotContainsString('canonical', $html);
    }

    public function test_a_long_name_is_shortened_in_the_title_but_not_in_the_social_tags(): void
    {
        $name = 'Máy chạy bộ điện đa năng Toshiko Treadmill X99 Pro Max có màn hình cảm ứng 15 inch';
        $html = $this->renderHead(SeoData::make($name, 'Máy chạy bộ cao cấp.'));

        $this->assertStringContainsString('<title>Máy chạy bộ điện đa năng Toshiko Treadmill X99 Pro Max</title>', $html);
        $this->assertStringContainsString('<meta property="og:title" content="'.$name.'">', $html);
        $this->assertStringContainsString('<meta name="twitter:title" content="'.$name.'">', $html);
    }
}
