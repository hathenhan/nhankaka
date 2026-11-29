<?php

namespace Tests\Feature\Catalog\Browse;

use App\Models\Brand;
use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Models\Product;
use App\Models\RentalPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CategoryListingTest extends TestCase
{
    use RefreshDatabase;

    private Category $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);
    }

    /**
     * Product names in the order of the main grid (the hot-sale rail is skipped).
     *
     * @return list<string>
     */
    private function gridNames(TestResponse $response): array
    {
        $html = (string) $response->getContent();
        $start = strpos($html, 'id="san-pham"');
        $this->assertNotFalse($start, 'listing grid missing');
        $html = substr($html, $start);

        preg_match_all('/<article\s+data-product-id="(\d+)"/', $html, $matches);

        return Product::query()->whereKey($matches[1])->pluck('name', 'id')
            ->pipe(fn ($names) => array_map(fn ($id) => $names[$id], $matches[1]));
    }

    private function product(array $attributes = [], ?Category $category = null): Product
    {
        return Product::factory()->create(['category_id' => ($category ?? $this->root)->getKey(), ...$attributes]);
    }

    /**
     * @return array{0: FilterGroup, 1: FilterOption, 2: FilterOption, 3: FilterOption}
     */
    private function rollerGroup(): array
    {
        $group = FilterGroup::factory()->create(['category_id' => $this->root->getKey(), 'name' => 'Con lăn massage', 'code' => 'con-lan']);
        $options = [];

        foreach (['3d' => '3D', '4d' => '4D', '5d' => '5D'] as $slug => $name) {
            $options[] = FilterOption::factory()->create(['filter_group_id' => $group->getKey(), 'slug' => $slug, 'name' => $name]);
        }

        return [$group, ...$options];
    }

    public function test_root_listing_renders_products_of_its_tree_and_extra_categories(): void
    {
        $child = Category::factory()->childOf($this->root)->create(['slug' => 'ghe-massage-cao-cap', 'name' => 'Ghế massage cao cấp']);
        $other = Category::factory()->create(['slug' => 'may-chay-bo']);

        $this->product(['name' => 'Ghế gốc A']);
        $this->product(['name' => 'Ghế con B'], $child);
        $extra = $this->product(['name' => 'Máy chạy bộ kiêm ghế C'], $other);
        $extra->extraCategories()->attach($this->root);
        $this->product(['name' => 'Máy chạy bộ D'], $other);
        $this->product(['name' => 'Ghế ẩn E', 'is_active' => false]);
        $this->product(['name' => 'Ghế hẹn giờ F', 'published_at' => now()->addDay()]);

        $response = $this->get('/ghe-massage')->assertOk();
        $names = $this->gridNames($response);

        sort($names);
        $this->assertSame(['Ghế con B', 'Ghế gốc A', 'Máy chạy bộ kiêm ghế C'], $names);
        $response->assertSee('<h1', false)->assertSee('Ghế massage cao cấp');
        $this->assertSame(1, substr_count((string) $response->getContent(), '<h1'));
    }

    public function test_child_listing_contains_only_its_products_and_extra_ones(): void
    {
        $child = Category::factory()->childOf($this->root)->create(['slug' => 'ghe-massage-cao-cap']);
        $this->product(['name' => 'Ghế gốc A']);
        $this->product(['name' => 'Ghế con B'], $child);
        $this->product(['name' => 'Ghế gốc C'])->extraCategories()->attach($child);

        $names = $this->gridNames($this->get('/ghe-massage/ghe-massage-cao-cap')->assertOk());

        sort($names);
        $this->assertSame(['Ghế con B', 'Ghế gốc C'], $names);
    }

    public function test_filters_single_option_or_within_group_and_across_groups(): void
    {
        [, $o3d, $o4d, $o5d] = $this->rollerGroup();
        $rail = FilterGroup::factory()->create(['category_id' => $this->root->getKey(), 'name' => 'Ray', 'code' => 'ray']);
        $railL = FilterOption::factory()->create(['filter_group_id' => $rail->getKey(), 'slug' => 'ray-l', 'name' => 'Ray L']);

        $this->product(['name' => 'A 3D'])->filterOptions()->attach([$o3d->id]);
        $this->product(['name' => 'B 4D ray L'])->filterOptions()->attach([$o4d->id, $railL->id]);
        $this->product(['name' => 'C 5D'])->filterOptions()->attach([$o5d->id]);
        $this->product(['name' => 'D 4D'])->filterOptions()->attach([$o4d->id]);

        $single = $this->gridNames($this->get('/ghe-massage?con-lan=4d'));
        sort($single);
        $this->assertSame(['B 4D ray L', 'D 4D'], $single);

        $or = $this->gridNames($this->get('/ghe-massage?con-lan=3d,5d'));
        sort($or);
        $this->assertSame(['A 3D', 'C 5D'], $or);

        // Array form (a form posted without JavaScript) works too.
        $array = $this->gridNames($this->get('/ghe-massage?con-lan[]=3d&con-lan[]=5d'));
        sort($array);
        $this->assertSame(['A 3D', 'C 5D'], $array);

        $and = $this->gridNames($this->get('/ghe-massage?con-lan=4d,5d&ray=ray-l'));
        $this->assertSame(['B 4D ray L'], $and);
    }

    public function test_unknown_filter_values_are_ignored(): void
    {
        $this->rollerGroup();
        $this->product(['name' => 'A']);
        $this->product(['name' => 'B']);

        $this->assertCount(2, $this->gridNames($this->get('/ghe-massage?con-lan=khong-co&mau=do&gia=abc&sort=lung-tung')->assertOk()));
    }

    public function test_price_range_and_brand_filters(): void
    {
        $toshiko = Brand::factory()->create(['name' => 'Toshiko', 'slug' => 'toshiko']);
        $kagawa = Brand::factory()->create(['name' => 'Kagawa', 'slug' => 'kagawa']);

        $this->product(['name' => 'Rẻ', 'price' => 8_000_000, 'brand_id' => $toshiko->id]);
        $this->product(['name' => 'Vừa', 'price' => 15_000_000, 'brand_id' => $kagawa->id]);
        $this->product(['name' => 'Biên', 'price' => 20_000_000, 'brand_id' => $toshiko->id]);
        $this->product(['name' => 'Đắt', 'price' => 60_000_000, 'brand_id' => $toshiko->id]);
        $this->product(['name' => 'Liên hệ'])->forceFill(['price' => 0, 'price_on_request' => true])->save();

        $range = $this->gridNames($this->get('/ghe-massage?gia=10-20'));
        $this->assertSame(['Vừa'], $range);

        $open = $this->gridNames($this->get('/ghe-massage?gia=20-'));
        sort($open);
        $this->assertSame(['Biên', 'Đắt'], $open);

        $brand = $this->gridNames($this->get('/ghe-massage?thuong-hieu=kagawa'));
        $this->assertSame(['Vừa'], $brand);

        $both = $this->gridNames($this->get('/ghe-massage?thuong-hieu=toshiko&gia=0-30'));
        sort($both);
        $this->assertSame(['Biên', 'Rẻ'], $both);
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function sorts(): array
    {
        return [
            'featured' => ['', ['Nổi bật', 'Bán chạy', 'Mới', 'Giảm sâu', 'Rẻ']],
            'price asc' => ['gia-tang', ['Rẻ', 'Bán chạy', 'Mới', 'Giảm sâu', 'Nổi bật']],
            'price desc' => ['gia-giam', ['Nổi bật', 'Giảm sâu', 'Mới', 'Bán chạy', 'Rẻ']],
            'discount' => ['khuyen-mai', ['Giảm sâu', 'Bán chạy', 'Nổi bật', 'Mới', 'Rẻ']],
            'best selling' => ['ban-chay', ['Bán chạy', 'Nổi bật', 'Mới', 'Giảm sâu', 'Rẻ']],
            'newest' => ['moi-nhat', ['Mới', 'Rẻ', 'Giảm sâu', 'Bán chạy', 'Nổi bật']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('sorts')]
    public function test_sort_orders(string $sort, array $expected): void
    {
        $this->product(['name' => 'Nổi bật', 'price' => 50_000_000, 'is_featured' => true, 'sold_count' => 10, 'published_at' => now()->subDays(50)]);
        $this->product(['name' => 'Bán chạy', 'price' => 10_000_000, 'list_price' => 12_000_000, 'sold_count' => 900, 'published_at' => now()->subDays(40)]);
        $this->product(['name' => 'Giảm sâu', 'price' => 30_000_000, 'list_price' => 60_000_000, 'sold_count' => 5, 'published_at' => now()->subDays(20)]);
        $this->product(['name' => 'Mới', 'price' => 20_000_000, 'sold_count' => 7, 'published_at' => now()->subDay()]);
        $this->product(['name' => 'Rẻ', 'price' => 5_000_000, 'sold_count' => 0, 'published_at' => now()->subDays(10)]);

        $url = '/ghe-massage'.($sort === '' ? '' : '?sort='.$sort);

        $this->assertSame($expected, $this->gridNames($this->get($url)->assertOk()));
    }

    public function test_pagination_and_404_beyond_last_page(): void
    {
        Product::factory()->count(30)->create(['category_id' => $this->root->getKey()]);

        $first = $this->get('/ghe-massage')->assertOk();
        $this->assertCount(24, $this->gridNames($first));
        $first->assertSee('<link rel="next" href="'.url('/ghe-massage?page=2').'"', false);

        $second = $this->get('/ghe-massage?page=2')->assertOk();
        $this->assertCount(6, $this->gridNames($second));
        $second->assertSee('<link rel="canonical" href="'.url('/ghe-massage?page=2').'"', false)
            ->assertSee('<link rel="prev" href="'.url('/ghe-massage').'"', false);

        $this->get('/ghe-massage?page=3')->assertNotFound();
        $this->get('/ghe-massage?page=1')->assertOk();
    }

    public function test_canonical_and_robots_for_filtered_sorted_and_empty_listings(): void
    {
        [, , $o4d] = $this->rollerGroup();
        $this->product()->filterOptions()->attach($o4d->id);

        $plain = $this->get('/ghe-massage')->assertOk();
        $plain->assertSee('<link rel="canonical" href="'.url('/ghe-massage').'"', false)
            ->assertSee('content="index, follow', false);

        $filtered = $this->get('/ghe-massage?con-lan=4d&utm_source=x')->assertOk();
        $filtered->assertSee('<link rel="canonical" href="'.url('/ghe-massage').'"', false)
            ->assertSee('content="noindex, follow"', false);

        $this->get('/ghe-massage?sort=gia-tang')->assertOk()->assertSee('content="noindex, follow"', false);

        $empty = $this->get('/ghe-massage?con-lan=5d')->assertOk();
        $empty->assertSee('Không có sản phẩm phù hợp bộ lọc')->assertSee('content="noindex, follow"', false);

        $emptyCategory = Category::factory()->create(['slug' => 'trong']);
        $this->get('/trong')->assertOk()->assertSee('Chưa có sản phẩm')->assertSee('content="noindex, follow"', false);
    }

    public function test_json_ld_lists_breadcrumb_collection_items_and_faq(): void
    {
        $child = Category::factory()->childOf($this->root)->create(['slug' => 'cao-cap', 'name' => 'Cao cấp']);
        $a = $this->product(['name' => 'Ghế A', 'sold_count' => 10], $child);
        $b = $this->product(['name' => 'Ghế B', 'sold_count' => 5], $child);

        $graph = $this->jsonLd($this->get('/ghe-massage/cao-cap')->assertOk());
        $types = array_column($graph, '@type');

        $this->assertContains('BreadcrumbList', $types);
        $this->assertContains('CollectionPage', $types);
        $this->assertContains('FAQPage', $types);

        $list = collect($graph)->firstWhere('@type', 'ItemList');
        $this->assertSame([url('/ghe-massage/'.$a->slug), url('/ghe-massage/'.$b->slug)], array_column($list['itemListElement'], 'url'));

        $crumbs = collect($graph)->firstWhere('@type', 'BreadcrumbList');
        $this->assertSame(['Trang chủ', 'Ghế massage', 'Cao cấp'], array_column($crumbs['itemListElement'], 'name'));
    }

    public function test_hot_sale_rail_and_rental_cross_link(): void
    {
        $this->root->forceFill(['rental_slug' => 'thue-ghe-massage', 'rental_name' => 'Thuê ghế massage'])->save();
        Product::factory()->hotSale()->count(5)->create(['category_id' => $this->root->getKey()]);

        $response = $this->get('/ghe-massage')->assertOk();
        $response->assertSee('Hot Sale')->assertSee('href="/thue-ghe-massage"', false);

        $html = (string) $response->getContent();
        $rail = substr($html, strpos($html, 'hot-sale-title'), strpos($html, 'id="san-pham"') - strpos($html, 'hot-sale-title'));
        $this->assertSame(4, substr_count($rail, '<article'));

        // Filtered pages drop the rail.
        $this->get('/ghe-massage?sort=gia-tang')->assertDontSee('hot-sale-title', false);
    }

    public function test_rental_landing_lists_only_rentable_products_cheapest_first(): void
    {
        $root = Category::factory()->industrial()->create(['slug' => 'xe-nang-dien', 'name' => 'Xe nâng điện', 'rental_slug' => 'thue-xe-nang-dien', 'rental_name' => 'Thuê xe nâng điện']);
        $expensive = Product::factory()->create(['category_id' => $root->id, 'name' => 'Xe đắt', 'allows_rental' => true]);
        RentalPlan::factory()->monthly()->for($expensive)->create(['price_per_unit' => 20_000_000]);
        $cheap = Product::factory()->create(['category_id' => $root->id, 'name' => 'Xe rẻ', 'allows_rental' => true]);
        RentalPlan::factory()->monthly()->for($cheap)->create(['price_per_unit' => 9_000_000]);
        $noPlan = Product::factory()->create(['category_id' => $root->id, 'name' => 'Xe không gói', 'allows_rental' => true]);
        RentalPlan::factory()->monthly()->inactive()->for($noPlan)->create();
        Product::factory()->create(['category_id' => $root->id, 'name' => 'Xe chỉ bán']);

        $response = $this->get('/thue-xe-nang-dien')->assertOk();

        $this->assertSame(['Xe rẻ', 'Xe đắt'], $this->gridNames($response));
        $response->assertSee('Thuê xe nâng điện')
            ->assertSee('href="/thue-xe-nang-dien/'.$cheap->slug.'"', false)
            ->assertSee('/bao-gia?need=rent&amp;category=xe-nang-dien', false)
            ->assertSee('href="/chinh-sach-cho-thue"', false);

        $graph = $this->jsonLd($response);
        $list = collect($graph)->firstWhere('@type', 'ItemList');
        $this->assertSame(url('/thue-xe-nang-dien/'.$cheap->slug), $list['itemListElement'][0]['url']);
        $rentalNodes = collect($graph)->where('@type', 'Product')->values();
        $this->assertCount(2, $rentalNodes);
        $this->assertSame('http://purl.org/goodrelations/v1#LeaseOut', $rentalNodes[0]['offers'][0]['businessFunction']);
    }

    public function test_listing_runs_without_lazy_loading_and_with_bounded_queries(): void
    {
        [, , $o4d] = $this->rollerGroup();
        $child = Category::factory()->childOf($this->root)->create();
        Product::factory()->count(12)->withImages(1)->withBrand()->create(['category_id' => $this->root->getKey()]);
        Product::factory()->count(12)->hotSale()->rentable()->create(['category_id' => $child->getKey()])
            ->each(fn (Product $product) => $product->filterOptions()->attach($o4d->id));

        $this->get('/ghe-massage')->assertOk();

        \DB::flushQueryLog();
        \DB::enableQueryLog();
        cache()->flush();
        $this->get('/ghe-massage?page=1&sort=ban-chay')->assertOk();
        $count = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertLessThanOrEqual(25, $count, 'listing query count grew: '.$count);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function jsonLd(TestResponse $response): array
    {
        preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', (string) $response->getContent(), $match);
        $this->assertNotEmpty($match, 'JSON-LD missing');

        $data = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);

        return $data['@graph'];
    }
}
