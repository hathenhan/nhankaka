<?php

namespace Tests\Feature\Seed;

use App\Services\Import\Toshiko\Http\FetchException;
use App\Services\Import\Toshiko\Http\PoliteFetcher;
use App\Services\Import\Toshiko\Http\RobotsPolicy;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ToshikoSnapshotFetcherTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacheDir = sys_get_temp_dir().'/toshiko-fetcher-'.bin2hex(random_bytes(6));
        Http::preventStrayRequests();
        Sleep::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->cacheDir);

        parent::tearDown();
    }

    public function test_pages_are_cached_on_disk_and_not_downloaded_twice(): void
    {
        Http::fake(['toshiko.vn/*' => Http::response('<html><body>Xin chào</body></html>')]);

        $fetcher = $this->fetcher();
        $first = $fetcher->get('https://toshiko.vn/ghe-massage');
        $second = $fetcher->get('https://toshiko.vn/ghe-massage');
        $third = $this->fetcher()->get('https://toshiko.vn/ghe-massage');

        $this->assertSame('<html><body>Xin chào</body></html>', $first);
        $this->assertSame($first, $second);
        $this->assertSame($first, $third, 'a new process reads the same cache file');
        Http::assertSentCount(1);
        $this->assertTrue($fetcher->isCached('https://toshiko.vn/ghe-massage'));
        $this->assertFileExists($fetcher->cacheFile('https://toshiko.vn/ghe-massage'));
        $this->assertStringEndsWith('.html', $fetcher->cacheFile('https://toshiko.vn/ghe-massage'));
        $this->assertStringEndsWith('.xml', $fetcher->cacheFile('https://toshiko.vn/sitemap.xml'));
        $this->assertSame(['requests' => 1, 'cache_hits' => 1, 'retries' => 0, 'bytes' => 35], $fetcher->stats());

        $index = json_decode((string) file_get_contents($this->cacheDir.'/index.json'), true);
        $this->assertArrayHasKey('https://toshiko.vn/ghe-massage', $index);

        // A later run that only reads the cache still knows when the page was really downloaded.
        $later = $this->fetcher();
        $this->assertNull($later->downloadWindow());
        $later->get('https://toshiko.vn/ghe-massage');
        $this->assertSame(
            ['from' => $index['https://toshiko.vn/ghe-massage']['fetched_at'], 'to' => $index['https://toshiko.vn/ghe-massage']['fetched_at']],
            $later->downloadWindow(),
        );
    }

    public function test_refresh_downloads_again(): void
    {
        Http::fakeSequence('toshiko.vn/*')->push('<p>cũ</p>')->push('<p>mới</p>');

        $fetcher = $this->fetcher();

        $this->assertSame('<p>cũ</p>', $fetcher->get('https://toshiko.vn/tin-tuc'));
        $this->assertSame('<p>cũ</p>', $fetcher->get('https://toshiko.vn/tin-tuc'));
        $this->assertSame('<p>mới</p>', $fetcher->get('https://toshiko.vn/tin-tuc', refresh: true));
        $this->assertSame('<p>mới</p>', $fetcher->get('https://toshiko.vn/tin-tuc'));
        Http::assertSentCount(2);
    }

    public function test_it_identifies_itself_and_waits_at_least_one_second_between_requests(): void
    {
        Http::fake(['toshiko.vn/*' => Http::response('<p>ok</p>')]);

        // Even when a smaller delay is asked for, the floor is one second.
        $fetcher = $this->fetcher(delayMs: 10);

        foreach (['a', 'b', 'c', 'd'] as $slug) {
            $fetcher->get('https://toshiko.vn/'.$slug);
        }

        Http::assertSentCount(4);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->header('User-Agent')[0] ?? '', 'ToshikoStoreImporter/1.0'));
        Sleep::assertSleptTimes(3);
        Sleep::assertSlept(fn (CarbonInterval $duration): bool => $duration->totalSeconds >= 0.99 && $duration->totalSeconds <= 1.0, 3);
    }

    public function test_default_delay_is_above_one_second(): void
    {
        Http::fake(['toshiko.vn/*' => Http::response('<p>ok</p>')]);

        $fetcher = $this->fetcher();
        $fetcher->get('https://toshiko.vn/a');
        $fetcher->get('https://toshiko.vn/b');

        Sleep::assertSlept(fn (CarbonInterval $duration): bool => $duration->totalSeconds > 1.0 && $duration->totalSeconds <= 1.1, 1);
    }

    public function test_disallowed_paths_are_never_requested(): void
    {
        Http::fake(['*' => Http::response('<p>secret</p>')]);

        $fetcher = $this->fetcher();
        $fetcher->useRobots(RobotsPolicy::fromRobotsTxt("User-agent: *\nDisallow: /noi-bo/\n", PoliteFetcher::USER_AGENT));

        $blocked = [
            'https://toshiko.vn/backend',
            'https://toshiko.vn/backend/login',
            'https://toshiko.vn/gio-hang',
            'https://toshiko.vn/tai-khoan/don-hang',
            'https://toshiko.vn/order-index',
            'https://toshiko.vn/api/products',
            'https://toshiko.vn/feed/google-merchant.xml',
            'https://toshiko.vn/noi-bo/bao-cao',
            'https://example.com/ghe-massage',
            'http://toshiko.vn/ghe-massage',
        ];

        foreach ($blocked as $url) {
            try {
                $fetcher->get($url);
                $this->fail('Expected '.$url.' to be refused.');
            } catch (FetchException $exception) {
                $this->assertSame($url, $exception->url);
            }

            $this->assertFalse($fetcher->isAllowed($url));
        }

        Http::assertNothingSent();
        $this->assertTrue($fetcher->isAllowed('https://toshiko.vn/ghe-massage'));
    }

    public function test_redirects_are_followed_only_to_allowed_targets(): void
    {
        Http::fake([
            'toshiko.vn/cu' => Http::response('', 301, ['Location' => '/moi']),
            'toshiko.vn/moi' => Http::response('<p>trang mới</p>'),
            'toshiko.vn/bay' => Http::response('', 302, ['Location' => 'https://toshiko.vn/tai-khoan/dang-nhap']),
            'toshiko.vn/ngoai' => Http::response('', 302, ['Location' => 'https://example.com/x']),
        ]);

        $fetcher = $this->fetcher();

        $this->assertSame('<p>trang mới</p>', $fetcher->get('https://toshiko.vn/cu'));

        foreach (['https://toshiko.vn/bay', 'https://toshiko.vn/ngoai'] as $url) {
            try {
                $fetcher->get($url);
                $this->fail('Expected the redirect of '.$url.' to be refused.');
            } catch (FetchException $exception) {
                $this->assertStringContainsString('Redirect target', $exception->getMessage());
            }
        }

        Http::assertSentCount(4);
    }

    public function test_it_retries_with_backoff_on_429_and_5xx(): void
    {
        Http::fakeSequence('toshiko.vn/*')
            ->push('busy', 503)
            ->push('slow down', 429, ['Retry-After' => '7'])
            ->push('<p>cuối cùng cũng được</p>');

        $fetcher = $this->fetcher();

        $this->assertSame('<p>cuối cùng cũng được</p>', $fetcher->get('https://toshiko.vn/ghe-massage'));
        Http::assertSentCount(3);
        $this->assertSame(2, $fetcher->stats()['retries']);
        // Exponential backoff after the 503, then the server's Retry-After.
        Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalSeconds === 4, 1);
        Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalSeconds === 7, 1);
    }

    public function test_it_gives_up_after_the_last_attempt_and_does_not_cache_errors(): void
    {
        Http::fake(['toshiko.vn/*' => Http::response('down', 500)]);

        $fetcher = $this->fetcher();

        try {
            $fetcher->get('https://toshiko.vn/ghe-massage');
            $this->fail('Expected a FetchException.');
        } catch (FetchException $exception) {
            $this->assertSame(500, $exception->status);
            $this->assertStringContainsString('Giving up after 4 attempts', $exception->getMessage());
        }

        Http::assertSentCount(4);
        $this->assertFalse($fetcher->isCached('https://toshiko.vn/ghe-massage'));
    }

    public function test_a_404_is_reported_without_retry(): void
    {
        Http::fake(['toshiko.vn/*' => Http::response('not found', 404)]);

        try {
            $this->fetcher()->get('https://toshiko.vn/khong-ton-tai');
            $this->fail('Expected a FetchException.');
        } catch (FetchException $exception) {
            $this->assertSame(404, $exception->status);
        }

        Http::assertSentCount(1);
    }

    public function test_download_accepts_images_only_and_enforces_the_size_cap(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

        Http::fake([
            'toshiko.vn/storage/ok.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
            'toshiko.vn/storage/page.jpg' => Http::response('<html>login</html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'toshiko.vn/storage/huge.jpg' => Http::response(str_repeat('x', 2048), 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $fetcher = $this->fetcher();
        $image = $fetcher->download('https://toshiko.vn/storage/ok.png', 1024);

        $this->assertSame($png, $image['body']);
        $this->assertSame('image/png', $image['content_type']);

        foreach (['https://toshiko.vn/storage/page.jpg' => 'content type', 'https://toshiko.vn/storage/huge.jpg' => 'byte limit'] as $url => $reason) {
            try {
                $fetcher->download($url, 1024);
                $this->fail('Expected '.$url.' to be refused.');
            } catch (FetchException $exception) {
                $this->assertStringContainsString($reason, $exception->getMessage());
            }
        }

        $this->expectException(FetchException::class);
        $fetcher->download('https://toshiko.vn/gio-hang/anh.png', 1024);
    }

    private function fetcher(int $delayMs = 1100): PoliteFetcher
    {
        return new PoliteFetcher($this->app->make(HttpFactory::class), $this->cacheDir, delayMs: $delayMs);
    }
}
