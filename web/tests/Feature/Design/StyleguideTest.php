<?php

namespace Tests\Feature\Design;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class StyleguideTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_styleguide_renders_every_section(): void
    {
        $response = $this->get('/__styleguide');

        $response->assertOk();
        $response->assertSee('Styleguide Toshiko');

        foreach (['sg-tokens', 'sg-buttons', 'sg-small', 'sg-cards', 'sg-forms', 'sg-lead', 'sg-nav', 'sg-widgets', 'sg-content'] as $section) {
            $response->assertSee('id="'.$section.'"', false);
        }

        // Header, mega menu and footer are fed by the seeded categories and pages.
        $response->assertSee('Danh mục sản phẩm');
        $response->assertSee('href="/thue-xe-nang-dien"', false);
        $response->assertSee('Chính sách bảo hành');
        $response->assertSee('Trả góp 0%');
        $response->assertSee('Liên hệ báo giá');
    }

    public function test_it_persists_a_demo_catalogue_once(): void
    {
        $this->get('/__styleguide')->assertOk();

        $categories = Category::query()->count();
        $products = Product::query()->count();

        $this->assertGreaterThan(8, $categories);
        $this->assertSame(8, $products);
        $this->assertSame($products, Product::query()->where('is_demo', true)->count());

        $this->get('/__styleguide')->assertOk();

        $this->assertSame($categories, Category::query()->count());
        $this->assertSame($products, Product::query()->count());
    }

    public function test_it_leaves_an_existing_catalogue_untouched(): void
    {
        $category = Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage']);
        Product::factory()->for($category)->create(['name' => 'Ghế massage Toshiko T86 Pro']);

        $this->get('/__styleguide')
            ->assertOk()
            ->assertSee('Ghế massage Toshiko T86 Pro');

        $this->assertSame(1, Category::query()->count());
        $this->assertSame(1, Product::query()->count());
    }

    public function test_the_route_is_only_registered_outside_production(): void
    {
        $this->assertContains('__styleguide', $this->urisOfPerfRoutes('testing'));
        $this->assertContains('__styleguide', $this->urisOfPerfRoutes('local'));
        $this->assertNotContains('__styleguide', $this->urisOfPerfRoutes('production'));
        $this->assertNotContains('__styleguide', $this->urisOfPerfRoutes('staging'));
    }

    /**
     * Load routes/web/perf.php into a fresh router under the given environment.
     *
     * @return list<string>
     */
    private function urisOfPerfRoutes(string $environment): array
    {
        $originalEnvironment = $this->app['env'];
        $originalRouter = $this->app['router'];
        $router = new Router($this->app['events'], $this->app);

        $this->app['env'] = $environment;
        Route::swap($router);

        try {
            require base_path('routes/web/perf.php');
        } finally {
            $this->app['env'] = $originalEnvironment;
            Route::swap($originalRouter);
        }

        return array_map(static fn ($route): string => $route->uri(), $router->getRoutes()->getRoutes());
    }
}
