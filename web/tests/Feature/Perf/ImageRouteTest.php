<?php

namespace Tests\Feature\Perf;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class ImageRouteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        RateLimiter::clear('perf-image|127.0.0.1');
    }

    public function test_valid_resize_produces_webp_with_the_right_dimensions(): void
    {
        $this->fixture('products/t90/1.jpg', 1600, 900);

        $response = $this->get('/img/640/products/t90/1.jpg');

        $response->assertOk()->assertHeader('Content-Type', 'image/webp');
        $body = $this->bodyOf($response);
        $this->assertSame('RIFF', substr($body, 0, 4));
        $this->assertSame('WEBP', substr($body, 8, 4));

        [$width, $height] = getimagesizefromstring($body);
        $this->assertSame(640, $width);
        $this->assertSame(360, $height);

        Storage::disk('public')->assertExists('_derived/640/products/t90/1.jpg.webp');
    }

    public function test_responses_are_immutable_with_etag_last_modified_and_304(): void
    {
        $this->fixture('products/a.png', 800, 800, 'png');

        $response = $this->get('/img/480/products/a.png');
        $response->assertOk();

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('max-age=31536000', $cacheControl);
        $this->assertStringContainsString('immutable', $cacheControl);
        $etag = (string) $response->headers->get('ETag');
        $this->assertNotSame('', $etag);
        $this->assertNotNull($response->headers->get('Last-Modified'));
        $this->assertSame([], $response->headers->getCookies());
        $response->assertHeaderMissing('Set-Cookie');

        $this->get('/img/480/products/a.png', ['If-None-Match' => $etag])->assertStatus(304);
        $this->get('/img/480/products/a.png', ['If-Modified-Since' => $response->headers->get('Last-Modified')])
            ->assertStatus(304);
    }

    public function test_never_upscales(): void
    {
        $this->fixture('small.jpg', 300, 200);

        $response = $this->get('/img/1920/small.jpg');

        $response->assertOk()->assertHeader('Content-Type', 'image/webp');
        [$width, $height] = getimagesizefromstring($this->bodyOf($response));
        $this->assertSame(300, $width);
        $this->assertSame(200, $height);
    }

    public function test_existing_derivative_is_reused_and_regenerated_when_the_source_changes(): void
    {
        $source = $this->fixture('reuse.jpg', 1000, 500);

        $this->get('/img/240/reuse.jpg')->assertOk();
        $derived = Storage::disk('public')->path('_derived/240/reuse.jpg.webp');
        touch($derived, time() - 100);
        touch($source, time() - 200);
        clearstatcache();
        $mtime = filemtime($derived);

        $this->get('/img/240/reuse.jpg')->assertOk();
        clearstatcache();
        $this->assertSame($mtime, filemtime($derived), 'A fresh derivative must be reused.');

        touch($source, time());
        clearstatcache();
        $this->get('/img/240/reuse.jpg')->assertOk();
        clearstatcache();
        $this->assertGreaterThan($mtime, filemtime($derived));
    }

    public function test_width_not_allowed_is_404(): void
    {
        $this->fixture('w.jpg', 400, 400);

        foreach (['/img/500/w.jpg', '/img/0/w.jpg', '/img/99999/w.jpg', '/img/0640/w.jpg'] as $uri) {
            $this->get($uri)->assertNotFound();
        }
    }

    public function test_traversal_and_non_images_are_rejected(): void
    {
        $this->fixture('ok.jpg', 100, 100);
        Storage::disk('public')->put('shell.php', '<?php echo 1;');
        Storage::disk('public')->put('.env', 'APP_KEY=secret');

        $uris = [
            '/img/240/../../../.env',
            '/img/240/%2e%2e/%2e%2e/.env',
            '/img/240/..%2f..%2f.env',
            '/img/240/%252e%252e%252f.env',
            '/img/240/shell.php',
            '/img/240/.env',
            '/img/240/ok.jpg%00.php',
            '/img/240/_derived/240/ok.jpg.webp',
        ];

        foreach ($uris as $uri) {
            $response = $this->get($uri);
            $this->assertSame(404, $response->getStatusCode(), $uri);
            $this->assertStringNotContainsString('secret', (string) $response->getContent(), $uri);
        }
    }

    public function test_symlink_leaving_the_disk_is_rejected(): void
    {
        $outside = sys_get_temp_dir().'/perf-outside-'.getmypid().'.jpg';
        imagejpeg(imagecreatetruecolor(50, 50), $outside);
        $link = Storage::disk('public')->path('linked.jpg');
        @symlink($outside, $link);

        try {
            $this->get('/img/240/linked.jpg')->assertNotFound();
        } finally {
            @unlink($link);
            @unlink($outside);
        }
    }

    public function test_missing_source_is_404_with_a_short_cache(): void
    {
        $response = $this->get('/img/640/products/khong-co.jpg');

        $response->assertNotFound();
        $this->assertStringContainsString('max-age=60', (string) $response->headers->get('Cache-Control'));
    }

    public function test_svg_and_gif_are_passed_through_unchanged(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>';
        Storage::disk('public')->put('logos/toshiko.svg', $svg);

        $response = $this->get('/img/640/logos/toshiko.svg');
        $response->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertSame($svg, $this->bodyOf($response));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));

        $gifPath = Storage::disk('public')->path('anim.gif');
        imagegif(imagecreatetruecolor(20, 10), $gifPath);

        $gif = $this->get('/img/120/anim.gif');
        $gif->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->assertSame(file_get_contents($gifPath), $this->bodyOf($gif));
        Storage::disk('public')->assertMissing('_derived/120/anim.gif.webp');
    }

    public function test_a_file_that_is_not_really_an_image_is_404(): void
    {
        Storage::disk('public')->put('fake.jpg', 'not an image at all');

        $this->get('/img/240/fake.jpg')->assertNotFound();
        Storage::disk('public')->assertMissing('_derived/240/fake.jpg.webp');
    }

    public function test_generation_is_throttled_per_ip_but_hits_are_not(): void
    {
        config(['perf.images.generate_per_minute' => 2]);

        foreach (['t1.jpg', 't2.jpg', 't3.jpg'] as $name) {
            $this->fixture($name, 300, 300);
        }

        $this->get('/img/120/t1.jpg')->assertOk();
        $this->get('/img/120/t2.jpg')->assertOk();
        $this->get('/img/120/t3.jpg')->assertStatus(429)->assertHeader('Retry-After');

        // Serving derivatives that already exist is never throttled.
        $this->get('/img/120/t1.jpg')->assertOk();
        $this->get('/img/120/t2.jpg')->assertOk();
    }

    private function fixture(string $path, int $width, int $height, string $type = 'jpg'): string
    {
        $file = Storage::disk('public')->path($path);
        @mkdir(dirname($file), 0755, true);

        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, (int) imagecolorallocate($image, 76, 42, 146));

        $type === 'png' ? imagepng($image, $file) : imagejpeg($image, $file, 90);

        return $file;
    }

    private function bodyOf(TestResponse $response): string
    {
        $base = $response->baseResponse;

        return $base instanceof BinaryFileResponse
            ? (string) file_get_contents($base->getFile()->getPathname())
            : (string) $response->getContent();
    }
}
