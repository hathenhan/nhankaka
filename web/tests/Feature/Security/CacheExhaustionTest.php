<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\PageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Nobody can fill the cache store: made-up query strings stop being cached after a
 * few variants per path, and expired rows of the database store are deleted.
 */
class CacheExhaustionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['perf.page_cache.enabled' => true, 'perf.page_cache.max_variants_per_path' => 3]);

        Route::middleware(['web', 'page-cache'])->get('/__sec/page', fn () => response('<html><h1>Trang</h1></html>'));
        Route::middleware(['web', 'page-cache'])->get('/__sec/other', fn () => response('<html><h1>Khác</h1></html>'));
    }

    private function state(string $uri): string
    {
        return (string) $this->get($uri)->assertOk()->headers->get(PageCache::HEADER);
    }

    public function test_only_a_few_query_string_variants_of_a_path_are_stored(): void
    {
        foreach (['x=1', 'x=2', 'x=3'] as $query) {
            $this->assertSame('MISS', $this->state('/__sec/page?'.$query));
            $this->assertSame('HIT', $this->state('/__sec/page?'.$query));
        }

        // The fourth made-up variant (and every further one) is served, but never stored.
        foreach (['x=4', 'x=5', 'y[]=a&y[]=b'] as $query) {
            $this->assertSame('BYPASS', $this->state('/__sec/page?'.$query));
            $this->assertSame('BYPASS', $this->state('/__sec/page?'.$query));
        }

        // What was stored keeps being served from the cache.
        $this->assertSame('HIT', $this->state('/__sec/page?x=1'));
    }

    public function test_the_plain_page_tracking_parameters_and_other_paths_are_not_affected(): void
    {
        foreach (['x=1', 'x=2', 'x=3', 'x=4'] as $query) {
            $this->state('/__sec/page?'.$query);
        }

        // The page itself and its copies with ignored tracking parameters share one key.
        $this->assertSame('MISS', $this->state('/__sec/page'));
        $this->assertSame('HIT', $this->state('/__sec/page?utm_source=facebook&gclid=abc'));

        // The limit is per path.
        $this->assertSame('MISS', $this->state('/__sec/other?x=1'));
        $this->assertSame('HIT', $this->state('/__sec/other?x=1'));
    }

    public function test_expired_rows_of_the_database_cache_store_are_pruned(): void
    {
        $now = now()->getTimestamp();

        DB::table('cache')->insert([
            ['key' => 'page-cache:1:old', 'value' => str_repeat('x', 1000), 'expiration' => $now - 10],
            ['key' => 'page-cache:1:older', 'value' => 'x', 'expiration' => $now - 99999],
            ['key' => 'page-cache:2:live', 'value' => 'x', 'expiration' => $now + 600],
        ]);
        DB::table('cache_locks')->insert([
            ['key' => 'checkout-lock:old', 'owner' => 'a', 'expiration' => $now - 10],
            ['key' => 'checkout-lock:live', 'owner' => 'b', 'expiration' => $now + 600],
        ]);

        $this->artisan('cache:prune-expired')->assertSuccessful();

        $this->assertSame(['page-cache:2:live'], DB::table('cache')->pluck('key')->all());
        $this->assertSame(['checkout-lock:live'], DB::table('cache_locks')->pluck('key')->all());
    }
}
