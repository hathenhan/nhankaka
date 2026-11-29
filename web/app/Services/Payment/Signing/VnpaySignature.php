<?php

namespace App\Services\Payment\Signing;

/**
 * VNPay 2.1.0 checksum: the parameters sorted by key and joined as
 * urlencode(key)=urlencode(value) with "&" (spaces become "+"), signed with
 * HMAC-SHA512 and the merchant's hash secret, lower-case hex.
 */
final class VnpaySignature
{
    /**
     * Parameters that are never part of the signed data.
     */
    public const UNSIGNED = ['vnp_SecureHash', 'vnp_SecureHashType'];

    /**
     * The exact string that is signed; it is also the query string of the pay URL.
     *
     * @param  array<string, mixed>  $params
     */
    public static function hashData(array $params, bool $keepEmpty = false): string
    {
        $params = self::signable($params, $keepEmpty);
        ksort($params, SORT_STRING);

        $pairs = [];

        foreach ($params as $key => $value) {
            $pairs[] = urlencode((string) $key).'='.urlencode((string) $value);
        }

        return implode('&', $pairs);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public static function sign(array $params, string $secret, bool $keepEmpty = false): string
    {
        return hash_hmac('sha512', self::hashData($params, $keepEmpty), $secret);
    }

    /**
     * Constant-time check of the vnp_SecureHash of a return or IPN request.
     *
     * VNPay's own samples disagree on parameters with an empty value (the PHP one
     * signs "key=", the Java and C# ones leave them out), so both readings are
     * accepted; either needs the secret.
     *
     * @param  array<string, mixed>  $params  every vnp_* parameter that was received
     */
    public static function verify(array $params, string $secret): bool
    {
        $given = $params['vnp_SecureHash'] ?? null;

        if ($secret === '' || ! is_string($given) || $given === '') {
            return false;
        }

        $given = strtolower($given);

        return hash_equals(self::sign($params, $secret), $given)
            || hash_equals(self::sign($params, $secret, keepEmpty: true), $given);
    }

    /**
     * Only scalar vnp_* parameters, without the hash itself.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    public static function signable(array $params, bool $keepEmpty = false): array
    {
        $signable = [];

        foreach ($params as $key => $value) {
            $key = (string) $key;

            if (! str_starts_with($key, 'vnp_') || in_array($key, self::UNSIGNED, true)) {
                continue;
            }

            if ($value === null) {
                $value = '';
            }

            if (! is_scalar($value) || (! $keepEmpty && (string) $value === '')) {
                continue;
            }

            $signable[$key] = (string) $value;
        }

        return $signable;
    }
}
