<?php

namespace Tests\Feature\Kernel;

use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_falls_back_to_config_defaults_then_to_the_given_default(): void
    {
        $this->assertSame('Toshiko', Settings::get('site.name'));
        $this->assertSame('0981 580 000', Settings::get('site.hotline_sales'));
        $this->assertSame(2014, Settings::get('site.founding_year'));
        $this->assertSame('970436', Settings::get('bank.bin'));
        $this->assertTrue(Settings::get('seo.index_site'));

        // Default null in config: the caller's default applies.
        $this->assertNull(Settings::get('tracking.gtm_id'));
        $this->assertSame('GTM-X', Settings::get('tracking.gtm_id', 'GTM-X'));
        $this->assertSame('x', Settings::get('unknown.key', 'x'));
        $this->assertSame('lazy', Settings::get('unknown.key', fn () => 'lazy'));
        $this->assertNull(Settings::get('unknown.key'));
    }

    public function test_set_overrides_the_default_and_keeps_types(): void
    {
        Settings::set('site.hotline_sales', '1900 1234');
        Settings::set('checkout.deposit_percent', 30);
        Settings::set('seo.index_site', false);
        Settings::set('shipping.flat_fee', 0);
        Settings::set('custom.list', ['a' => 1, 'b' => ['c' => 'Tiếng Việt']]);

        $this->assertSame('1900 1234', Settings::get('site.hotline_sales'));
        $this->assertSame(30, Settings::get('checkout.deposit_percent'));
        $this->assertFalse(Settings::get('seo.index_site'));
        $this->assertSame(0, Settings::get('shipping.flat_fee', 99));
        $this->assertSame(['a' => 1, 'b' => ['c' => 'Tiếng Việt']], Settings::get('custom.list'));

        Settings::set('site.hotline_sales', '1900 9999');
        $this->assertSame('1900 9999', Settings::get('site.hotline_sales'));
        $this->assertSame(1, Setting::where('key', 'site.hotline_sales')->count());
    }

    public function test_a_null_value_falls_back_to_the_default(): void
    {
        Settings::set('site.name', null);

        $this->assertSame('Toshiko', Settings::get('site.name'));
        $this->assertSame('fallback', Settings::get('custom.unset', 'fallback'));
    }

    public function test_typed_readers(): void
    {
        $this->assertTrue(Settings::bool('checkout.deposit_enabled'));
        $this->assertTrue(Settings::bool('unknown.flag', true));
        $this->assertFalse(Settings::bool('unknown.flag'));
        $this->assertSame(10_000_000, Settings::int('checkout.deposit_min_order'));
        $this->assertSame(7, Settings::int('unknown.number', 7));

        Settings::set('checkout.deposit_enabled', '0');
        Settings::set('checkout.deposit_min_order', '5000000');

        $this->assertFalse(Settings::bool('checkout.deposit_enabled'));
        $this->assertSame(5_000_000, Settings::int('checkout.deposit_min_order'));
        $this->assertTrue(Settings::has('site.name'));
        $this->assertFalse(Settings::has('tracking.gtm_id'));
    }

    public function test_many_and_all(): void
    {
        Settings::set('site.name', 'Toshiko Demo');

        $this->assertSame(
            ['site.name' => 'Toshiko Demo', 'site.tax_code' => '0111271439', 'nope' => null],
            Settings::many(['site.name', 'site.tax_code', 'nope']),
        );
        $this->assertSame(
            ['site.name' => 'Toshiko Demo', 'tracking.ga4_id' => 'G-1'],
            Settings::many(['site.name' => 'x', 'tracking.ga4_id' => 'G-1']),
        );

        $all = Settings::all();
        $this->assertSame('Toshiko Demo', $all['site.name']);
        $this->assertSame('Vietcombank', $all['bank.name']);
        $this->assertArrayHasKey('tracking.gtm_id', $all);
    }

    public function test_forget_restores_the_default(): void
    {
        Settings::set('site.name', 'Khác');
        $this->assertSame('Khác', Settings::get('site.name'));

        Settings::forget('site.name');

        $this->assertSame('Toshiko', Settings::get('site.name'));
        $this->assertSame(0, Setting::where('key', 'site.name')->count());
    }

    public function test_all_rows_are_loaded_once_and_cached(): void
    {
        Settings::set('site.name', 'A');
        Settings::set('site.tagline', 'B');

        DB::enableQueryLog();
        Settings::get('site.name');
        Settings::get('site.tagline');
        Settings::get('missing');
        Settings::all();
        $this->assertCount(1, DB::getQueryLog());

        // A new request (fresh in-memory map) is served from the cache store.
        DB::flushQueryLog();
        $this->app->forgetInstance('kernel.settings.memo');
        $this->assertSame('A', Settings::get('site.name'));
        $this->assertCount(0, DB::getQueryLog());
        $this->assertTrue(Cache::has(Settings::CACHE_KEY));
    }

    public function test_writes_through_the_model_invalidate_the_cache(): void
    {
        $this->assertSame('Toshiko', Settings::get('site.name'));

        $setting = Setting::create(['key' => 'site.name', 'value' => 'Qua model']);
        $this->assertSame('Qua model', Settings::get('site.name'));

        $setting->update(['value' => 'Sửa']);
        $this->assertSame('Sửa', Settings::get('site.name'));

        $setting->delete();
        $this->assertSame('Toshiko', Settings::get('site.name'));
    }

    public function test_set_works_while_all_events_are_faked(): void
    {
        $this->assertSame('Toshiko', Settings::get('site.name'));

        Event::fake();
        Settings::set('site.name', 'Faked');
        $this->assertSame('Faked', Settings::get('site.name'));

        Settings::forget('site.name');
        $this->assertSame('Toshiko', Settings::get('site.name'));
    }

    public function test_encrypted_values_are_transparent_and_never_stored_or_cached_in_clear(): void
    {
        $secret = 'S3CRET-hash-key-ĐẶC-BIỆT';

        Settings::set('payment.vnpay.hash_secret', $secret, encrypted: true);
        Settings::set('payment.payos', ['api_key' => $secret], true);

        $this->assertSame($secret, Settings::get('payment.vnpay.hash_secret'));
        $this->assertSame(['api_key' => $secret], Settings::get('payment.payos'));
        $this->assertTrue(Setting::where('key', 'payment.vnpay.hash_secret')->value('is_encrypted'));

        foreach (DB::table('settings')->pluck('value') as $raw) {
            $this->assertStringNotContainsString('S3CRET', (string) $raw);
        }

        $this->assertStringNotContainsString('S3CRET', serialize(Cache::get(Settings::CACHE_KEY)));

        // Re-saving without the flag stores it in clear again.
        Settings::set('payment.vnpay.hash_secret', 'plain');
        $this->assertFalse(Setting::where('key', 'payment.vnpay.hash_secret')->value('is_encrypted'));
        $this->assertSame('"plain"', DB::table('settings')->where('key', 'payment.vnpay.hash_secret')->value('value'));
    }

    public function test_a_value_encrypted_with_another_key_reads_as_not_set_without_logging(): void
    {
        Log::spy();
        Settings::set('crm.password', 'old-secret', true);

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstances();
        Settings::flush();

        $this->assertNull(Settings::get('crm.password'));
        $this->assertSame('dflt', Settings::get('crm.password', 'dflt'));
        Log::shouldNotHaveReceived('error');
    }

    public function test_it_serves_defaults_when_the_settings_table_does_not_exist(): void
    {
        Log::spy();
        Settings::flush();
        Schema::drop('settings');

        $this->assertSame('Toshiko', Settings::get('site.name'));
        $this->assertSame('d', Settings::get('nope', 'd'));
        $this->assertSame('Vietcombank', Settings::all()['bank.name']);
        $this->assertSame(['site.tax_code' => '0111271439'], Settings::many(['site.tax_code']));
        $this->assertFalse(Cache::has(Settings::CACHE_KEY));
        Log::shouldNotHaveReceived('error');
    }

    public function test_it_serves_defaults_when_neither_cache_nor_database_is_usable(): void
    {
        Settings::set('site.name', 'Stored');
        Settings::flush();

        config(['cache.default' => 'database']);
        Schema::drop('cache');

        // Cache broken, database fine: read straight from the table.
        $this->assertSame('Stored', Settings::get('site.name'));

        $this->app->forgetInstance('kernel.settings.memo');
        Schema::drop('settings');
        $this->assertSame('Toshiko', Settings::get('site.name'));
    }
}
