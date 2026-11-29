<?php

namespace Tests\Feature\Design;

use App\Models\Product;
use App\Support\Settings;
use App\View\Storefront;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class LeadFormAndHelpersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_callback_form_wires_alpine_and_posts_to_the_lead_endpoint(): void
    {
        $product = Product::factory()->create();

        $html = Blade::render('<x-lead.callback-form source="product-page" :product="$product" button="Giữ suất ngay" tone="danger" />', ['product' => $product]);

        $this->assertStringContainsString('x-data="leadForm({ source: \'product-page\', productId: '.$product->id.', modal: null })"', $html);
        $this->assertStringContainsString('action="/yeu-cau-goi-lai"', $html);
        $this->assertStringContainsString('method="post"', $html);
        $this->assertStringContainsString('x-on:submit.prevent="submit()"', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('<input type="hidden" name="source" value="product-page">', $html);
        $this->assertStringContainsString('<input type="hidden" name="product_id" value="'.$product->id.'">', $html);

        // Phone field: labelled, telephone keyboard, autofill.
        $this->assertMatchesRegularExpression('#<label for="([^"]+)" class="sr-only">\s*Số điện thoại#', $html);
        $this->assertStringContainsString('type="tel"', $html);
        $this->assertStringContainsString('name="phone"', $html);
        $this->assertStringContainsString('inputmode="tel"', $html);
        $this->assertStringContainsString('autocomplete="tel"', $html);
        $this->assertStringContainsString('x-model="phone"', $html);

        // Honeypot: named "website", out of sight, out of the tab order.
        $this->assertMatchesRegularExpression('#aria-hidden="true">\s*<label[^>]*>Website</label>\s*<input type="text" name="website"[^>]*tabindex="-1"[^>]*autocomplete="off"#', $html);

        // Button and states.
        $this->assertStringContainsString('Giữ suất ngay', $html);
        $this->assertStringContainsString('bg-sale', $html);
        $this->assertStringContainsString('x-bind:aria-busy="loading"', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('x-show="done"', $html);
        $this->assertStringNotContainsString('name="name"', $html);
    }

    public function test_the_callback_form_can_ask_for_name_and_message_and_live_in_a_modal(): void
    {
        $html = Blade::render('<x-lead.callback-form source="'.str_repeat('x', 80).'" layout="stacked" label="Số điện thoại" with-name with-message modal="callback" />');

        $this->assertStringContainsString("modal: 'callback'", $html);
        $this->assertStringContainsString('productId: null', $html);
        $this->assertStringContainsString("source: '".str_repeat('x', 50)."'", $html);
        $this->assertStringNotContainsString(str_repeat('x', 51), $html);
        $this->assertStringContainsString('name="name"', $html);
        $this->assertStringContainsString('autocomplete="name"', $html);
        $this->assertStringContainsString('name="message"', $html);
        $this->assertStringNotContainsString('name="product_id"', $html);
        $this->assertStringContainsString('Gọi lại cho tôi', $html);
        $this->assertStringContainsString('bg-cta', $html);
    }

    public function test_site_data_comes_from_settings_or_from_config_when_static(): void
    {
        Settings::set('site.hotline_sales', '1900 6789');
        Settings::set('site.logo_path', 'brand/logo.png');
        Settings::set('site.email', '   ');

        $site = Storefront::site();

        $this->assertSame('1900 6789', $site['hotline_sales']);
        $this->assertSame('/storage/brand/logo.png', $site['logo_url']);
        $this->assertNull($site['email']);
        $this->assertSame('Toshiko', $site['name']);

        $static = Storefront::site(static: true);

        $this->assertSame('0981 580 000', $static['hotline_sales']);
        $this->assertNull($static['logo_url']);

        $this->assertStringContainsString('<img src="/storage/brand/logo.png" alt="Toshiko"', Blade::render('<x-brand.logo :site="$site" />', ['site' => $site]));
        $this->assertStringContainsString('<svg', Blade::render('<x-brand.logo :site="$site" />', ['site' => $static]));
        $this->assertStringContainsString('aria-label="Toshiko"', Blade::render('<x-brand.logo variant="white" />'));
    }

    public function test_tel_links_keep_digits_only(): void
    {
        $this->assertSame('tel:0981580000', Storefront::tel('0981 580 000'));
        $this->assertSame('tel:+84981580000', Storefront::tel('+84 (981) 580-000'));
        $this->assertSame('tel:19006789', Storefront::tel('1900.6789'));
        $this->assertNull(Storefront::tel(null));
        $this->assertNull(Storefront::tel('liên hệ'));
    }

    public function test_an_unknown_icon_name_falls_back_instead_of_failing(): void
    {
        $known = (string) Storefront::icon('heroicon-o-heart', 'size-5');
        $unknown = (string) Storefront::icon('heroicon-o-does-not-exist', 'size-5');
        $empty = (string) Storefront::icon(null, 'size-6', 'heroicon-o-inbox');

        $this->assertStringContainsString('<svg', $known);
        $this->assertStringContainsString('class="size-5"', $known);
        $this->assertSame(1, substr_count($known, 'aria-hidden="true"'));
        $this->assertSame((string) Storefront::icon('heroicon-o-squares-2x2', 'size-5'), $unknown);
        $this->assertStringContainsString('class="size-6"', $empty);
    }

    public function test_font_preloads_come_from_the_vite_manifest(): void
    {
        // Without a build (the test suite fakes Vite) nothing is preloaded.
        $this->assertSame([], Storefront::fontPreloads());

        $directory = 'build-design-test-'.getmypid();
        $path = public_path($directory);

        File::ensureDirectoryExists($path);

        try {
            File::put($path.'/manifest.json', json_encode(array_combine(
                Storefront::PRELOAD_FONTS,
                [['file' => 'assets/body-abc123.woff2'], ['file' => 'assets/display-def456.woff2']],
            ) + [
                'resources/css/app.css' => ['file' => 'assets/app-1.css', 'isEntry' => true, 'src' => 'resources/css/app.css'],
                'resources/js/app.js' => ['file' => 'assets/app-2.js', 'isEntry' => true, 'src' => 'resources/js/app.js'],
            ]));

            $this->withVite();
            Vite::clearResolvedInstance(\Illuminate\Foundation\Vite::class);
            Vite::useBuildDirectory($directory)->useHotFile($path.'/hot-does-not-exist');

            $fonts = Storefront::fontPreloads();

            $this->assertCount(2, $fonts);
            $this->assertStringEndsWith('/'.$directory.'/assets/body-abc123.woff2', $fonts[0]);
            $this->assertStringEndsWith('/'.$directory.'/assets/display-def456.woff2', $fonts[1]);

            $html = Blade::render('<x-layouts.app><h1>Fonts</h1></x-layouts.app>');

            $this->assertSame(2, preg_match_all('#<link rel="preload" href="[^"]+\.woff2" as="font" type="font/woff2" crossorigin>#', $html));
            $this->assertStringContainsString('assets/app-1.css', $html);
            $this->assertStringContainsString('assets/app-2.js', $html);
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_every_preloaded_font_is_declared_in_the_stylesheet(): void
    {
        $css = File::get(resource_path('css/app.css'));

        foreach (Storefront::PRELOAD_FONTS as $font) {
            $this->assertFileExists(base_path($font));
            $this->assertStringContainsString("url('../../".$font."')", $css);
        }

        $this->assertSame(substr_count($css, '@font-face'), substr_count($css, 'font-display: swap') + 2, 'Every web font swaps; the two fallback faces are local.');
        $this->assertStringNotContainsString('latin-ext', $css);
        $this->assertStringNotContainsString('fonts.bunny.net', File::get(base_path('vite.config.js')));
    }
}
