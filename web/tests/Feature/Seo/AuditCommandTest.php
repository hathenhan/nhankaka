<?php

namespace Tests\Feature\Seo;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Store;
use App\Services\Seo\Audit\AuditTargets;
use App\Services\Seo\Audit\PageReport;
use App\Services\Seo\Audit\SeoAuditor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

class AuditCommandTest extends SeoTestCase
{
    private const DESCRIPTION = 'Mô tả đầy đủ của trang kiểm thử, đủ dài để nằm trong khoảng khuyến nghị của công cụ tìm kiếm.';

    /**
     * @param  array<string, string>  $override  replaces a part: title, description, canonical, robots, h1, body, jsonld
     */
    private function html(string $path, array $override = []): string
    {
        $parts = [
            'title' => '<title>Trang kiểm thử '.$path.' | Toshiko</title>',
            'description' => '<meta name="description" content="'.self::DESCRIPTION.' '.$path.'">',
            'robots' => '<meta name="robots" content="index, follow">',
            'canonical' => '<link rel="canonical" href="https://shop.test'.$path.'">',
            'jsonld' => '<script type="application/ld+json">'.json_encode([
                '@context' => 'https://schema.org',
                '@graph' => [[
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Trang chủ', 'item' => 'https://shop.test/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Trang', 'item' => 'https://shop.test'.$path],
                    ],
                ]],
            ]).'</script>',
            'h1' => '<h1>Tiêu đề trang</h1>',
            'body' => '<img src="/a.jpg" alt="ảnh" width="10" height="10">',
            ...$override,
        ];

