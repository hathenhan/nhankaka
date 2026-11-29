<?php

namespace Tests\Feature\Kernel;

use App\Support\Settings;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ConfigTest extends TestCase
{
    public function test_site_defaults(): void
    {
        $defaults = config('site.defaults');

        $this->assertSame('CÔNG TY TNHH ĐẦU TƯ VÀ THƯƠNG MẠI DỊCH VỤ NHÂN HÒA', $defaults['site']['legal_name']);
        $this->assertSame('0111271439', $defaults['site']['tax_code']);
        $this->assertSame('0916 150 000', $defaults['site']['hotline_warranty']);
        $this->assertSame('08:00 – 22:00', $defaults['site']['opening_hours']);
        $this->assertNull($defaults['site']['logo_path']);
        $this->assertTrue($defaults['seo']['index_site']);
        $this->assertSame(['gtm_id', 'ga4_id', 'meta_pixel_id', 'tiktok_pixel_id', 'head_html', 'body_html'], array_keys($defaults['tracking']));
        $this->assertSame(0, $defaults['shipping']['free_threshold']);
        $this->assertSame(0, $defaults['shipping']['flat_fee']);
        $this->assertTrue($defaults['checkout']['deposit_enabled']);
        $this->assertSame(20, $defaults['checkout']['deposit_percent']);
        $this->assertSame(10_000_000, $defaults['checkout']['deposit_min_order']);
        $this->assertSame(['name' => 'Vietcombank', 'bin' => '970436', 'account_number' => '1062266999', 'account_name' => 'CONG TY TNHH DAU TU VA TMDV NHAN HOA'], $defaults['bank']);
        $this->assertSame(['return_days' => 15, 'free_shipping' => true], $defaults['policy']);
        $this->assertSame('backend', config('site.admin.path'));
    }

    public function test_reserved_slugs_cover_the_route_prefixes(): void
    {
        $reserved = config('site.reserved_slugs');

        foreach (['search', 'so-sanh', 'gio-hang', 'thanh-toan', 'don-hang', 'tra-cuu-don-hang', 'payment', 'webhooks', 'tra-gop', 'bao-gia', 'chon-pin-xe-nang', 'tin-tuc', 'cua-hang', 'lien-he', 'yeu-cau-goi-lai', 'tai-khoan', 'san-pham', 'sitemap', 'sitemap.xml', 'robots.txt', 'llms.txt', 'feed', 'img', 'backend', 'storage', 'build', 'up', 'livewire', 'filament', 'api', 'css', 'js', 'fonts', 'images', 'vendor', 'favicon.ico', 'favicon.svg', '__styleguide'] as $slug) {
            $this->assertContains($slug, $reserved);
        }

        $this->assertSame($reserved, array_values(array_unique($reserved)));
        $this->assertContains(config('site.admin.path'), $reserved);

        // Every literal first segment of a registered route is reserved.
        foreach (Route::getRoutes() as $route) {
            $first = explode('/', trim($route->uri(), '/'))[0];

            // Livewire 4 registers its endpoints under a hashed prefix ("livewire-81123366").
            if ($first === '' || str_starts_with($first, '{') || str_starts_with($first, 'livewire-')) {
                continue;
            }

            $this->assertContains($first, $reserved, "Route [{$route->uri()}] uses an unreserved first segment");
        }
    }

    public function test_payment_config(): void
    {
        $this->assertSame(30, config('payment.pending_expire_minutes'));

        foreach (['cod', 'bank_transfer', 'vnpay', 'momo', 'zalopay', 'payos', 'installment'] as $gateway) {
            $this->assertIsBool(config("payment.{$gateway}.enabled"), $gateway);
        }

        $this->assertTrue(config('payment.cod.enabled'));
        $this->assertTrue(config('payment.bank_transfer.enabled'));
        $this->assertTrue(config('payment.installment.enabled'));
        $this->assertArrayHasKey('webhook_secret', config('payment.bank_transfer'));
        $this->assertSame(['enabled', 'tmn_code', 'hash_secret', 'url', 'version', 'locale'], array_keys(config('payment.vnpay')));
        $this->assertSame(['enabled', 'partner_code', 'access_key', 'secret_key', 'endpoint', 'request_type'], array_keys(config('payment.momo')));
        $this->assertSame(['enabled', 'app_id', 'key1', 'key2', 'endpoint'], array_keys(config('payment.zalopay')));
        $this->assertSame(['enabled', 'client_id', 'api_key', 'checksum_key', 'endpoint'], array_keys(config('payment.payos')));
    }

    public function test_crm_config(): void
    {
        $this->assertIsBool(config('crm.enabled'));
        $this->assertStringStartsWith('https://', config('crm.base_url'));
        $this->assertStringEndsNotWith('/', config('crm.base_url'));
        $this->assertSame(30, config('crm.timeout'));
        $this->assertSame(3600, config('crm.token_ttl'));
        $this->assertNotSame('', config('crm.source'));
    }

    public function test_env_example_documents_every_gateway_and_holds_no_secret(): void
    {
        $lines = file(base_path('.env.example'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $values = [];

        foreach ($lines as $line) {
            if (preg_match('/^#?\s*([A-Z][A-Z0-9_]+)=(.*)$/', $line, $m) === 1) {
                $values[$m[1]] = $m[2];
            }
        }

        foreach (['APP_KEY', 'ADMIN_PASSWORD', 'BANK_WEBHOOK_SECRET', 'VNPAY_TMN_CODE', 'VNPAY_HASH_SECRET', 'MOMO_PARTNER_CODE', 'MOMO_ACCESS_KEY', 'MOMO_SECRET_KEY', 'ZALOPAY_APP_ID', 'ZALOPAY_KEY1', 'ZALOPAY_KEY2', 'PAYOS_CLIENT_ID', 'PAYOS_API_KEY', 'PAYOS_CHECKSUM_KEY', 'TOSHIKO_CRM_EMAIL', 'TOSHIKO_CRM_PASSWORD', 'DB_PASSWORD', 'AWS_SECRET_ACCESS_KEY'] as $secret) {
            $this->assertArrayHasKey($secret, $values, $secret);
            $this->assertSame('', $values[$secret], "{$secret} must be empty in .env.example");
        }

        $this->assertSame('Toshiko', $values['APP_NAME']);
        $this->assertSame('vi', $values['APP_LOCALE']);
        $this->assertSame('vi', $values['APP_FALLBACK_LOCALE']);
        $this->assertSame('vi_VN', $values['APP_FAKER_LOCALE']);
        $this->assertSame('Asia/Ho_Chi_Minh', $values['APP_TIMEZONE']);
        $this->assertSame('true', $values['SEED_DEMO']);
        $this->assertArrayHasKey('ADMIN_EMAIL', $values);
        $this->assertArrayHasKey('VITE_BUILD_DIRECTORY', $values);
        $this->assertSame('false', $values['CRM_ENABLED']);
    }

    public function test_settings_read_the_site_defaults(): void
    {
        $this->assertSame(config('site.defaults.site.hotline_sales'), Settings::get('site.hotline_sales'));
    }
}
