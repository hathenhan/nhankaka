<?php

namespace Tests\Feature\Kernel;

use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Content\PageController;
use App\Http\Middleware\ApplyRedirects;
use App\Http\Middleware\CaptureAttribution;
use App\Http\Middleware\PageCache;
use App\Http\Middleware\SecurityHeaders;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

class RoutingSkeletonTest extends TestCase
{
    public function test_web_php_only_loads_the_module_files_in_the_contract_order(): void
    {
        $source = (string) file_get_contents(base_path('routes/web.php'));

        preg_match_all("#require __DIR__\\.'/web/([a-z0-9]+)\\.php';#", $source, $matches);

        $this->assertSame(['seo', 'account', 'cart', 'payment', 'b2b', 'content', 'perf', 'catalog'], $matches[1]);
        $this->assertStringNotContainsString('Route::', $source);

        foreach ($matches[1] as $module) {
            $this->assertFileExists(base_path("routes/web/{$module}.php"));
        }
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function catalogRoutes(): array
    {
        $ns = 'App\\Http\\Controllers\\Catalog\\';

        return [
            'catalog.home' => ['catalog.home', 'GET', '/', $ns.'HomeController'],
            'catalog.search' => ['catalog.search', 'GET', 'search', $ns.'SearchController@index'],
            'catalog.suggest' => ['catalog.suggest', 'GET', 'search/goi-y', $ns.'SearchController@suggest'],
            'compare.show' => ['compare.show', 'GET', 'so-sanh', $ns.'CompareController@show'],
            'compare.add' => ['compare.add', 'POST', 'so-sanh/them', $ns.'CompareController@add'],
            'compare.remove' => ['compare.remove', 'POST', 'so-sanh/xoa', $ns.'CompareController@remove'],
            'compare.clear' => ['compare.clear', 'POST', 'so-sanh/xoa-tat-ca', $ns.'CompareController@clear'],
            'compare.status' => ['compare.status', 'GET', 'so-sanh/trang-thai', $ns.'CompareController@status'],
            'reviews.store' => ['reviews.store', 'POST', 'san-pham/{product}/danh-gia', $ns.'ReviewController@store'],
            'questions.store' => ['questions.store', 'POST', 'san-pham/{product}/hoi-dap', $ns.'QuestionController@store'],
            'products.view' => ['products.view', 'POST', 'san-pham/{product}/luot-xem', $ns.'ProductViewController'],
            'catalog.slug' => ['catalog.slug', 'GET', '{slug}', $ns.'SlugController@root'],
            'catalog.child' => ['catalog.child', 'GET', '{slug}/{child}', $ns.'SlugController@child'],
        ];
    }

    #[DataProvider('catalogRoutes')]
    public function test_catalog_route(string $name, string $method, string $uri, string $action): void
    {
        $route = Route::getRoutes()->getByName($name);

        $this->assertNotNull($route, $name);
        $this->assertContains($method, $route->methods());
        $this->assertSame($uri, $route->uri());
        $this->assertSame($action, $route->getActionName());
        $this->assertContains('web', $route->gatherMiddleware());

        if (str_contains($uri, '{product}')) {
            $this->assertSame('slug', $route->bindingFieldFor('product'));
        }
    }

    public function test_page_cache_and_throttles_sit_on_the_right_routes(): void
    {
        $middleware = fn (string $name): array => Route::getRoutes()->getByName($name)->gatherMiddleware();

        foreach (['catalog.home', 'catalog.search', 'catalog.slug', 'catalog.child'] as $name) {
            $this->assertContains('page-cache', $middleware($name), $name);
        }

        foreach (['catalog.suggest', 'compare.show', 'compare.add', 'compare.remove', 'compare.clear', 'compare.status', 'reviews.store', 'questions.store', 'products.view'] as $name) {
            $this->assertNotContains('page-cache', $middleware($name), $name);
        }

        // Each numeric throttle names its own bucket (third argument).
        $this->assertContains('throttle:60,1,search-suggest', $middleware('catalog.suggest'));
        $this->assertContains('throttle:forms', $middleware('reviews.store'));
        $this->assertContains('throttle:forms', $middleware('questions.store'));
        $this->assertContains('throttle:30,1,product-view', $middleware('products.view'));
    }

    public function test_the_catch_alls_are_constrained_fallback_routes(): void
    {
        $root = Route::getRoutes()->getByName('catalog.slug');
        $child = Route::getRoutes()->getByName('catalog.child');

        $this->assertTrue($root->isFallback);
        $this->assertTrue($child->isFallback);
        $this->assertSame('[a-z0-9-]+', $root->wheres['slug']);
        $this->assertSame(['slug' => '[a-z0-9-]+', 'child' => '[a-z0-9-]+'], $child->wheres);
    }

    public function test_a_route_registered_after_the_catch_alls_still_wins(): void
    {
        Route::middleware('web')->get('/dang-ky-sau', fn () => 'late route');
        Route::middleware('web')->get('/dang-ky-sau/{id}', fn (string $id) => 'late '.$id);

        $this->get('/dang-ky-sau')->assertOk()->assertSee('late route');
        $this->get('/dang-ky-sau/abc')->assertOk()->assertSee('late abc');
    }

    public function test_the_health_route_is_kept(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_every_route_points_to_an_existing_controller_method(): void
    {
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();

            if (! str_starts_with($action, 'App\\')) {
                continue;
            }

            [$class, $method] = array_pad(explode('@', $action), 2, '__invoke');

            $this->assertTrue(method_exists($class, $method), $action);
        }
    }

    public function test_delegate_controllers_keep_the_signatures_the_dispatcher_calls(): void
    {
        $expected = [
            [CategoryController::class, ['request' => Request::class, 'category' => Category::class, 'mode' => 'string']],
            [ProductController::class, ['request' => Request::class, 'product' => Product::class, 'mode' => 'string']],
            [PageController::class, ['request' => Request::class, 'page' => Page::class]],
        ];

        foreach ($expected as [$class, $parameters]) {
            $actual = [];

            foreach ((new ReflectionMethod($class, 'show'))->getParameters() as $parameter) {
                $type = $parameter->getType();
                $actual[$parameter->getName()] = $type instanceof ReflectionNamedType ? $type->getName() : null;
            }

            // Extra injected dependencies are fine; the named ones must stay.
            foreach ($parameters as $name => $type) {
                $this->assertSame($type, $actual[$name] ?? null, "{$class}::show(\${$name})");
            }
        }
    }

    public function test_web_group_middleware_and_alias(): void
    {
        /** @var Router $router */
        $router = $this->app['router'];
        $web = $router->getMiddlewareGroups()['web'];

        $this->assertContains(CaptureAttribution::class, $web);
        $this->assertContains(ApplyRedirects::class, $web);
        $this->assertContains(SecurityHeaders::class, $web);

        $session = array_search(StartSession::class, $web, true);
        $this->assertNotFalse($session);
        $this->assertGreaterThan($session, array_search(CaptureAttribution::class, $web, true), 'attribution needs the session');
        $this->assertLessThan($session, array_search(ApplyRedirects::class, $web, true), 'redirects need no session');

        $this->assertSame(PageCache::class, $router->getMiddleware()['page-cache']);
    }

    public function test_pass_through_middleware_do_not_change_the_response(): void
    {
        Route::middleware(['web', 'page-cache'])->get('/_passthrough', fn () => response('nội dung', 200, ['X-Test' => '1']));

        $this->get('/_passthrough')->assertOk()->assertSee('nội dung')->assertHeader('X-Test', '1');
    }

    public function test_payment_notifications_are_exempt_from_csrf(): void
    {
        $paths = $this->app->make(PreventRequestForgery::class)->getExcludedPaths();

        $this->assertContains('payment/*/ipn', $paths);
        $this->assertContains('webhooks/*', $paths);
    }

    public function test_forwarded_headers_are_ignored_unless_the_sender_is_a_configured_proxy(): void
    {
        Route::middleware('web')->get('/_proxy', fn (Request $request) => response()->json([
            'secure' => $request->isSecure(),
            'ip' => $request->ip(),
            'host' => $request->getHost(),
        ]));

        $this->assertContains(TrustProxies::class, $this->app->make(Kernel::class)->getGlobalMiddleware());

        $forwarded = [
            'X-Forwarded-For' => '203.0.113.9',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'toshiko.example',
        ];

        // Default: nobody is trusted, so a visitor cannot pick an IP (rate limits key on it) or a host.
        $this->assertNull(config('trustedproxy.proxies'));
        $this->get('/_proxy', $forwarded)->assertExactJson(['secure' => false, 'ip' => '127.0.0.1', 'host' => 'localhost']);

        // Another machine than the configured proxy is still not believed.
        config(['trustedproxy.proxies' => ['10.0.0.5']]);
        $this->get('/_proxy', $forwarded)->assertExactJson(['secure' => false, 'ip' => '127.0.0.1', 'host' => 'localhost']);

        // The configured proxy (here: the test client's own address) is.
        config(['trustedproxy.proxies' => ['127.0.0.1']]);
        $this->get('/_proxy', $forwarded)->assertExactJson(['secure' => true, 'ip' => '203.0.113.9', 'host' => 'toshiko.example']);
    }

    public function test_a_spoofed_forwarded_address_does_not_reset_a_rate_limit(): void
    {
        Route::middleware(['web', 'throttle:2,1,_spoof'])->get('/_limited', fn () => 'ok');

        $this->get('/_limited', ['X-Forwarded-For' => '198.51.100.1'])->assertOk();
        $this->get('/_limited', ['X-Forwarded-For' => '198.51.100.2'])->assertOk();
        $this->get('/_limited', ['X-Forwarded-For' => '198.51.100.3'])->assertStatus(429);
    }

    public function test_errors_are_json_for_requests_that_expect_json(): void
    {
        Route::middleware('web')->get('/_boom', fn () => abort(403, 'Không được phép'));

        $this->getJson('/_boom')->assertStatus(403)->assertJsonPath('message', 'Không được phép');
        $this->getJson('/khong/co/trang/nay')->assertNotFound()->assertJsonStructure(['message']);
        $this->get('/_boom')->assertStatus(403)->assertHeader('Content-Type', 'text/html; charset=UTF-8');
    }

    public function test_scaffold_leftovers_are_gone(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/welcome.blade.php'));
        $this->assertFileDoesNotExist(base_path('tests/Feature/ExampleTest.php'));
        $this->assertFileDoesNotExist(base_path('tests/Unit/ExampleTest.php'));
    }
}
