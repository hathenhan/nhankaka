<?php

namespace App\Services\Payment\Signing;

/**
 * PayOS signatures: HMAC-SHA256 with the checksum key, lower-case hex.
 *
 * - Creating a payment link signs five fields in a fixed order.
 * - A webhook signs its whole `data` object: keys sorted alphabetically, joined
 *   as key=value with "&"; null / "null" / "undefined" count as an empty string
 *   and nested lists are JSON-encoded with the keys of their items sorted
 *   (the algorithm of PayOS' own SDKs).
 */
final class PayosSignature
{
    /**
     * Signed fields of POST /v2/payment-requests, in signing order.
     */
    public const CREATE_FIELDS = ['amount', 'cancelUrl', 'description', 'orderCode', 'returnUrl'];

    /**
     * @param  array<string, mixed>  $request
     */
    public static function createData(array $request): string
    {
        $pairs = [];

        foreach (self::CREATE_FIELDS as $field) {
            $pairs[] = $field.'='.self::stringify($request[$field] ?? '');
        }

        return implode('&', $pairs);
    }

    /**
     * @param  array<string, mixed>  $request
     */
    public static function signCreate(array $request, string $checksumKey): string
    {
        return hash_hmac('sha256', self::createData($request), $checksumKey);
    }

    /**
     * The string a webhook signature is computed over.
     *
     * @param  array<string, mixed>  $data  the `data` object of the webhook
     */
    public static function objectData(array $data): string
    {
        ksort($data, SORT_STRING);

        $pairs = [];

        foreach ($data as $key => $value) {
            $pairs[] = $key.'='.self::stringify($value);
        }

        return implode('&', $pairs);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function signObject(array $data, string $checksumKey): string
    {
        return hash_hmac('sha256', self::objectData($data), $checksumKey);
    }

    /**
     * Constant-time check of a webhook: `$data` is its data object, `$signature`
     * the signature that came with it.
     */
    public static function verifyObject(mixed $data, mixed $signature, string $checksumKey): bool
    {
        if ($checksumKey === '' || ! is_array($data) || $data === [] || ! is_string($signature) || $signature === '') {
            return false;
        }

        return hash_equals(self::signObject($data, $checksumKey), strtolower($signature));
    }

    private static function stringify(mixed $value): string
    {
        if ($value === null || $value === 'null' || $value === 'undefined') {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            return (string) json_encode(self::sortNested($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        if (is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX) {
            return (string) (int) $value;
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Objects inside a nested value get their keys sorted; lists keep their order.
     */
    private static function sortNested(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::sortNested(...), $value);
    }
}
