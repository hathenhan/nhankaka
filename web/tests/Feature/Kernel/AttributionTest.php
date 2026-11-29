<?php

namespace Tests\Feature\Kernel;

use App\Models\Lead;
use App\Support\Attribution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AttributionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(function (): void {
            Route::get('/_attribution', fn () => response()->json(app(Attribution::class)->toArray()));
            Route::post('/_attribution', fn () => response()->json(app(Attribution::class)->toArray()));
        });
    }

    public function test_to_array_has_exactly_the_attribution_columns(): void
    {
        $data = $this->get('/_attribution')->assertOk()->json();

        $this->assertSame(Lead::ATTRIBUTION_COLUMNS, array_keys($data));
        $this->assertSame('web', $data['source']);
        $this->assertSame('/_attribution', $data['landing_page']);
        $this->assertNull($data['utm_source']);
        $this->assertNull($data['referrer']);
        $this->assertSame('127.0.0.1', $data['ip']);
    }

    public function test_it_captures_campaign_parameters_click_ids_and_landing_page(): void
    {
        $data = $this->withHeader('User-Agent', 'Mozilla/5.0 Test')
            ->get('/_attribution?utm_source=google&utm_medium=cpc&utm_campaign=ghe-massage&utm_content=ad1&utm_term=gh%E1%BA%BF&gclid=G-123&fbclid=FB-9')
            ->assertOk()
            ->json();

        $this->assertSame('google', $data['utm_source']);
        $this->assertSame('cpc', $data['utm_medium']);
        $this->assertSame('ghe-massage', $data['utm_campaign']);
        $this->assertSame('ad1', $data['utm_content']);
        $this->assertSame('ghế', $data['utm_term']);
        $this->assertSame('G-123', $data['gclid']);
        $this->assertSame('FB-9', $data['fbclid']);
        $this->assertStringStartsWith('/_attribution?utm_source=google', $data['landing_page']);
        $this->assertSame('Mozilla/5.0 Test', $data['user_agent']);
    }

    public function test_a_direct_visit_keeps_the_stored_click(): void
    {
        $this->get('/_attribution?utm_source=zalo&gclid=abc');

        $data = $this->get('/_attribution')->json();

        $this->assertSame('zalo', $data['utm_source']);
        $this->assertSame('abc', $data['gclid']);
        $this->assertSame('/_attribution?utm_source=zalo&gclid=abc', $data['landing_page']);
    }

    public function test_the_last_non_direct_click_wins_and_replaces_the_whole_set(): void
    {
        $this->get('/_attribution?utm_source=zalo&utm_term=old&gclid=abc');

        $data = $this->get('/_attribution?utm_source=facebook&fbclid=xyz')->json();

        $this->assertSame('facebook', $data['utm_source']);
        $this->assertSame('xyz', $data['fbclid']);
        $this->assertNull($data['utm_term']);
        $this->assertNull($data['gclid']);
        $this->assertSame('/_attribution?utm_source=facebook&fbclid=xyz', $data['landing_page']);
    }

    public function test_an_external_referrer_is_a_click_and_an_internal_one_is_not(): void
    {
        $data = $this->withHeader('Referer', 'https://www.google.com/search?q=ghe+massage')->get('/_attribution')->json();
        $this->assertSame('https://www.google.com/search?q=ghe+massage', $data['referrer']);

        // Navigating inside the site keeps the external referrer.
        $data = $this->withHeader('Referer', 'http://localhost/ghe-massage')->get('/_attribution?page=2')->json();
        $this->assertSame('https://www.google.com/search?q=ghe+massage', $data['referrer']);
        $this->assertSame('/_attribution', $data['landing_page']);

        // "www." of our own host is still our host.
        $data = $this->withHeader('Referer', 'http://www.localhost/x')->get('/_attribution')->json();
        $this->assertSame('https://www.google.com/search?q=ghe+massage', $data['referrer']);

        // A later click from another site replaces it (and clears the old campaign).
        $data = $this->withHeader('Referer', 'https://zalo.me/')->get('/_attribution')->json();
        $this->assertSame('https://zalo.me/', $data['referrer']);
    }

    public function test_hostile_query_strings_never_throw(): void
    {
        $long = str_repeat('x', 5000);

        $urls = [
            '/_attribution?utm_source[]=a&utm_source[]=b&utm_medium[x][y]=z&gclid[]=1&fbclid[k]=v',
            '/_attribution?utm_source='.$long.'&gclid='.$long,
            '/_attribution?utm_source=%00%01%1B%5B31mred&utm_medium=%C3%28&utm_campaign=%FF%FE',
            '/_attribution?utm_source=&utm_medium=%20%20&gclid',
            '/_attribution?utm_source=%3Cscript%3Ealert(1)%3C%2Fscript%3E',
            '/_attribution?'.str_repeat('utm_term[]=x&', 200),
        ];

        foreach ($urls as $url) {
            $data = $this->get($url)->assertOk()->json();

            foreach ($data as $key => $value) {
                $this->assertTrue($value === null || is_string($value), $key);
                $this->assertTrue($value === null || mb_strlen($value) <= 500, $key);
            }
        }
    }

    public function test_arrays_are_ignored_and_scalars_next_to_them_are_kept(): void
    {
        $data = $this->get('/_attribution?utm_source[]=a&utm_medium[x]=b&gclid=ok')->json();

        $this->assertNull($data['utm_source']);
        $this->assertNull($data['utm_medium']);
        $this->assertSame('ok', $data['gclid']);
    }

    public function test_values_are_cleaned_and_cut_to_255_characters(): void
    {
        $data = $this->get('/_attribution?utm_source=%00goo%0D%0Agle%1B&utm_campaign='.str_repeat('a', 400))->json();

        $this->assertSame('google', $data['utm_source']);
        $this->assertSame(str_repeat('a', 255), $data['utm_campaign']);
        $this->assertSame(255, mb_strlen($data['landing_page']));
    }

    public function test_hostile_referrers_never_throw_and_are_not_stored(): void
    {
        foreach (['http://', 'javascript:alert(1)', '//evil.example/x', 'http:///x', "https://evil.example/\x00\x01", 'not a url', str_repeat('h', 9000)] as $referrer) {
            $response = $this->withHeader('Referer', $referrer)->get('/_attribution');
            $response->assertOk();
        }

        $data = $this->withHeader('Referer', 'javascript:alert(1)')->get('/_attribution')->json();
        $this->assertTrue($data['referrer'] === null || str_starts_with($data['referrer'], 'https://evil.example/'));
    }

    public function test_only_page_views_capture(): void
    {
        $this->post('/_attribution?utm_source=post')->assertOk()->assertJsonPath('utm_source', null);
        $this->getJson('/_attribution?utm_source=json')->assertOk()->assertJsonPath('utm_source', null);
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')->get('/_attribution?utm_source=xhr')
            ->assertOk()->assertJsonPath('utm_source', null);
        $this->withHeader('Purpose', 'prefetch')->get('/_attribution?utm_source=prefetch')
            ->assertOk()->assertJsonPath('utm_source', null);

        $this->flushHeaders()->get('/_attribution?utm_source=real')->assertJsonPath('utm_source', 'real');
    }

    public function test_the_session_is_written_only_when_the_click_changed(): void
    {
        $session = $this->app['session.store'];

        $make = function (string $uri, array $server = []) use ($session): Attribution {
            $request = Request::create($uri, 'GET', server: $server);
            $request->setLaravelSession($session);

            return Attribution::for($request);
        };

        $this->assertTrue($make('/ghe-massage?utm_source=google')->capture(), 'first click');
        $this->assertFalse($make('/ghe-massage/t90')->capture(), 'direct page view');
        $this->assertFalse($make('/may-chay-bo?utm_source=google')->capture(), 'same click again');
        $this->assertFalse($make('/x', ['HTTP_REFERER' => 'http://localhost/ghe-massage'])->capture(), 'internal navigation');
        $this->assertTrue($make('/x?utm_source=zalo')->capture(), 'new click');
        $this->assertTrue($make('/x', ['HTTP_REFERER' => 'https://bing.com/'])->capture(), 'new external referrer');

        $this->assertSame('https://bing.com/', $make('/')->toArray()['referrer']);
        $this->assertNull($make('/')->toArray()['utm_source']);
    }

    public function test_the_first_direct_visit_stores_the_landing_page_once(): void
    {
        $session = $this->app['session.store'];
        $request = Request::create('/ghe-massage?page=2');
        $request->setLaravelSession($session);

        $this->assertTrue(Attribution::for($request)->capture());
        $this->assertFalse(Attribution::for($request)->capture());
        $this->assertSame('/ghe-massage?page=2', Attribution::for($request)->toArray()['landing_page']);
    }

    public function test_it_works_without_a_session_and_with_a_tampered_one(): void
    {
        $request = Request::create('/x?utm_source=google');

        $this->assertFalse(Attribution::for($request)->capture());
        $this->assertSame(Lead::ATTRIBUTION_COLUMNS, array_keys(Attribution::for($request)->toArray()));
        $this->assertNull(Attribution::for($request)->stored());
        Attribution::for($request)->forget();

        foreach (['a string', 123, ['utm_source' => ['nested'], 'gclid' => str_repeat('g', 900), 'junk' => 1], [1, 2, 3]] as $tampered) {
            $this->withSession(['attribution' => $tampered]);
            $data = $this->get('/_attribution')->assertOk()->json();

            $this->assertNull($data['utm_source']);
            $this->assertTrue($data['gclid'] === null || mb_strlen($data['gclid']) === 255);
        }
    }

    public function test_forget_clears_the_stored_click(): void
    {
        $request = Request::create('/x?utm_source=google');
        $request->setLaravelSession($this->app['session.store']);

        Attribution::for($request)->capture();
        $this->assertSame('google', Attribution::for($request)->toArray()['utm_source']);

        Attribution::for($request)->forget();
        $this->assertNull(Attribution::for($request)->stored());
    }

    public function test_the_result_can_be_saved_on_a_model_with_attribution_columns(): void
    {
        $long = str_repeat('k', 3000);
        $request = Request::create('/ghe-massage?utm_source=google&utm_campaign='.$long.'&gclid[]=x', server: [
            'HTTP_REFERER' => 'https://www.google.com/'.$long,
            'HTTP_USER_AGENT' => str_repeat('U', 4000),
        ]);
        $request->setLaravelSession($this->app['session.store']);

        Attribution::for($request)->capture();

        $lead = Lead::factory()->create(Attribution::for($request)->toArray());
        $lead->refresh();

        $this->assertSame('web', $lead->source);
        $this->assertSame('google', $lead->utm_source);
        $this->assertSame(255, mb_strlen($lead->utm_campaign));
        $this->assertNull($lead->gclid);
        $this->assertSame(255, mb_strlen($lead->referrer));
        $this->assertSame(500, mb_strlen($lead->user_agent));
    }

    public function test_admin_and_asset_paths_are_not_landing_pages(): void
    {
        Route::middleware('web')->get('/backend/_probe', fn () => response()->json(app(Attribution::class)->toArray()));

        $this->get('/backend/_probe?utm_source=admin')->assertOk()->assertJsonPath('utm_source', null)
            ->assertJsonPath('landing_page', null);
    }
}
