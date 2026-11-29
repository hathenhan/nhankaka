<?php

namespace Tests\Feature\Kernel;

use App\Models\Redirect;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApplyRedirectsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(function (): void {
            Route::get('/_real', fn () => 'real page');
            Route::post('/_real', fn () => 'posted');
        });
    }

    public function test_it_redirects_a_stored_path_with_its_status_code(): void
    {
        Redirect::factory()->create(['from_path' => '/san-pham-cu', 'to_url' => '/ghe-massage/t90']);
        Redirect::factory()->temporary()->create(['from_path' => '/tam-thoi', 'to_url' => '/khuyen-mai']);

        $this->get('/san-pham-cu')->assertStatus(301)->assertRedirect('/ghe-massage/t90');
        $this->get('/tam-thoi')->assertStatus(302)->assertRedirect('/khuyen-mai');
    }

    public function test_only_301_and_302_are_ever_sent(): void
    {
        Redirect::factory()->create(['from_path' => '/a', 'to_url' => '/b', 'status_code' => 307]);
        Redirect::factory()->create(['from_path' => '/c', 'to_url' => '/d', 'status_code' => 200]);

        $this->get('/a')->assertStatus(301)->assertRedirect('/b');
        $this->get('/c')->assertStatus(301)->assertRedirect('/d');
    }

    public function test_it_wins_over_an_existing_route_and_ignores_trailing_slashes(): void
    {
        Redirect::factory()->create(['from_path' => '/_real/', 'to_url' => '/moi']);

        $this->get('/_real')->assertRedirect('/moi');
        $this->get('/_real/')->assertRedirect('/moi');
    }

    public function test_inactive_rows_and_other_paths_are_left_alone(): void
    {
        Redirect::factory()->inactive()->create(['from_path' => '/_real', 'to_url' => '/moi']);

        $this->get('/_real')->assertOk()->assertSee('real page');
    }

    public function test_only_get_and_head_are_redirected(): void
    {
        Redirect::factory()->create(['from_path' => '/_real', 'to_url' => '/moi']);

        $this->post('/_real')->assertOk()->assertSee('posted');
        $this->call('HEAD', '/_real')->assertStatus(301);
    }

    public function test_it_counts_hits_without_bumping_the_page_cache_or_touching_updated_at(): void
    {
        $redirect = Redirect::factory()->create(['from_path' => '/cu', 'to_url' => '/moi']);
        DB::table('redirects')->where('id', $redirect->id)->update(['updated_at' => '2025-01-01 00:00:00']);

        $this->get('/cu')->assertRedirect('/moi');
        $version = PageCacheVersion::current();
        $this->get('/cu')->assertRedirect('/moi');
        $this->get('/cu')->assertRedirect('/moi');

        $this->assertSame($version, PageCacheVersion::current());
        $this->assertSame(3, (int) DB::table('redirects')->where('id', $redirect->id)->value('hits'));
        $this->assertSame('2025-01-01 00:00:00', DB::table('redirects')->where('id', $redirect->id)->value('updated_at'));
    }

    public function test_the_map_is_cached_and_an_edit_is_visible_at_once(): void
    {
        Redirect::factory()->create(['from_path' => '/cu', 'to_url' => '/moi']);
        $this->get('/cu')->assertRedirect('/moi');

        $queries = 0;
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'select') && str_contains($query->sql, 'redirects')) {
                $queries++;
            }
        });

        $this->get('/_real')->assertOk();
        $this->get('/cu')->assertRedirect('/moi');
        $this->assertSame(0, $queries, 'the cached map answers without a select');

        $redirect = Redirect::query()->where('from_path', '/cu')->firstOrFail();
        $redirect->update(['to_url' => '/moi-hon']);
        $this->get('/cu')->assertRedirect('/moi-hon');

        Redirect::factory()->create(['from_path' => '/them', 'to_url' => '/dich']);
        $this->get('/them')->assertRedirect('/dich');

        $redirect->delete();
        $this->get('/cu')->assertNotFound();
    }

    public function test_the_query_string_is_kept_for_internal_targets_only(): void
    {
        Redirect::factory()->create(['from_path' => '/cu', 'to_url' => '/moi']);
        Redirect::factory()->create(['from_path' => '/cu-2', 'to_url' => '/moi?tab=thong-so#mo-ta']);
        Redirect::factory()->create(['from_path' => '/cu-3', 'to_url' => 'http://localhost/moi-3']);
        Redirect::factory()->create(['from_path' => '/ngoai', 'to_url' => 'https://zalo.me/toshiko']);

        $this->get('/cu?utm_source=google&page=2')->assertRedirect('/moi?utm_source=google&page=2');
        $this->get('/cu-2?utm_source=google')->assertRedirect('/moi?tab=thong-so&utm_source=google#mo-ta');
        $this->get('/cu-3?a=1')->assertRedirect('http://localhost/moi-3?a=1');
        $this->get('/ngoai?utm_source=google')->assertRedirect('https://zalo.me/toshiko');
    }

    public function test_a_path_is_never_redirected_to_itself(): void
    {
        Redirect::factory()->create(['from_path' => '/_real', 'to_url' => '/_real']);
        $this->get('/_real')->assertOk()->assertSee('real page');

        Redirect::query()->delete();
        Redirect::factory()->create(['from_path' => '/_real', 'to_url' => 'http://localhost/_real/?x=1']);
        $this->get('/_real')->assertOk();
    }

    public function test_unsafe_targets_are_ignored(): void
    {
        Redirect::factory()->create(['from_path' => '/x1', 'to_url' => 'javascript:alert(1)']);
        Redirect::factory()->create(['from_path' => '/x2', 'to_url' => '//evil.example/x']);
        Redirect::factory()->create(['from_path' => '/x3', 'to_url' => '   ']);

        $this->get('/x1')->assertNotFound();
        $this->get('/x2')->assertNotFound();
        $this->get('/x3')->assertNotFound();
    }

    public function test_a_target_without_leading_slash_is_treated_as_a_path(): void
    {
        Redirect::factory()->create(['from_path' => '/cu', 'to_url' => 'ghe-massage']);

        $this->get('/cu')->assertRedirect('/ghe-massage');
    }

    public function test_a_missing_table_means_no_redirects(): void
    {
        Schema::drop('redirects');

        $this->get('/_real')->assertOk()->assertSee('real page');
    }
}
