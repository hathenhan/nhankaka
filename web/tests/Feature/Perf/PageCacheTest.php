<?php

namespace Tests\Feature\Perf;

use App\Http\Middleware\PageCache;
use App\Services\Perf\PageCacheKey;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PageCacheTest extends TestCase
{
    use RefreshDatabase;

    private int $renders = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->renders = 0;
        $count = function (): int {
            return ++$this->renders;
        };

        Route::middleware(['web', 'page-cache'])->group(function () use ($count): void {
            Route::get('/__perf/page', fn (Request $request) => response(Blade::render(
                '<!doctype html><html><body><h1>Trang {{ $n }}</h1><form method="post" action="/__perf/submit">@csrf<button>Gửi</button></form></body></html>',
                ['n' => $count()],
            )));
            Route::get('/__perf/cookie', function () use ($count) {
                $count();

                return response('<html>cookie</html>')->cookie('recently_viewed', '1');
            });
            Route::get('/__perf/queued-cookie', function () use ($count) {
                $count();
                Cookie::queue('promo_seen', '1');

                return response('<html>queued</html>');
            });
            Route::get('/__perf/missing', function () use ($count) {
                $count();

                return response('<html>không có</html>', 404);
            });
            Route::get('/__perf/no-store', function () use ($count) {
                $count();

                return response('<html>no-store</html>')->header('Cache-Control', 'no-store');
            });
            Route::get('/__perf/json', function () use ($count) {
                $count();

                return response()->json(['ok' => true]);
            });
            Route::get('/__perf/flashes', function () use ($count) {
                $count();
                session()->flash('status', 'Đã lưu');

                return response('<html>flash</html>');
            });
            Route::get('/__perf/big', function () use ($count) {
                $count();

                return response('<html>'.str_repeat('a', 5000).'</html>');
            });
            Route::get('/__perf/robots', function () use ($count) {
                $count();

                return response('<html>robots</html>')->header('X-Robots-Tag', 'noindex');
            });
        });

        Route::middleware('web')->post('/__perf/submit', fn () => response('ok'));
    }

    public function test_guest_get_is_cached_and_served_without_running_the_controller(): void
    {
        $first = $this->get('/__perf/page');
        $first->assertOk()->assertHeader('X-Page-Cache', 'MISS')->assertSee('Trang 1');

        $second = $this->get('/__perf/page');
        $second->assertOk()->assertHeader('X-Page-Cache', 'HIT')->assertSee('Trang 1');

        $this->assertSame(1, $this->renders);
        $this->assertStringStartsWith('text/html', (string) $second->headers->get('Content-Type'));
    }

    public function test_html_answers_carry_no_cache_private_and_a_weak_etag(): void
    {
        $response = $this->get('/__perf/page');

        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('W/"', (string) $response->headers->get('ETag'));
    }

    public function test_head_is_served_from_the_cached_get(): void
    {
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS');

        $head = $this->call('HEAD', '/__perf/page');

        $head->assertOk()->assertHeader('X-Page-Cache', 'HIT');
        $this->assertSame('', $head->getContent());
        $this->assertSame(1, $this->renders);
    }

    public function test_head_miss_is_not_stored_with_an_empty_body(): void
    {
        $this->call('HEAD', '/__perf/page')->assertOk()->assertHeader('X-Page-Cache', 'MISS');

        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS')->assertSee('Trang 2');
    }

    public function test_logged_in_customer_bypasses_the_cache(): void
    {
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS');

        $this->actingAsCustomer();

        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'BYPASS')->assertSee('Trang 2');
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'BYPASS')->assertSee('Trang 3');
    }

    public function test_logged_in_admin_bypasses_the_cache_and_is_not_stored(): void
    {
        $this->actingAsAdmin();

        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'BYPASS');
        $this->assertNull(Cache::get(PageCacheKey::for(Request::create(url('/__perf/page')))));
    }

    public function test_flash_data_errors_and_old_input_bypass_the_cache(): void
    {
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS');

        $this->withSession(['status' => 'Đã gửi', '_flash' => ['old' => ['status'], 'new' => []]])
            ->get('/__perf/page')->assertHeader('X-Page-Cache', 'BYPASS');

        $this->flushSession();
        $this->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['phone' => ['Số điện thoại không hợp lệ.']]))])->get('/__perf/page')->assertHeader('X-Page-Cache', 'BYPASS');

        $this->flushSession();
        $this->withSession(['_old_input' => ['phone' => '0981580000']])
            ->get('/__perf/page')->assertHeader('X-Page-Cache', 'BYPASS');

        $this->assertSame(4, $this->renders);
    }

    public function test_a_page_that_flashes_is_not_stored(): void
    {
        $this->get('/__perf/flashes')->assertHeader('X-Page-Cache', 'BYPASS');
        $this->flushSession();
        $this->get('/__perf/flashes')->assertHeader('X-Page-Cache', 'BYPASS');

        $this->assertSame(2, $this->renders);
    }

    public function test_query_is_normalised_and_tracking_parameters_are_ignored(): void
    {
        $this->get('/__perf/page?b=2&a=1')->assertHeader('X-Page-Cache', 'MISS');

        $this->get('/__perf/page?a=1&b=2')->assertHeader('X-Page-Cache', 'HIT');
        $this->get('/__perf/page?utm_source=facebook&a=1&gclid=abc&b=2&fbclid=x&utm_campaign=t11&msclkid=1&zarsrc=30&ref=zalo')
            ->assertHeader('X-Page-Cache', 'HIT');

        $this->get('/__perf/page?a=1&b=3')->assertHeader('X-Page-Cache', 'MISS');
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS');

        $this->assertSame(3, $this->renders);
    }

    public function test_version_bump_invalidates_every_cached_page(): void
    {
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS');
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'HIT');

        PageCacheVersion::bump();

        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS')->assertSee('Trang 2');
    }

    public function test_page_cache_clear_command_bumps_the_version(): void
    {
        $before = PageCacheVersion::current();
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS');

        $this->artisan('page-cache:clear')->assertSuccessful();

        $this->assertGreaterThan($before, PageCacheVersion::current());
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS');
    }

    public function test_responses_that_set_their_own_cookies_are_not_cached(): void
    {
        $this->get('/__perf/cookie')->assertHeader('X-Page-Cache', 'BYPASS');
        $this->get('/__perf/cookie')->assertHeader('X-Page-Cache', 'BYPASS');
        $this->get('/__perf/queued-cookie')->assertHeader('X-Page-Cache', 'BYPASS');
        $this->get('/__perf/queued-cookie')->assertHeader('X-Page-Cache', 'BYPASS');

        $this->assertSame(4, $this->renders);
    }

    public function test_non_200_no_store_and_non_html_responses_are_not_cached(): void
    {
        foreach (['/__perf/missing', '/__perf/no-store', '/__perf/json'] as $uri) {
            $this->get($uri)->assertHeader('X-Page-Cache', 'BYPASS');
            $this->get($uri)->assertHeader('X-Page-Cache', 'BYPASS');
        }

        $this->assertSame(6, $this->renders);
    }

    public function test_ajax_and_json_requests_bypass_the_cache(): void
    {
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS');

        $this->getJson('/__perf/page')->assertHeader('X-Page-Cache', 'BYPASS');
        $this->get('/__perf/page', ['X-Requested-With' => 'XMLHttpRequest'])->assertHeader('X-Page-Cache', 'BYPASS');
    }

    public function test_bodies_above_the_size_limit_are_not_cached(): void
    {
        config(['perf.page_cache.max_bytes' => 1000]);

        $this->get('/__perf/big')->assertOk()->assertHeader('X-Page-Cache', 'BYPASS');
        $this->get('/__perf/big')->assertHeader('X-Page-Cache', 'BYPASS');

        $this->assertSame(2, $this->renders);
    }

    public function test_disabled_cache_bypasses_everything(): void
    {
        config(['perf.page_cache.enabled' => false]);

        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'BYPASS');
        $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'BYPASS');

        $this->assertSame(2, $this->renders);
    }

    public function test_extra_headers_of_the_page_are_kept_on_hits(): void
    {
        $this->get('/__perf/robots')->assertHeader('X-Page-Cache', 'MISS');

        $this->get('/__perf/robots')->assertHeader('X-Page-Cache', 'HIT')->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_csrf_token_is_swapped_so_a_form_posted_from_a_cached_page_is_accepted(): void
    {
        // Visitor A renders and stores the page.
        $a = $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'MISS');
        $tokenA = $this->tokenIn($a);

        $stored = Cache::get(PageCacheKey::for(Request::create(url('/__perf/page'))));
        $this->assertIsArray($stored);
        $this->assertStringNotContainsString($tokenA, $stored['body']);
        $this->assertStringContainsString(PageCache::CSRF_PLACEHOLDER, $stored['body']);

        // Visitor B (fresh session) gets the cached page with B's own token.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $b = $this->get('/__perf/page')->assertHeader('X-Page-Cache', 'HIT');
        $tokenB = $this->tokenIn($b);
        $this->assertNotSame($tokenA, $tokenB);
        $this->assertStringNotContainsString(PageCache::CSRF_PLACEHOLDER, (string) $b->getContent());

        $sessionCookie = $b->getCookie(config('session.cookie'));
        $this->assertNotNull($sessionCookie);

        // Enforce CSRF as in production (the framework skips it while running unit tests).
        $this->app['env'] = 'local';

        try {
            $this->withCookie(config('session.cookie'), $sessionCookie->getValue())
                ->post('/__perf/submit', ['_token' => $tokenB])
                ->assertOk()->assertSee('ok');

            $this->withCookie(config('session.cookie'), $sessionCookie->getValue())
                ->post('/__perf/submit', ['_token' => $tokenA])
                ->assertStatus(419);
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_if_none_match_gets_304_and_etag_depends_on_the_visitor_token(): void
    {
        $first = $this->get('/__perf/page');
        $etag = (string) $first->headers->get('ETag');
        $cookie = $first->getCookie(config('session.cookie'));

        $revalidated = $this->withCookie(config('session.cookie'), $cookie->getValue())
            ->get('/__perf/page', ['If-None-Match' => $etag]);
        $revalidated->assertStatus(304)->assertHeader('X-Page-Cache', 'HIT');
        $this->assertSame('', $revalidated->getContent());

        // Another visitor has another token, so the old ETag no longer matches.
        $this->flushSession();
        $other = $this->withCookie(config('session.cookie'), '')->get('/__perf/page', ['If-None-Match' => $etag]);
        $other->assertOk()->assertHeader('X-Page-Cache', 'HIT');
        $this->assertNotSame($etag, $other->headers->get('ETag'));
    }

    public function test_csp_nonce_is_swapped_on_hits(): void
    {
        config(['perf.csp.enabled' => true, 'perf.csp.nonce' => true]);
        Route::middleware(['web', 'page-cache'])->get('/__perf/nonce', fn () => response(
            '<html><script nonce="'.Vite::cspNonce().'">1</script></html>',
        ));

        $first = $this->get('/__perf/nonce')->assertHeader('X-Page-Cache', 'MISS');
        $second = $this->get('/__perf/nonce')->assertHeader('X-Page-Cache', 'HIT');

        preg_match('/nonce="([^"]+)"/', (string) $first->getContent(), $m1);
        preg_match('/nonce="([^"]+)"/', (string) $second->getContent(), $m2);
        $this->assertNotEmpty($m1[1] ?? '');
        $this->assertNotEmpty($m2[1] ?? '');
        $this->assertNotSame($m1[1], $m2[1]);
        $this->assertStringContainsString("'nonce-".$m2[1]."'", (string) $second->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertNull($second->headers->get('ETag'));
    }

    public function test_admin_panel_responses_are_not_cached(): void
    {
        $login = $this->get('/backend/login');
        $login->assertOk();
        $this->assertNotSame('HIT', $login->headers->get('X-Page-Cache'));
        $this->assertNotSame('HIT', $this->get('/backend/login')->headers->get('X-Page-Cache'));

        $this->actingAsAdmin();
        $panel = $this->get('/backend');
        $this->assertNotSame('HIT', $panel->headers->get('X-Page-Cache'));
        $this->assertNotSame('HIT', $this->get('/backend')->headers->get('X-Page-Cache'));
    }

    private function tokenIn(TestResponse $response): string
    {
        $this->assertSame(1, preg_match('/name="_token"[^>]*value="([^"]+)"/', (string) $response->getContent(), $m));

        return $m[1];
    }
}
