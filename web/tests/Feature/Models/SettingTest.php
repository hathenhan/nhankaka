<?php

namespace Tests\Feature\Models;

use App\Models\Setting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SettingTest extends ModelTestCase
{
    private function rawValue(Setting $setting): ?string
    {
        return DB::table('settings')->where('id', $setting->id)->value('value');
    }

    public function test_value_round_trips_any_json_type(): void
    {
        $values = [
            'string' => '0981 580 000',
            'unicode' => 'Công ty TNHH Toshiko Việt Nam',
            'integer' => 500_000,
            'float' => 0.3,
            'true' => true,
            'false' => false,
            'list' => ['vnpay', 'momo'],
            'map' => ['flat_fee' => 50_000, 'free_threshold' => 5_000_000, 'nested' => ['a' => null]],
            'empty string' => '',
            'zero' => 0,
        ];

        foreach ($values as $label => $value) {
            $setting = Setting::create(['key' => 'test.'.md5($label), 'value' => $value]);

            $this->assertSame($value, $setting->value, "In-memory value [{$label}]");
            $this->assertSame($value, $setting->fresh()->value, "Stored value [{$label}]");
        }
    }

    public function test_plain_values_are_stored_as_readable_json(): void
    {
        $setting = Setting::create(['key' => 'site.name', 'value' => 'Toshiko Việt Nam']);

        $this->assertSame('"Toshiko Việt Nam"', $this->rawValue($setting));
        $this->assertFalse($setting->fresh()->is_encrypted);
    }

    public function test_null_is_stored_as_null(): void
    {
        $setting = Setting::create(['key' => 'site.empty', 'value' => null]);

        $this->assertNull($this->rawValue($setting));
        $this->assertNull($setting->fresh()->value);

        $encrypted = Setting::create(['key' => 'payment.empty', 'value' => null, 'is_encrypted' => true]);
        $this->assertNull($this->rawValue($encrypted));
        $this->assertNull($encrypted->fresh()->value);
    }

    public function test_encrypted_value_is_not_readable_in_the_database(): void
    {
        $setting = Setting::create(['key' => 'payment.vnpay.hash_secret', 'value' => 'SUPERSECRETHASH', 'is_encrypted' => true]);

        $raw = $this->rawValue($setting);

        $this->assertStringNotContainsString('SUPERSECRETHASH', (string) $raw);
        $this->assertJson((string) $raw);
        $this->assertSame('"SUPERSECRETHASH"', Crypt::decryptString(json_decode((string) $raw, true)['__enc']));

        $this->assertSame('SUPERSECRETHASH', $setting->value);
        $this->assertSame('SUPERSECRETHASH', $setting->fresh()->value);
        $this->assertTrue($setting->fresh()->is_encrypted);
    }

    public function test_encryption_does_not_depend_on_attribute_order(): void
    {
        $flagFirst = Setting::create(['is_encrypted' => true, 'key' => 'a.secret', 'value' => ['client_id' => 'abc', 'api_key' => 'k-123']]);
        $valueFirst = Setting::create(['value' => ['client_id' => 'abc', 'api_key' => 'k-123'], 'key' => 'b.secret', 'is_encrypted' => true]);

        $late = new Setting(['key' => 'c.secret']);
        $late->value = 'k-123';
        $late->is_encrypted = true;
        $late->save();

        foreach ([$flagFirst, $valueFirst, $late] as $setting) {
            $this->assertStringNotContainsString('k-123', (string) $this->rawValue($setting));
            $this->assertStringContainsString('__enc', (string) $this->rawValue($setting));
        }

        $this->assertSame(['client_id' => 'abc', 'api_key' => 'k-123'], $flagFirst->fresh()->value);
        $this->assertSame(['client_id' => 'abc', 'api_key' => 'k-123'], $valueFirst->fresh()->value);
        $this->assertSame('k-123', $late->fresh()->value);
    }

    public function test_updating_an_encrypted_setting_keeps_it_encrypted(): void
    {
        $setting = Setting::create(['key' => 'crm.password', 'value' => 'old-pass', 'is_encrypted' => true]);

        $loaded = Setting::query()->findOrFail($setting->id);
        $loaded->update(['value' => 'new-pass']);

        $this->assertStringNotContainsString('new-pass', (string) $this->rawValue($setting));
        $this->assertSame('new-pass', $setting->fresh()->value);

        // Saving again without touching the value does not re-encrypt or corrupt it.
        $before = $this->rawValue($setting);
        Setting::query()->findOrFail($setting->id)->update(['is_encrypted' => true]);
        $this->assertSame($before, $this->rawValue($setting));
    }

    public function test_toggling_the_flag_re_encodes_the_stored_value(): void
    {
        $setting = Setting::create(['key' => 'payment.momo.secret_key', 'value' => 'momo-secret']);
        $this->assertSame('"momo-secret"', $this->rawValue($setting));

        $setting->update(['is_encrypted' => true]);
        $this->assertStringNotContainsString('momo-secret', (string) $this->rawValue($setting));
        $this->assertSame('momo-secret', $setting->fresh()->value);

        Setting::query()->findOrFail($setting->id)->update(['is_encrypted' => false]);
        $this->assertSame('"momo-secret"', $this->rawValue($setting));
        $this->assertSame('momo-secret', $setting->fresh()->value);
    }

    public function test_pluck_decrypts_even_though_only_the_value_column_is_selected(): void
    {
        Setting::create(['key' => 'site.hotline_sales', 'value' => '0981 580 000']);
        Setting::create(['key' => 'payment.payos.api_key', 'value' => 'payos-key', 'is_encrypted' => true]);
        Setting::create(['key' => 'shipping.flat_fee', 'value' => 50_000]);

        $this->assertSame(
            ['payment.payos.api_key' => 'payos-key', 'shipping.flat_fee' => 50_000, 'site.hotline_sales' => '0981 580 000'],
            Setting::query()->orderBy('key')->pluck('value', 'key')->all(),
        );

        $partial = Setting::query()->where('key', 'payment.payos.api_key')->first(['id', 'value']);
        $this->assertSame('payos-key', $partial->value);
    }

    public function test_value_encrypted_with_another_app_key_reads_as_null_instead_of_crashing(): void
    {
        $foreign = new Encrypter(random_bytes(32), 'AES-256-CBC');
        $setting = Setting::factory()->create(['key' => 'payment.old']);

        DB::table('settings')->where('id', $setting->id)->update([
            'value' => json_encode(['__enc' => $foreign->encryptString('"secret"')]),
            'is_encrypted' => true,
        ]);

        $this->assertNull($setting->fresh()->value);
    }

    public function test_an_array_that_merely_looks_similar_is_not_mistaken_for_ciphertext(): void
    {
        $setting = Setting::create(['key' => 'test.lookalike', 'value' => ['__enc' => 'x', 'other' => 1]]);
        $this->assertSame(['__enc' => 'x', 'other' => 1], $setting->fresh()->value);

        $numeric = Setting::create(['key' => 'test.lookalike2', 'value' => ['__enc' => 5]]);
        $this->assertSame(['__enc' => 5], $numeric->fresh()->value);
    }

    public function test_key_is_unique(): void
    {
        Setting::create(['key' => 'site.name', 'value' => 'A']);

        $this->expectException(UniqueConstraintViolationException::class);

        Setting::create(['key' => 'site.name', 'value' => 'B']);
    }

    public function test_factory_encrypted_state(): void
    {
        $setting = Setting::factory()->encrypted()->create(['value' => 'top-secret']);

        $this->assertTrue($setting->is_encrypted);
        $this->assertStringNotContainsString('top-secret', (string) $this->rawValue($setting));
        $this->assertSame('top-secret', $setting->fresh()->value);
    }
}
