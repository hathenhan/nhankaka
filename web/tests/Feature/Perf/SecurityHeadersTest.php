<?php

namespace Tests\Feature\Perf;

use App\Services\Perf\AssetPreloads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private string $buildDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__perf/html', fn () => response('<html><h1>Xin chào</h1></html>'));
        Route::middleware('web')->get('/__perf/data', fn () => response()->json(['ok' => true]));
        Route::middleware('web')->get('/__perf/framed', fn () => response('<html>widget</html>')->header('X-Frame-Options', 'DENY'));

        $this->buildDirectory = 'build-perf-test-'.getmypid();
        AssetPreloads::flush();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path($this->buildDirectory));
        AssetPreloads::flush();

        parent::tearDown();
    }

    public function test_security_headers_are_present_on_web_responses(): void
    {
        $response = $this->get('/__perf/html');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups')
            ->assertHeaderMissing('Strict-Transport-Security')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');

        $permissions = (string) $response->headers->get('Permissions-Policy');
        $this->assertStringContainsString('camera=(self)', $permissions);
        $this->assertStringContainsString('microphone=(self)', $permissions);
        $this->assertStringContainsString('geolocation=(self)', $permissions);
    }

    public function test_hsts_is_sent_on_https_only(): void
    {
        $this->get('https://localhost/__perf/html')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        $this->get('/__perf/html', ['X-Forwarded-Proto' => 'https'])
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        $this->get('http://localhost/__perf/html')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_headers_set_by_the_response_are_kept(): void
    {
        $this->get('/__perf/framed')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_error_and_json_responses_get_the_headers_too(): void
    {
        $this->get('/__perf/data')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/khong-ton-tai-'.uniqid())->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_csp_is_configurable_report_only_by_default_and_skips_the_admin_panel(): void
    {
        config(['perf.csp.enabled' => true]);

        $policy = (string) $this->get('/__perf/html')->headers->get('Content-Security-Policy-Report-Only');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'/", $policy);

        config(['perf.csp.report_only' => false, 'perf.csp.policy' => "default-src 'self'; script-src 'self' {nonce}"]);
        $this->get('/__perf/html')->assertHeader('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');

        $this->get('/backend/login')->assertOk()->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_admin_panel_keeps_working_with_csp_switched_on(): void
    {
        config(['perf.csp.enabled' => true, 'perf.csp.report_only' => false]);

        $this->get('/backend/login')->assertOk()->assertHeaderMissing('Content-Security-Policy');

        $this->actingAsAdmin();
        $this->get('/backend')->assertOk()->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_livewire_endpoint_is_excluded_from_csp(): void
    {
        config(['perf.csp.enabled' => true, 'perf.csp.report_only' => false]);
        Route::middleware('web')->get('/livewire/__perf-probe', fn () => response('<html>probe</html>'));

        $this->get('/livewire/__perf-probe')->assertOk()
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_html_responses_preload_the_css_and_two_fonts_from_the_manifest(): void
    {
        $this->writeManifest();
        config(['kernel.vite_build_directory' => $this->buildDirectory]);

        $link = (string) $this->get('/__perf/html')->headers->get('Link');

        $dir = $this->buildDirectory;
        $this->assertStringContainsString("</{$dir}/assets/app-abc.css>; rel=preload; as=style", $link);
        $this->assertStringContainsString("</{$dir}/assets/be-vietnam-pro-latin-400-normal-x.woff2>; rel=preload; as=font; type=\"font/woff2\"; crossorigin", $link);
        $this->assertStringContainsString("</{$dir}/assets/bricolage-grotesque-latin-wght-normal-y.woff2>; rel=preload; as=font", $link);
        $this->assertSame(3, substr_count($link, 'rel=preload'));

        $this->get('/__perf/data')->assertHeaderMissing('Link');
    }

    public function test_a_missing_manifest_means_no_link_header(): void
    {
        config(['kernel.vite_build_directory' => 'build-does-not-exist-'.uniqid()]);

        $this->get('/__perf/html')->assertOk()->assertHeaderMissing('Link');
    }

    private function writeManifest(): void
    {
        File::ensureDirectoryExists(public_path($this->buildDirectory));
        File::put(public_path($this->buildDirectory.'/manifest.json'), json_encode([
            'resources/css/app.css' => ['file' => 'assets/app-abc.css', 'isEntry' => true],
            'resources/js/app.js' => ['file' => 'assets/app-def.js', 'isEntry' => true],
            'node_modules/@fontsource/be-vietnam-pro/files/be-vietnam-pro-latin-400-normal.woff2' => ['file' => 'assets/be-vietnam-pro-latin-400-normal-x.woff2'],
            'node_modules/@fontsource-variable/bricolage-grotesque/files/bricolage-grotesque-latin-wght-normal.woff2' => ['file' => 'assets/bricolage-grotesque-latin-wght-normal-y.woff2'],
        ]));
    }
}