        return '<!doctype html><html lang="vi"><head><meta charset="utf-8">'
            .$parts['title'].$parts['description'].$parts['robots'].$parts['canonical'].$parts['jsonld']
            .'</head><body>'.$parts['h1'].$parts['body'].'</body></html>';
    }

    private function page(string $path, array $override = [], int $status = 200): void
    {
        Route::get($path, fn () => response($this->html($path, $override), $status));
    }

    private function report(string $path, string $kind = 'category'): PageReport
    {
        return app(SeoAuditor::class)->audit($path, $kind);
    }

    public function test_a_clean_page_has_no_findings(): void
    {
        $this->page('/seo-fake/ok');

        $report = $this->report('/seo-fake/ok');

        $this->assertSame(200, $report->status);
        $this->assertSame([], $report->errors);
        $this->assertSame([], $report->warnings);
        $this->assertSame(1, $report->h1Count);
        $this->assertSame(['BreadcrumbList'], $report->schemaTypes);
        $this->assertSame('https://shop.test/seo-fake/ok', $report->canonical);
        $this->assertSame('index, follow', $report->robots);
        $this->assertGreaterThan(200, $report->bytes);
    }

    public function test_head_and_heading_problems_are_errors(): void
    {
        $this->page('/seo-fake/bad', [
            'title' => '',
            'description' => '',
            'canonical' => '',
            'h1' => '<h1>Một</h1><h1>Hai</h1>',
            'body' => '<img src="/a.jpg"><img src="/b.jpg" alt="b" width="5" height="5">',
        ]);

        $report = $this->report('/seo-fake/bad');

        $this->assertEqualsCanonicalizing([
            'Thiếu thẻ title',
            'Thiếu meta description',
            'Thiếu canonical',
            'Cần đúng một thẻ h1, đang có 2',
            '1 ảnh thiếu thuộc tính alt',
        ], $report->errors);
        $this->assertSame(['1 ảnh thiếu width/height'], $report->warnings);
    }

    public function test_length_and_canonical_warnings(): void
    {
        $this->page('/seo-fake/long', [
            'title' => '<title>'.str_repeat('Tiêu đề rất dài ', 6).'</title>',
            'description' => '<meta name="description" content="Ngắn">',
            'canonical' => '<link rel="canonical" href="https://shop.test/trang-khac">',
        ]);

        $report = $this->report('/seo-fake/long');

        $this->assertSame([], $report->errors);
        $this->assertContains('Meta description chỉ 4 ký tự (nên từ 50)', $report->warnings);
        $this->assertContains('Canonical trỏ sang /trang-khac thay vì chính trang /seo-fake/long', $report->warnings);
        $this->assertNotEmpty(array_filter($report->warnings, static fn (string $w): bool => str_starts_with($w, 'Title dài ')));
    }

    public function test_canonical_on_another_host_or_relative_is_an_error_and_noindex_may_point_elsewhere(): void
    {
        $this->page('/seo-fake/host', ['canonical' => '<link rel="canonical" href="https://other.test/seo-fake/host">']);
        $this->page('/seo-fake/relative', ['canonical' => '<link rel="canonical" href="/seo-fake/relative">']);
        $this->page('/seo-fake/filtered', [
            'robots' => '<meta name="robots" content="noindex, follow">',
            'canonical' => '<link rel="canonical" href="https://shop.test/seo-fake">',
        ]);
        $this->page('/seo-fake/two', ['canonical' => '<link rel="canonical" href="https://shop.test/seo-fake/two"><link rel="canonical" href="https://shop.test/seo-fake/two">']);

        $this->assertStringStartsWith('Canonical không tuyệt đối hoặc sai tên miền', $this->report('/seo-fake/host')->errors[0]);
        $this->assertStringStartsWith('Canonical không tuyệt đối hoặc sai tên miền', $this->report('/seo-fake/relative')->errors[0]);
        $this->assertSame([], $this->report('/seo-fake/filtered')->errors);
        $this->assertSame([], $this->report('/seo-fake/filtered')->warnings);
        $this->assertSame(['Có 2 thẻ canonical'], $this->report('/seo-fake/two')->errors);
    }

    public function test_json_ld_is_parsed_and_checked(): void
    {
        $block = static fn (array $node): string => '<script type="application/ld+json">'.json_encode(['@context' => 'https://schema.org', '@graph' => [$node]]).'</script>';

        $this->page('/seo-fake/broken-json', ['jsonld' => '<script type="application/ld+json">{"@type": </script>']);
        $this->page('/seo-fake/product-ok', ['jsonld' => $block(['@type' => 'Product', 'name' => 'T90', 'image' => ['https://shop.test/a.jpg'], 'offers' => ['@type' => 'Offer', 'price' => '1', 'priceCurrency' => 'VND', 'availability' => 'https://schema.org/InStock']])]);
        $this->page('/seo-fake/product-bad', ['jsonld' => $block(['@type' => 'Product', 'offers' => ['@type' => 'Offer', 'priceCurrency' => 'VND']])]);
        $this->page('/seo-fake/product-request', ['jsonld' => $block(['@type' => 'Product', 'name' => 'Xe nâng', 'image' => ['https://shop.test/a.jpg']])]);
        $this->page('/seo-fake/crumbs', ['jsonld' => $block(['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Trang chủ', 'item' => '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Giữa'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => 'Cuối'],
        ]])]);

        $this->assertStringStartsWith('JSON-LD không hợp lệ', $this->report('/seo-fake/broken-json')->errors[0]);

        $ok = $this->report('/seo-fake/product-ok', 'product');
        $this->assertSame([], $ok->errors);
        $this->assertContains('Thiếu JSON-LD BreadcrumbList', $ok->warnings);

        $this->assertEqualsCanonicalizing([
            'JSON-LD Product thiếu name', 'JSON-LD Product thiếu image',
            'JSON-LD Product.offers thiếu price', 'JSON-LD Product.offers thiếu availability',
        ], $this->report('/seo-fake/product-bad', 'product')->errors);

        $request = $this->report('/seo-fake/product-request', 'product');
        $this->assertSame([], $request->errors);
        $this->assertContains('JSON-LD Product không có offers (chỉ đúng với sản phẩm báo giá)', $request->warnings);

        $this->assertEqualsCanonicalizing([
            'JSON-LD BreadcrumbList: mục 1 thiếu URL tuyệt đối',
            'JSON-LD BreadcrumbList: mục 2 thiếu URL tuyệt đối',
        ], $this->report('/seo-fake/crumbs')->errors);
    }

    public function test_every_page_that_does_not_answer_200_is_a_finding(): void
    {
        // All modules exist now: a stub, a missing controller or an unrouted prefix is a defect, never "skipped".
        Route::get('/seo-fake/stub', fn () => abort(501, 'Not implemented yet'));
        Route::get('/seo-fake/missing-class', fn () => app('App\\Http\\Controllers\\Nope\\DoesNotExist'));
        Route::get('/seo-fake/moved', fn () => redirect('/seo-fake/ok', 301));
        Route::get('/seo-fake/error', fn () => abort(500));
        Route::get('/seo-fake/ok', fn () => response($this->html('/seo-fake/ok')));

        $this->assertSame(['HTTP 501'], $this->report('/seo-fake/stub')->errors);
        $this->assertSame(['HTTP 500'], $this->report('/seo-fake/missing-class')->errors);

        $moved = $this->report('/seo-fake/moved');
        $this->assertSame(301, $moved->status);
        $this->assertSame([], $moved->errors);
        $this->assertCount(1, $moved->warnings);

        config(['site.reserved_slugs' => [...config('site.reserved_slugs'), 'seo-pending']]);
        $this->assertSame(['HTTP 404'], $this->report('/seo-pending/abc')->errors);

        $this->assertSame(['HTTP 500'], $this->report('/seo-fake/error')->errors);
        $this->assertSame(['HTTP 404'], $this->report('/seo-fake/never-defined')->errors);
    }

    public function test_images_of_alpine_templates_are_not_judged_before_they_are_rendered(): void
    {
        $this->page('/seo-fake/alpine', ['body' => implode('', [
            '<img src="/a.jpg" alt="" width="10" height="10">',
            '<template x-for="item in items"><a :href="item.url"><img :src="item.image" :alt="item.name" width="240" height="240"></a></template>',
            '<img x-bind:src="photo" x-bind:alt="caption" width="10" height="10">',
            '<img src="/no-alt.jpg" width="10" height="10">',
        ])]);

        $report = $this->report('/seo-fake/alpine');

        $this->assertSame(['1 ảnh thiếu thuộc tính alt'], $report->errors);
        $this->assertSame([], $report->warnings);
    }

    public function test_internal_links_are_checked_and_broken_ones_reported(): void
    {
        $this->page('/seo-fake/links', ['body' => implode('', [
            '<a href="/seo-fake/ok">ok</a>',
            '<a href="/seo-fake/gone">gone</a>',
            '<a href="https://shop.test/seo-fake/gone2?x=1">gone2</a>',
            '<a href="https://example.com/external-404">external</a>',
            '<a href="#top">anchor</a><a href="tel:0981580000">tel</a><a href="mailto:a@b.vn">mail</a>',
            '<a href="/storage/file.pdf">file</a><a href="/gio-hang">cart</a><a href="relative">relative</a>',
            '<a href="/seo-fake/stub">stub</a>',
        ])]);
        $this->page('/seo-fake/ok');
        Route::get('/seo-fake/stub', fn () => abort(501));

        $report = $this->report('/seo-fake/links');

        $this->assertSame(['/seo-fake/gone', '/seo-fake/gone2?x=1', '/seo-fake/stub'], $report->brokenLinks);
        $this->assertContains('Liên kết nội bộ lỗi 404: /seo-fake/gone', $report->errors);
        $this->assertContains('Liên kết nội bộ lỗi 501: /seo-fake/stub', $report->errors);
        $this->assertCount(3, $report->errors);
    }

    public function test_duplicate_titles_and_descriptions_are_flagged_by_a_run(): void
    {
        $same = ['title' => '<title>Cùng một tiêu đề</title>', 'description' => '<meta name="description" content="'.self::DESCRIPTION.'">'];
        $this->page('/seo-fake/a', $same);
        $this->page('/seo-fake/b', $same);
        $this->page('/seo-fake/c');
        $this->fakeTargets([['url' => '/seo-fake/a', 'kind' => 'page'], ['url' => '/seo-fake/b', 'kind' => 'page'], ['url' => '/seo-fake/c', 'kind' => 'page']]);

        $reports = app(SeoAuditor::class)->run(10);

        $this->assertSame(['Title trùng với 1 trang khác', 'Meta description trùng với 1 trang khác'], $reports[0]->warnings);
        $this->assertSame($reports[0]->warnings, $reports[1]->warnings);
        $this->assertSame([], $reports[2]->warnings);
    }

    public function test_command_exit_code_and_json_report(): void
    {
        $this->page('/seo-fake/ok');
        $this->page('/seo-fake/bad', ['title' => '']);
        $this->page('/seo-fake/ok2');
        $this->fakeTargets([['url' => '/seo-fake/ok', 'kind' => 'page'], ['url' => '/seo-fake/ok2', 'kind' => 'category']]);

        $this->assertSame(0, Artisan::call('seo:audit', ['--json' => true]));
        $clean = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['pages' => 2, 'errors' => 0, 'warnings' => 0], $clean['summary']);
        $this->assertSame('/seo-fake/ok', $clean['pages'][0]['url']);
        $this->assertSame(1, $clean['pages'][0]['h1_count']);
        $this->assertArrayNotHasKey('skipped', $clean['pages'][1]);

        $this->fakeTargets([['url' => '/seo-fake/ok', 'kind' => 'page'], ['url' => '/seo-fake/bad', 'kind' => 'page']]);

        $this->assertSame(1, Artisan::call('seo:audit', ['--json' => true]));
        $failed = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(1, $failed['summary']['errors']);
        $this->assertSame(['Thiếu thẻ title'], $failed['pages'][1]['errors']);

        $this->assertSame(1, Artisan::call('seo:audit'));
        $text = Artisan::output();
        $this->assertStringContainsString('LỖI  /seo-fake/bad: Thiếu thẻ title', $text);
        $this->assertStringContainsString('2 trang đã kiểm tra: 1 lỗi', $text);
    }

    public function test_limit_option_is_validated_and_applied(): void
    {
        $this->assertSame(2, Artisan::call('seo:audit', ['--limit' => 0]));

        $this->page('/seo-fake/ok');
        $this->app->bind(AuditTargets::class, fn () => new class extends AuditTargets
        {
            public function collect(int $limit): array
            {
                return array_slice(array_fill(0, 5, ['url' => '/seo-fake/ok', 'kind' => 'page']), 0, $limit);
            }
        });

        Artisan::call('seo:audit', ['--json' => true, '--limit' => 3]);

        $this->assertSame(3, json_decode(Artisan::output(), true)['summary']['pages']);
    }

    public function test_targets_cover_roots_rentals_and_a_sample_within_the_limit(): void
    {
        $root = Category::factory()->withRental()->create(['slug' => 'xe-nang', 'rental_slug' => 'thue-xe-nang']);
        $plain = Category::factory()->create(['slug' => 'ghe', 'rental_slug' => null]);
        Category::factory()->childOf($root)->create(['slug' => 'ngoi-lai']);
        Category::factory()->inactive()->create(['slug' => 'an', 'rental_slug' => null]);
        Product::factory()->count(6)->create(['category_id' => $plain->id]);
        Product::factory()->inactive()->create(['category_id' => $plain->id, 'slug' => 'tat']);
        Product::factory()->rentable()->create(['category_id' => $root->id, 'slug' => 'xe-thue']);
        Post::factory()->published()->count(2)->create();
        Post::factory()->create(['slug' => 'nhap']);
        Page::factory()->create(['slug' => 'chinh-sach']);
        Store::factory()->create(['slug' => 'ha-noi']);

        $all = array_column(app(AuditTargets::class)->collect(200), 'url');

        $this->assertSame('/', $all[0]);
        $this->assertContains('/xe-nang', $all);
        $this->assertContains('/ghe', $all);
        $this->assertContains('/thue-xe-nang', $all);
        $this->assertContains('/xe-nang/ngoi-lai', $all);
        $this->assertContains('/xe-nang/xe-thue', $all);
        $this->assertContains('/thue-xe-nang/xe-thue', $all);
        $this->assertContains('/chinh-sach', $all);
        $this->assertContains('/cua-hang/ha-noi', $all);
        $this->assertNotContains('/an', $all);
        $this->assertNotContains('/ghe/tat', $all);
        $this->assertNotContains('/tin-tuc/nhap', $all);
        $this->assertSame($all, array_values(array_unique($all)));

        $limited = array_column(app(AuditTargets::class)->collect(6), 'url');
        $this->assertCount(6, $limited);
        $this->assertSame('/', $limited[0]);
        $this->assertEqualsCanonicalizing(['/xe-nang', '/ghe'], array_slice($limited, 1, 2));
        $this->assertSame('/thue-xe-nang', $limited[3]);
        $this->assertSame($limited, array_column(app(AuditTargets::class)->collect(6), 'url'), 'the sample is stable');
    }

    /**
     * @param  list<array{url: string, kind: string}>  $targets
     */
    private function fakeTargets(array $targets): void
    {
        $this->app->bind(AuditTargets::class, fn () => new class($targets) extends AuditTargets
        {
            /** @param list<array{url: string, kind: string}> $targets */
            public function __construct(private readonly array $targets) {}

            public function collect(int $limit): array
            {
                return array_slice($this->targets, 0, $limit);
            }
        });
    }
}
