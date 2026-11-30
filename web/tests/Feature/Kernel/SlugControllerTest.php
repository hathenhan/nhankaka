<?php

namespace Tests\Feature\Kernel;

use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Content\PageController;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Support\Routing\SlugResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tests\TestCase;

class SlugControllerTest extends TestCase
{
    use RefreshDatabase;

    private Category $root;

    private Category $child;

    private Category $rentalRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(CategoryController::class, fn () => new FakeCategoryController);
        $this->app->bind(ProductController::class, fn () => new FakeProductController);
        $this->app->bind(PageController::class, fn () => new FakePageController);

        $this->root = Category::factory()->create(['slug' => 'ghe-massage']);
        $this->child = Category::factory()->childOf($this->root)->create(['slug' => 'ghe-massage-cao-cap']);
        $this->rentalRoot = Category::factory()->industrial()->create([
            'slug' => 'xe-nang-dien',
            'rental_slug' => 'thue-xe-nang-dien',
        ]);
    }

    public function test_root_category_goes_to_the_category_controller_in_sale_mode(): void
    {
        $this->get('/ghe-massage?sort=gia')->assertOk()->assertExactJson([
            'handler' => 'category',
            'id' => $this->root->id,
            'mode' => 'sale',
            'path' => 'ghe-massage',
            'injected' => true,
        ]);
    }

    public function test_rental_slug_goes_to_the_category_controller_in_rental_mode(): void
    {
        $this->get('/thue-xe-nang-dien')->assertOk()
            ->assertJsonPath('handler', 'category')
            ->assertJsonPath('id', $this->rentalRoot->id)
            ->assertJsonPath('mode', 'rental');

        $this->get('/xe-nang-dien')->assertOk()->assertJsonPath('mode', 'sale');
    }

    public function test_page_goes_to_the_page_controller(): void
    {
        $page = Page::factory()->create(['slug' => 'chinh-sach-bao-hanh']);

        $this->get('/chinh-sach-bao-hanh')->assertOk()->assertExactJson(['handler' => 'page', 'id' => $page->id]);
    }

    public function test_unknown_reserved_and_malformed_root_slugs_are_404(): void
    {
        // A reserved first segment without a route of its own (/gio-hang is the cart page of the sales module).
        Page::factory()->create(['slug' => 'api']);
        Category::factory()->inactive()->create(['slug' => 'ngung-ban']);

        foreach (['/khong-co', '/api', '/ngung-ban', '/ghe-massage-cao-cap', '/ghe_massage', '/ghe.massage', '/gh%E1%BA%BF'] as $url) {
            $this->get($url)->assertNotFound();
        }

        // Upper case is sent to the lower-case URL (NormalizeUrl), which then answers for itself.
        $this->get('/Ghe-Massage')->assertMovedPermanently()->assertRedirect('/ghe-massage');
    }

    public function test_child_category_wins_over_a_product_with_the_same_slug(): void
    {
        Product::factory()->for($this->root)->create(['slug' => 'trung-ten']);
        $category = Category::factory()->childOf($this->root)->create(['slug' => 'trung-ten-2']);
        // Force the clash the admin forms normally prevent.
        Product::factory()->for($this->root)->create(['slug' => 'ghe-massage-cao-cap']);

        $this->get('/ghe-massage/ghe-massage-cao-cap')->assertOk()
            ->assertJsonPath('handler', 'category')
            ->assertJsonPath('id', $this->child->id)
            ->assertJsonPath('mode', 'sale')
            ->assertJsonPath('parent_loaded', true);

        $this->get('/ghe-massage/trung-ten-2')->assertOk()->assertJsonPath('id', $category->id);
        $this->get('/ghe-massage/trung-ten')->assertOk()->assertJsonPath('handler', 'product');
    }

    public function test_product_under_its_root_goes_to_the_product_controller(): void
    {
        $inRoot = Product::factory()->for($this->root)->create(['slug' => 'toshiko-t90']);
        $inChild = Product::factory()->for($this->child)->create(['slug' => 'toshiko-t16']);

        $this->get('/ghe-massage/toshiko-t90')->assertOk()->assertExactJson([
            'handler' => 'product',
            'id' => $inRoot->id,
            'mode' => 'sale',
            'url' => '/ghe-massage/toshiko-t90',
            'injected' => true,
        ]);

        // Filed under a child category: still a two-segment URL below the root.
        $this->get('/ghe-massage/toshiko-t16')->assertOk()
            ->assertJsonPath('id', $inChild->id)
            ->assertJsonPath('url', '/ghe-massage/toshiko-t16');
    }

    public function test_rental_product_page(): void
    {
        $forklift = Product::factory()->for($this->rentalRoot)->rentable()->create(['slug' => 'xe-nang-2-tan']);

        $this->get('/thue-xe-nang-dien/xe-nang-2-tan')->assertOk()
            ->assertJsonPath('handler', 'product')
            ->assertJsonPath('id', $forklift->id)
            ->assertJsonPath('mode', 'rental');

        $this->get('/xe-nang-dien/xe-nang-2-tan')->assertOk()->assertJsonPath('mode', 'sale');
    }

    public function test_a_product_that_cannot_be_rented_is_redirected_from_the_rental_url_to_its_sale_page(): void
    {
        Product::factory()->for($this->rentalRoot)->create(['slug' => 'xe-nang-chi-ban']);

        $this->get('/thue-xe-nang-dien/xe-nang-chi-ban?utm_source=zalo')
            ->assertStatus(301)
            ->assertRedirect('/xe-nang-dien/xe-nang-chi-ban?utm_source=zalo');
    }

    public function test_a_child_category_is_not_served_below_a_rental_landing(): void
    {
        Category::factory()->childOf($this->rentalRoot)->create(['slug' => 'xe-nang-tay']);

        $this->get('/xe-nang-dien/xe-nang-tay')->assertOk()->assertJsonPath('handler', 'category');
        $this->get('/thue-xe-nang-dien/xe-nang-tay')->assertNotFound();
    }

    public function test_a_product_requested_under_another_root_is_redirected_to_its_canonical_url(): void
    {
        Product::factory()->for($this->child)->create(['slug' => 'toshiko-t16']);
        Product::factory()->for($this->rentalRoot)->rentable()->create(['slug' => 'xe-nang-2-tan']);
        $otherRental = Category::factory()->create(['slug' => 'may-lam-da', 'rental_slug' => 'thue-may-lam-da']);

        // Sale mode → canonical sale URL, query string kept as sent.
        $this->get('/xe-nang-dien/toshiko-t16?b=2&a=1')
            ->assertStatus(301)
            ->assertRedirect('/ghe-massage/toshiko-t16?b=2&a=1');

        $this->get('/ghe-massage/xe-nang-2-tan')->assertStatus(301)->assertRedirect('/xe-nang-dien/xe-nang-2-tan');

        // Rental mode → the rental URL when the product has one…
        $this->get('/thue-may-lam-da/xe-nang-2-tan')->assertStatus(301)->assertRedirect('/thue-xe-nang-dien/xe-nang-2-tan');

        // …and the sale URL when it has none.
        $this->get('/thue-xe-nang-dien/toshiko-t16')->assertStatus(301)->assertRedirect('/ghe-massage/toshiko-t16');

        $this->assertNotNull($otherRental->rental_url);
    }

    public function test_child_level_404s(): void
    {
        Page::factory()->create(['slug' => 'gioi-thieu']);
        Product::factory()->for($this->root)->inactive()->create(['slug' => 'an']);
        Product::factory()->for($this->root)->scheduled()->create(['slug' => 'sap-ra-mat']);
        Product::factory()->for($this->root)->create(['slug' => 'toshiko-t90']);
        Category::factory()->childOf($this->root)->inactive()->create(['slug' => 'nhom-an']);

        $hidden = Category::factory()->inactive()->create(['slug' => 'nganh-an']);
        Product::factory()->for($hidden)->create(['slug' => 'trong-nganh-an']);

        foreach ([
            '/ghe-massage/khong-co',
            '/ghe-massage/an',
            '/ghe-massage/sap-ra-mat',
            '/ghe-massage/nhom-an',
            '/khong-co/toshiko-t90',          // unknown first segment: no redirect, even for a real product
            '/gioi-thieu/toshiko-t90',        // a page has nothing below it
            '/gio-hang/toshiko-t90',          // reserved
            '/nganh-an/trong-nganh-an',       // inactive root
            '/ghe-massage/trong-nganh-an',    // canonical URL would be a 404: no redirect
            '/ghe-massage/toshiko-t90/extra',
        ] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->get('/ghe-massage/Toshiko-T90')->assertMovedPermanently()->assertRedirect('/ghe-massage/toshiko-t90');
    }
}

class FakeCategoryController
{
    public function show(Request $request, Category $category, string $mode, SlugResolver $injected): JsonResponse
    {
        $data = [
            'handler' => 'category',
            'id' => $category->id,
            'mode' => $mode,
        ];

        if ($category->parent_id === null) {
            $data += ['path' => $request->path(), 'injected' => $injected instanceof SlugResolver];
        } else {
            $data += ['parent_loaded' => $category->relationLoaded('parent')];
        }

        return response()->json($data);
    }
}

class FakeProductController
{
    public function show(SlugResolver $injected, Request $request, Product $product, string $mode): JsonResponse
    {
        return response()->json([
            'handler' => 'product',
            'id' => $product->id,
            'mode' => $mode,
            'url' => $product->url,
            'injected' => $injected instanceof SlugResolver,
        ]);
    }
}

class FakePageController
{
    public function show(Request $request, Page $page): JsonResponse
    {
        return response()->json(['handler' => 'page', 'id' => $page->id]);
    }
}
