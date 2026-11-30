<?php

namespace App\Services\Payment;

use App\Support\Settings;

/**
 * Reads the settings of a payment gateway.
 *
 * A value comes from the admin settings ("payment.<gateway>.<key>", stored
 * encrypted for secrets) and falls back to config/payment.php (from .env).
 * A blank stored value counts as "not set", so clearing a field in the admin
 * panel brings the .env value back. Nothing here logs a value.
 */
final class PaymentConfig
{
    /**
     * Seconds to wait for the TCP/TLS connection to a gateway.
     */
    public const CONNECT_TIMEOUT = 10;

    /**
     * Seconds a whole server-to-server call may take when config/payment.php gives no value.
     */
    public const DEFAULT_TIMEOUT = 20;

    public function get(string $gateway, string $key, mixed $default = null): mixed
    {
        $path = "payment.{$gateway}.{$key}";
        $value = Settings::get($path);

        if (self::isBlank($value)) {
            $value = config($path);
        }

        return self::isBlank($value) ? $default : $value;
    }

    /**
     * Trimmed string value, '' when nothing is configured.
     */
    public function string(string $gateway, string $key, string $default = ''): string
    {
        $value = $this->get($gateway, $key, $default);

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    /**
     * The gateway is switched on (says nothing about its credentials).
     */
    public function enabled(string $gateway): bool
    {
        $value = $this->get($gateway, 'enabled', false);

        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /**
     * True when every one of the keys has a non-blank value.
     */
    public function has(string $gateway, string ...$keys): bool
    {
        foreach ($keys as $key) {
            if ($this->string($gateway, $key) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Gateway base URL without a trailing slash.
     */
    public function endpoint(string $gateway, string $key = 'endpoint'): string
    {
        return rtrim($this->string($gateway, $key), '/');
    }

    /**
     * Minutes a pending online payment stays valid.
     */
    public function pendingExpireMinutes(): int
    {
        $minutes = Settings::get('payment.pending_expire_minutes') ?? config('payment.pending_expire_minutes');

        return is_numeric($minutes) && (int) $minutes > 0 ? (int) $minutes : 30;
    }

    /**
     * Minutes an order unpaid through an online gateway is kept before `orders:cancel-stale` cancels it.
     */
    public function staleOrderCancelMinutes(): int
    {
        $minutes = Settings::get('payment.stale_order_cancel_minutes') ?? config('payment.stale_order_cancel_minutes');

        return is_numeric($minutes) && (int) $minutes > 0 ? (int) $minutes : 120;
    }

    /**
     * Total timeout (seconds) of a server-to-server call.
     */
    public function timeout(): int
    {
        $seconds = config('payment.http_timeout');

        return is_numeric($seconds) && (int) $seconds > 0 ? (int) $seconds : self::DEFAULT_TIMEOUT;
    }

    public function connectTimeout(): int
    {
        return min(self::CONNECT_TIMEOUT, $this->timeout());
    }

    /**
     * Account that receives bank transfers (settings "bank.*").
     *
     * @return array{name: string, bin: string, account_number: string, account_name: string}
     */
    public function bankAccount(): array
    {
        $read = static function (string $key): string {
            $value = Settings::get('bank.'.$key);

            return is_scalar($value) ? trim((string) $value) : '';
        };

        return [
            'name' => $read('name'),
            'bin' => preg_replace('/\D+/', '', $read('bin')) ?? '',
            'account_number' => preg_replace('/\s+/', '', $read('account_number')) ?? '',
            'account_name' => $read('account_name'),
        ];
    }

    private static function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
