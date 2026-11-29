<?php

namespace Tests\Feature\Kernel;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Support\Cache\PageCacheVersion;
use App\Support\Routing\ResolvedSlug;
use App\Support\Routing\SlugResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Tests\TestCase;

class SlugResolverTest extends TestCase
{
    use RefreshDatabase;

    private SlugResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = app(SlugResolver::class);
    }

    public function test_resolved_slug_is_a_readonly_value(): void
    {
        $this->assertTrue((new ReflectionClass(ResolvedSlug::class))->isReadOnly());

        $category = Category::factory()->create();
        $resolved = new ResolvedSlug('rental', $category);

        $this->assertTrue($resolved->isRental());
        $this->assertFalse($resolved->isCategory());
        $this->assertSame('rental', $resolved->mode());
        $this->assertSame($category, $resolved->category());
        $this->assertNull($resolved->page());
        $this->assertNull((new ResolvedSlug('page', Page::factory()->create()))->mode());
    }

    public function test_it_resolves_an_active_root_category(): void
    {
        $category = Category::factory()->create(['slug' => 'ghe-massage']);

        $resolved = $this->resolver->resolveRoot('ghe-massage');

        $this->assertNotNull($resolved);
        $this->assertSame('category', $resolved->type);
        $this->assertTrue($resolved->model->is($category));
        $this->assertSame('sale', $resolved->mode());
    }

    public function test_it_resolves_a_rental_landing_by_rental_slug(): void
    {
        $category = Category::factory()->create(['slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien']);

        $resolved = $this->resolver->resolveRoot('thue-xe-nang-dien');

        $this->assertSame('rental', $resolved?->type);
        $this->assertTrue($resolved->model->is($category));
        $this->assertSame('category', $this->resolver->resolveRoot('xe-nang-dien')?->type);
    }

    public function test_it_resolves_an_active_page(): void
    {
        $page = Page::factory()->create(['slug' => 'chinh-sach-bao-hanh']);

        $resolved = $this->resolver->resolveRoot('chinh-sach-bao-hanh');

        $this->assertSame('page', $resolved?->type);
        $this->assertTrue($resolved->page()->is($page));
        $this->assertNull($resolved->category());
    }

    public function test_a_category_wins_over_a_page_with_the_same_slug(): void
    {
        Page::factory()->create(['slug' => 'may-lam-da']);
        $category = Category::factory()->create(['slug' => 'may-lam-da']);

        $resolved = $this->resolver->resolveRoot('may-lam-da');

        $this->assertSame('category', $resolved?->type);
        $this->assertTrue($resolved->model->is($category));
    }

    public function test_child_categories_inactive_entities_and_unknown_slugs_do_not_resolve(): void
    {
        $root = Category::factory()->create(['slug' => 'ghe-massage']);
        Category::factory()->childOf($root)->create(['slug' => 'ghe-massage-cao-cap']);
        Category::factory()->inactive()->create(['slug' => 'an', 'rental_slug' => 'thue-an']);
        Page::factory()->inactive()->create(['slug' => 'trang-an']);

        foreach (['ghe-massage-cao-cap', 'an', 'thue-an', 'trang-an', 'khong-co', '', ' '] as $slug) {
            $this->assertNull($this->resolver->resolveRoot($slug), "[$slug]");
        }
    }

    public function test_reserved_slugs_never_resolve(): void
    {
        config(['site.reserved_slugs' => ['khuyen-mai', 'Dai-Ly', '', null, ['x']]]);

        Category::factory()->create(['slug' => 'khuyen-mai']);
        Category::factory()->create(['slug' => 'xe', 'rental_slug' => 'dai-ly']);
        Page::factory()->create(['slug' => 'gio-hang']);
        Page::factory()->create(['slug' => 'backend']);

        foreach (['khuyen-mai', 'dai-ly', 'gio-hang', 'backend', 'tin-tuc', 'search'] as $slug) {
            $this->assertNull($this->resolver->resolveRoot($slug), $slug);
            $this->assertTrue($this->resolver->isReserved($slug), $slug);
        }

        $this->assertSame('category', $this->resolver->resolveRoot('xe')?->type);
    }

    public function test_it_tolerates_a_missing_or_broken_site_config(): void
    {
        Category::factory()->create(['slug' => 'ghe-massage']);

        foreach ([null, 'not-an-array', 5] as $broken) {
            config(['site' => null]);
            config(['site.reserved_slugs' => $broken]);

            $this->assertSame('category', $this->resolver->resolveRoot('ghe-massage')?->type);
            $this->assertTrue($this->resolver->isRootSlugTaken('gio-hang'));
            $this->assertFalse($this->resolver->isReserved('ghe-massage'));
        }
    }

    public function test_the_map_is_cached_per_page_cache_version(): void
    {
        Category::factory()->create(['slug' => 'ghe-massage']);
        $this->resolver->resolveRoot('ghe-massage');

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->assertNull($this->resolver->resolveRoot('khong-co'));
        $this->assertNull($this->resolver->resolveRoot('cung-khong-co'));
        $this->assertCount(0, $queries, 'unknown slugs cost no query');

        $this->assertNotNull($this->resolver->resolveRoot('ghe-massage'));
        $this->assertCount(1, $queries, 'a known slug costs one primary-key lookup');
    }

    public function test_changes_are_visible_at_once(): void
    {
        $this->assertNull($this->resolver->resolveRoot('may-chay-bo'));

        $category = Category::factory()->create(['slug' => 'may-chay-bo']);
        $this->assertSame('category', $this->resolver->resolveRoot('may-chay-bo')?->type);

        $category->update(['slug' => 'may-chay-bo-dien', 'rental_slug' => 'thue-may-chay-bo']);
        $this->assertNull($this->resolver->resolveRoot('may-chay-bo'));
        $this->assertSame('category', $this->resolver->resolveRoot('may-chay-bo-dien')?->type);
        $this->assertSame('rental', $this->resolver->resolveRoot('thue-may-chay-bo')?->type);

        $category->update(['is_active' => false]);
        $this->assertNull($this->resolver->resolveRoot('may-chay-bo-dien'));
        $this->assertNull($this->resolver->resolveRoot('thue-may-chay-bo'));

        $page = Page::factory()->create(['slug' => 'gioi-thieu']);
        $this->assertSame('page', $this->resolver->resolveRoot('gioi-thieu')?->type);
        $page->delete();
        $this->assertNull($this->resolver->resolveRoot('gioi-thieu'));
    }

    public function test_a_stale_map_never_returns_an_entity_that_no_longer_matches(): void
    {
        $category = Category::factory()->create(['slug' => 'ghe-massage']);
        $this->resolver->resolveRoot('ghe-massage');

        // Bulk write: no model event, so the cached map is stale.
        DB::table('categories')->where('id', $category->id)->update(['is_active' => false]);
        $this->assertNull($this->resolver->resolveRoot('ghe-massage'));

        DB::table('categories')->where('id', $category->id)->update(['is_active' => true, 'slug' => 'ghe-mat-xa']);
        $this->assertNull($this->resolver->resolveRoot('ghe-massage'));
        $this->assertNull($this->resolver->resolveRoot('ghe-mat-xa'), 'not in the stale map');

        $this->resolver->flush();
        $this->assertSame('category', $this->resolver->resolveRoot('ghe-mat-xa')?->type);

        DB::table('categories')->where('id', $category->id)->update(['slug' => 'ghe-moi']);
        PageCacheVersion::bump();
        $this->assertSame('category', $this->resolver->resolveRoot('ghe-moi')?->type);
    }

    public function test_is_root_slug_taken(): void
    {
        $root = Category::factory()->create(['slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien']);
        $inactive = Category::factory()->inactive()->create(['slug' => 'ngung-ban']);
        Category::factory()->childOf($root)->create(['slug' => 'xe-nang-tay']);
        $page = Page::factory()->create(['slug' => 'gioi-thieu']);
        Page::factory()->inactive()->create(['slug' => 'trang-an']);

        foreach (['xe-nang-dien', 'thue-xe-nang-dien', 'ngung-ban', 'gioi-thieu', 'trang-an', 'gio-hang', 'backend', ' Gioi-Thieu '] as $slug) {
            $this->assertTrue($this->resolver->isRootSlugTaken($slug), $slug);
        }

        // A child-category slug lives one level down and does not block a page.
        $this->assertFalse($this->resolver->isRootSlugTaken('xe-nang-tay'));
        $this->assertFalse($this->resolver->isRootSlugTaken('con-trong'));
        $this->assertFalse($this->resolver->isRootSlugTaken(''));

        // Editing an entity: its own slugs are free for itself, not for others.
        $this->assertFalse($this->resolver->isRootSlugTaken('xe-nang-dien', $root));
        $this->assertFalse($this->resolver->isRootSlugTaken('thue-xe-nang-dien', $root));
        $this->assertFalse($this->resolver->isRootSlugTaken('gioi-thieu', $page));
        $this->assertTrue($this->resolver->isRootSlugTaken('xe-nang-dien', $page));
        $this->assertTrue($this->resolver->isRootSlugTaken('gioi-thieu', $root));
        $this->assertTrue($this->resolver->isRootSlugTaken('ngung-ban', $root));
        $this->assertTrue($this->resolver->isRootSlugTaken('thue-xe-nang-dien', $inactive));

        // Reserved stays reserved, whoever asks.
        $this->assertTrue($this->resolver->isRootSlugTaken('tin-tuc', $page));

        // A page and a category with the same id must not hide each other.
        $this->assertTrue($this->resolver->isRootSlugTaken('gioi-thieu', new Category));
    }

    public function test_is_child_slug_taken_shares_one_namespace_below_a_root(): void
    {
        $root = Category::factory()->create(['slug' => 'ghe-massage']);
        $child = Category::factory()->childOf($root)->create(['slug' => 'ghe-massage-cao-cap']);
        $inRoot = Product::factory()->for($root)->create(['slug' => 'toshiko-t90']);
        $inChild = Product::factory()->for($child)->inactive()->create(['slug' => 'toshiko-t16']);

        $otherRoot = Category::factory()->create(['slug' => 'may-chay-bo']);
        $otherChild = Category::factory()->childOf($otherRoot)->create(['slug' => 'may-chay-bo-dien']);
        Product::factory()->for($otherChild)->create(['slug' => 'toshiko-x9']);

        foreach (['ghe-massage-cao-cap', 'toshiko-t90', 'toshiko-t16'] as $slug) {
            $this->assertTrue($this->resolver->isChildSlugTaken($root, $slug), $slug);
            // Passing a child category means "below its root".
            $this->assertTrue($this->resolver->isChildSlugTaken($child, $slug), $slug);
            $this->assertFalse($this->resolver->isChildSlugTaken($otherRoot, $slug), $slug);
        }

        $this->assertFalse($this->resolver->isChildSlugTaken($root, 'toshiko-x9'));
        $this->assertFalse($this->resolver->isChildSlugTaken($root, 'may-chay-bo-dien'));
        $this->assertFalse($this->resolver->isChildSlugTaken($root, 'con-trong'));
        $this->assertFalse($this->resolver->isChildSlugTaken($root, ''));
        // Reserved first segments are fine one level down ("/ghe-massage/search").
        $this->assertFalse($this->resolver->isChildSlugTaken($root, 'search'));

        $this->assertFalse($this->resolver->isChildSlugTaken($root, 'ghe-massage-cao-cap', $child));
        $this->assertFalse($this->resolver->isChildSlugTaken($root, 'toshiko-t90', $inRoot));
        $this->assertFalse($this->resolver->isChildSlugTaken($root, 'toshiko-t16', $inChild));
        // A product cannot take the slug of a child category, and the other way round.
        $this->assertTrue($this->resolver->isChildSlugTaken($root, 'ghe-massage-cao-cap', $inRoot));
        $this->assertTrue($this->resolver->isChildSlugTaken($root, 'toshiko-t90', $child));
        $this->assertFalse($this->resolver->isChildSlugTaken(new Category, 'toshiko-t90'));
    }
}
