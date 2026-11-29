<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use App\Support\Settings;
use Database\Factories\SettingFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Key/value application setting (`key` is dotted, e.g. "site.hotline_sales").
 * Read settings through App\Support\Settings, which adds defaults and caching.
 *
 * `value` holds any JSON-serialisable value. When `is_encrypted` is set (gateway
 * secrets, CRM password…) the JSON is encrypted with the app key and stored as
 * {"__enc": "<ciphertext>"}; the marker makes the stored value self-describing,
 * so it decrypts correctly even when only the `value` column was selected
 * (e.g. Setting::pluck('value', 'key')).
 */
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use BustsPageCache, HasFactory;

    private const ENCRYPTED_MARKER = '__enc';

    protected $fillable = [
        'key',
        'value',
        'is_encrypted',
    ];

    protected $attributes = [
        'is_encrypted' => false,
    ];

    /**
     * Keep App\Support\Settings (cached map of all rows) in step with every
     * write made through the model, e.g. by an admin form.
     */
    protected static function booted(): void
    {
        static::saved(static fn () => Settings::flush());
        static::deleted(static fn () => Settings::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    /**
     * @return Attribute<mixed, mixed>
     */
    protected function value(): Attribute
    {
        return Attribute::make(
            get: static fn (mixed $raw): mixed => self::decodeStored($raw),
            set: static fn (mixed $value, array $attributes): array => [
                'value' => self::encodeForStorage($value, (bool) ($attributes['is_encrypted'] ?? false)),
            ],
        );
    }

    /**
     * Flipping the flag re-encodes the value already held, so the result does not
     * depend on the order in which `value` and `is_encrypted` are assigned.
     *
     * @return Attribute<bool, bool>
     */
    protected function isEncrypted(): Attribute
    {
        return Attribute::set(static function (mixed $flag, array $attributes): array {
            $flag = (bool) $flag;
            $changes = ['is_encrypted' => $flag];

            if (array_key_exists('value', $attributes) && $flag !== self::isStoredEncrypted($attributes['value'])) {
                $changes['value'] = self::encodeForStorage(self::decodeStored($attributes['value']), $flag);
            }

            return $changes;
        });
    }

    private static function encodeForStorage(mixed $value, bool $encrypt): ?string
    {
        if ($value === null) {
            return null;
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $encrypt
            ? json_encode([self::ENCRYPTED_MARKER => Crypt::encryptString($json)], JSON_THROW_ON_ERROR)
            : $json;
    }

    private static function decodeStored(mixed $raw): mixed
    {
        if ($raw === null) {
            return null;
        }

        $decoded = json_decode((string) $raw, true);

        if (! self::isEncryptedPayload($decoded)) {
            return $decoded;
        }

        try {
            return json_decode(Crypt::decryptString($decoded[self::ENCRYPTED_MARKER]), true);
        } catch (DecryptException) {
            // Written with another APP_KEY: unreadable, treat as "not set".
            return null;
        }
    }

    private static function isStoredEncrypted(mixed $raw): bool
    {
        return is_string($raw) && self::isEncryptedPayload(json_decode($raw, true));
    }

    private static function isEncryptedPayload(mixed $decoded): bool
    {
        return is_array($decoded)
            && count($decoded) === 1
            && is_string($decoded[self::ENCRYPTED_MARKER] ?? null);
    }
}
