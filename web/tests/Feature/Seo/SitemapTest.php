<?php

namespace Tests\Feature\Seo;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\RentalPlan;
use App\Models\Store;
use App\Services\Seo\SitemapBuilder;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class SitemapTest extends SeoTestCase
{
    private const SM = ['s' => 'http://www.sitemaps.org/schemas/sitemap/0.9', 'image' => 'http://www.google.com/schemas/sitemap-image/1.1'];

    private function locs(string $name): array
    {
        $response = $this->get('/sitemap/'.$name.'.xml')->assertOk();

        return $this->values($this->xml($response->getContent()), '//s:url/s:loc', self::SM);
    }

    private function indexLocs(): array
    {
        $response = $this->get('/sitemap.xml')->assertOk();

        return $this->values($this->xml($response->getContent()), '//s:sitemap/s:loc', self::SM);
    }

    private function catalog(): array
    {
        $root = Category::factory()->withRental()->create(['name' => 'Xe nâng điện', 'slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien']);
        $child = Category::factory()->childOf($root)->create(['name' => 'Xe nâng ngồi lái', 'slug' => 'xe-nang-ngoi-lai']);
        $plain = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage', 'rental_slug' => null]);

        return compact('root', 'child', 'plain');
    }

    public function test_index_lists_only_files_that_have_content(): void
    {
        $this->assertSame(['https://shop.test/sitemap/pages.xml'], $this->indexLocs());

        $this->catalog();
        $product = Product::factory()->create(['category_id' => Category::query()->where('slug', 'ghe-massage')->value('id')]);
        $category = PostCategory::factory()->create();
        Post::factory()->published()->create(['post_category_id' => $category->id]);
        Store::factory()->create();

        $this->assertSame([
            'https://shop.test/sitemap/pages.xml',
            'https://shop.test/sitemap/categories.xml',
            'https://shop.test/sitemap/products-1.xml',
            'https://shop.test/sitemap/posts-1.xml',
            'https://shop.test/sitemap/post-categories.xml',
            'https://shop.test/sitemap/stores.xml',
        ], $this->indexLocs());

        $this->assertNotNull($product->id);
    }

    public function test_responses_are_xml_with_the_sitemap_namespaces(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertSame('application/xml; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $response->getContent());

        $pages = $this->get('/sitemap/pages.xml');
        $this->assertSame('application/xml; charset=UTF-8', $pages->headers->get('Content-Type'));
        $this->assertStringContainsString('xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"', $pages->getContent());
        $this->assertStringContainsString('xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"', $pages->getContent());
    }

    public function test_pages_sitemap(): void
    {
        Page::factory()->create(['slug' => 'chinh-sach-bao-hanh']);
        Page::factory()->inactive()->create(['slug' => 'trang-an']);
        Page::factory()->create(['slug' => 'tin-tuc']);

        if (! Route::has('contact.show')) {
            Route::get('/lien-he', static fn () => 'x')->name('contact.show');
            app('router')->getRoutes()->refreshNameLookups();
        }

        $locs = $this->locs('pages');

        $this->assertContains('https://shop.test/', $locs);
        $this->assertContains('https://shop.test/lien-he', $locs);
        $this->assertContains('https://shop.test/chinh-sach-bao-hanh', $locs);
        $this->assertNotContains('https://shop.test/trang-an', $locs);
        $this->assertLessThanOrEqual(1, count(array_keys($locs, 'https://shop.test/tin-tuc')), 'a CMS page on a reserved slug is never listed (the blog index may be, once)');
        $this->assertSame($locs, array_values(array_unique($locs)));
        $this->assertNotContains('https://shop.test/gio-hang', $locs);
    }

    public function test_categories_sitemap(): void
    {
        ['root' => $root, 'child' => $child, 'plain' => $plain] = $this->catalog();
        Product::factory()->rentable()->create(['category_id' => $child->id]);
        Product::factory()->create(['category_id' => $plain->id]);
        $inactiveRoot = Category::factory()->inactive()->create(['slug' => 'dang-an', 'rental_slug' => null]);
        Category::factory()->childOf($inactiveRoot)->create(['slug' => 'con-cua-an']);
        Category::factory()->childOf($root)->inactive()->create(['slug' => 'con-an']);

        $locs = $this->locs('categories');

        $this->assertEqualsCanonicalizing([
            'https://shop.test/xe-nang-dien',
            'https://shop.test/ghe-massage',
            'https://shop.test/xe-nang-dien/xe-nang-ngoi-lai',
            'https://shop.test/thue-xe-nang-dien',
        ], $locs);
    }

    public function test_empty_listings_are_left_out_because_they_are_served_noindex(): void
    {
        ['root' => $root, 'child' => $child, 'plain' => $plain] = $this->catalog();
        $this->assertContains('https://shop.test/sitemap/pages.xml', $this->indexLocs());
        $this->assertNotContains('https://shop.test/sitemap/categories.xml', $this->indexLocs());

        // Sale-only products: the root and the child are listed, the rental landing is still empty.
        Product::factory()->create(['category_id' => $child->id]);
        PageCacheVersion::bump();

        $this->assertEqualsCanonicalizing([
            'https://shop.test/xe-nang-dien',
            'https://shop.test/xe-nang-dien/xe-nang-ngoi-lai',
        ], $this->locs('categories'));
        $this->get('/thue-xe-nang-dien')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get('/ghe-massage')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->assertNotNull($plain->id);
        $this->assertNotNull($root->id);
    }

    public function test_products_sitemap_includes_and_excludes_the_right_products(): void
    {
        ['root' => $root, 'child' => $child, 'plain' => $plain] = $this->catalog();

        $sale = Product::factory()->create(['category_id' => $plain->id, 'slug' => 'ghe-a']);
        $inChild = Product::factory()->create(['category_id' => $child->id, 'slug' => 'xe-b']);
        $rentable = Product::factory()->rentable()->create(['category_id' => $root->id, 'slug' => 'xe-c']);
        $onRequest = Product::factory()->onRequest()->create(['category_id' => $root->id, 'slug' => 'xe-d']);
        $demo = Product::factory()->demo()->create(['category_id' => $plain->id, 'slug' => 'ghe-demo']);
        $noPlan = Product::factory()->create(['category_id' => $root->id, 'slug' => 'xe-e', 'allows_rental' => true]);
        $rentalNoLanding = Product::factory()->rentable()->create(['category_id' => $plain->id, 'slug' => 'ghe-thue']);
        Product::factory()->inactive()->create(['category_id' => $plain->id, 'slug' => 'ghe-tat']);
        Product::factory()->scheduled()->create(['category_id' => $plain->id, 'slug' => 'ghe-hen']);
        $hidden = Category::factory()->inactive()->create(['slug' => 'an-di', 'rental_slug' => null]);
        Product::factory()->create(['category_id' => $hidden->id, 'slug' => 'trong-danh-muc-an']);
        $inactivePlan = Product::factory()->create(['category_id' => $root->id, 'slug' => 'xe-f', 'allows_rental' => true]);
        RentalPlan::factory()->for($inactivePlan)->create(['is_active' => false]);

        $locs = $this->locs('products-1');

        $this->assertEqualsCanonicalizing([
            'https://shop.test/ghe-massage/ghe-a',
            'https://shop.test/xe-nang-dien/xe-b',
            'https://shop.test/xe-nang-dien/xe-c',
            'https://shop.test/thue-xe-nang-dien/xe-c',
            'https://shop.test/xe-nang-dien/xe-d',
            'https://shop.test/ghe-massage/ghe-demo',
            'https://shop.test/xe-nang-dien/xe-e',
            'https://shop.test/ghe-massage/ghe-thue',
            'https://shop.test/xe-nang-dien/xe-f',
        ], $locs);

        $this->assertNotNull($sale->id.$inChild->id.$rentable->id.$onRequest->id.$demo->id.$noPlan->id.$rentalNoLanding->id);
    }

    public function test_product_urls_agree_with_the_model_accessors(): void
    {
        ['child' => $child, 'root' => $root] = $this->catalog();
        $product = Product::factory()->rentable()->create(['category_id' => $child->id]);

        $product = Product::query()->with('category.parent')->findOrFail($product->id);

        $locs = $this->locs('products-1');

        $this->assertEqualsCanonicalizing(['https://shop.test'.$product->url, 'https://shop.test'.$product->rental_url], $locs);
        $this->assertNotNull($root->id);
    }

    public function test_product_images_lastmod_and_limits(): void
    {
        ['plain' => $plain] = $this->catalog();
        $product = Product::factory()->create(['category_id' => $plain->id, 'slug' => 'ghe-anh']);

        foreach (['products/a.jpg', 'products/b.jpg', 'products/c.png', 'products/logo.svg', 'products/d.jpg', 'products/e.jpg', 'products/f.jpg', 'https://cdn.test/g.jpg'] as $i => $path) {
            ProductImage::factory()->for($product)->create(['path' => $path, 'sort_order' => $i, 'is_primary' => $i === 0]);
        }

        $document = $this->xml($this->get('/sitemap/products-1.xml')->getContent());
        $images = $this->values($document, '//s:url/image:image/image:loc', self::SM);

        $this->assertCount(5, $images);
        $this->assertSame('https://shop.test/img/1320/products/a.jpg', $images[0]);
        $this->assertNotContains('https://shop.test/products/logo.svg', $images);
        foreach ($images as $image) {
            $this->assertStringNotContainsString('.svg', $image);
        }

        $lastmod = $this->values($document, '//s:url/s:lastmod', self::SM)[0];
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $lastmod);
    }

    public function test_posts_post_categories_and_stores(): void
    {
        $category = PostCategory::factory()->create(['slug' => 'kinh-nghiem']);
        PostCategory::factory()->create(['slug' => 'rong']);
        PostCategory::factory()->inactive()->create(['slug' => 'tat']);
        Post::factory()->published()->create(['slug' => 'bai-1', 'post_category_id' => $category->id]);
        Post::factory()->create(['slug' => 'bai-nhap']);
        Post::factory()->scheduled()->create(['slug' => 'bai-hen']);
        Store::factory()->create(['slug' => 'ha-noi']);
        Store::factory()->inactive()->create(['slug' => 'dong-cua']);

        $this->assertSame(['https://shop.test/tin-tuc/bai-1'], $this->locs('posts-1'));
        $this->assertSame(['https://shop.test/tin-tuc/kinh-nghiem'], $this->locs('post-categories'));
        $this->assertSame(['https://shop.test/cua-hang/ha-noi'], $this->locs('stores'));

        $document = $this->xml($this->get('/sitemap/posts-1.xml')->getContent());
        $this->assertCount(1, $this->values($document, '//s:url/image:image/image:loc', self::SM));
        $this->assertCount(1, $this->values($document, '//s:url/s:lastmod', self::SM));
    }

    public function test_large_sets_are_split_into_chunks(): void
    {
        $this->app->bind(SitemapBuilder::class, fn () => new class extends SitemapBuilder
        {
            protected function chunkSize(): int
            {
                return 2;
            }
        });

        ['plain' => $plain] = $this->catalog();
        Product::factory()->count(5)->create(['category_id' => $plain->id]);
        Post::factory()->published()->count(3)->create();

        $this->assertSame([
            'https://shop.test/sitemap/pages.xml',
            'https://shop.test/sitemap/categories.xml',
            'https://shop.test/sitemap/products-1.xml',
            'https://shop.test/sitemap/products-2.xml',
            'https://shop.test/sitemap/products-3.xml',
            'https://shop.test/sitemap/posts-1.xml',
            'https://shop.test/sitemap/posts-2.xml',
        ], $this->indexLocs());

        $this->assertCount(2, $this->locs('products-1'));
        $this->assertCount(1, $this->locs('products-3'));
        $this->get('/sitemap/products-4.xml')->assertNotFound();
        $this->assertSame(5, count(array_unique([...$this->locs('products-1'), ...$this->locs('products-2'), ...$this->locs('products-3')])));
    }

    public function test_unknown_or_empty_names_are_404(): void
    {
        foreach (['nope', 'products', 'products-0', 'products-2', 'posts-1', 'products-1x', 'stores', 'post-categories', 'PAGES', 'products-99999'] as $name) {
            $this->get('/sitemap/'.$name.'.xml')->assertNotFound();
        }
    }

    public function test_output_is_cached_per_page_cache_version_and_refreshed_after_a_change(): void
    {
        ['plain' => $plain] = $this->catalog();
        Product::factory()->create(['category_id' => $plain->id, 'slug' => 'ghe-1']);

        $this->get('/sitemap/products-1.xml')->assertOk();
        $this->get('/sitemap.xml')->assertOk();

        DB::enableQueryLog();
        $this->get('/sitemap/products-1.xml')->assertOk();
        $this->get('/sitemap.xml')->assertOk();
        $queries = array_filter(DB::getQueryLog(), static fn (array $q): bool => str_contains($q['query'], 'products') || str_contains($q['query'], 'categories'));
        DB::disableQueryLog();

        $this->assertSame([], array_values($queries), 'a cached sitemap must not touch the catalogue tables');

        Product::factory()->create(['category_id' => $plain->id, 'slug' => 'ghe-2']);

        $this->assertContains('https://shop.test/ghe-massage/ghe-2', $this->locs('products-1'));
    }

    public function test_products_are_read_with_a_constant_number_of_queries(): void
    {
        ['plain' => $plain] = $this->catalog();
        Product::factory()->count(12)->withImages(3)->create(['category_id' => $plain->id]);

        DB::enableQueryLog();
        $this->get('/sitemap/products-1.xml')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(6, $count);
    }
}
