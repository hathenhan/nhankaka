<?php

namespace Tests\Feature\Perf;

use App\Models\Category;
use App\Models\Product;
use App\Services\Perf\PageCacheWarmer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PageCacheWarmTest extends TestCase
{
    use RefreshDatabase;

    public function test_paths_cover_home_roots_rental_landings_and_most_viewed_products(): void
    {
        $massage = Category::factory()->create(['slug' => 'ghe-massage', 'sort_order' => 1]);
        $forklift = Category::factory()->withRental()->create(['slug' => 'xe-nang-dien', 'rental_slug' => 'thue-xe-nang-dien', 'sort_order' => 2]);
        $child = Category::factory()->childOf($massage)->create(['slug' => 'ghe-massage-cao-cap']);
        Category::factory()->inactive()->create(['slug' => 'an-di']);

        Product::factory()->for($child)->create(['slug' => 'ghe-t90', 'view_count' => 500]);
        Product::factory()->for($forklift)->create(['slug' => 'xe-nang-x1', 'view_count' => 900]);
        Product::factory()->for($massage)->create(['slug' => 'ghe-it-xem', 'view_count' => 1]);
        Product::factory()->for($massage)->inactive()->create(['slug' => 'ghe-tat', 'view_count' => 9999]);

        $paths = app(PageCacheWarmer::class)->paths(2);

        $this->assertSame([
            '/',
            '/ghe-massage',
            '/xe-nang-dien',
            '/thue-xe-nang-dien',
            '/xe-nang-dien/xe-nang-x1',
            '/ghe-massage/ghe-t90',
        ], $paths);
    }

    public function test_warm_command_fills_the_cache_through_the_http_kernel(): void
    {
        $renders = 0;
        Route::middleware(['web', 'page-cache'])->get('/', function () use (&$renders) {
            $renders++;

            return response('<html><h1>Trang chủ</h1></html>');
        });

        $this->artisan('page-cache:warm', ['--products' => 0])
            ->expectsOutputToContain('1 page(s) requested, 0 failed.')
            ->assertSuccessful();

        $this->assertSame(1, $renders);

        config(['session.driver' => 'array']);
        $this->get('/')->assertOk()->assertHeader('X-Page-Cache', 'HIT');
        $this->assertSame(1, $renders);
    }

    public function test_warm_command_fails_when_a_page_errors(): void
    {
        Route::middleware(['web', 'page-cache'])->get('/', fn () => abort(500));

        $this->artisan('page-cache:warm', ['--products' => 0])
            ->expectsOutputToContain('1 page(s) requested, 1 failed.')
            ->assertFailed();
    }
}
