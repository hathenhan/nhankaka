<?php

namespace App\Services\Payment\Signing;

/**
 * MoMo signatures (API v2): HMAC-SHA256 with the secret key over
 * "key=value&key=value…" in a fixed, alphabetical field order, the values
 * taken as they are (not URL-encoded), lower-case hex.
 */
final class MomoSignature
{
    /**
     * Signed fields of POST /v2/gateway/api/create.
     */
    public const CREATE_FIELDS = [
        'accessKey', 'amount', 'extraData', 'ipnUrl', 'orderId', 'orderInfo',
        'partnerCode', 'redirectUrl', 'requestId', 'requestType',
    ];

    /**
     * Signed fields of the IPN body and of the redirect query string.
     */
    public const RESULT_FIELDS = [
        'accessKey', 'amount', 'extraData', 'message', 'orderId', 'orderInfo', 'orderType',
        'partnerCode', 'payType', 'requestId', 'responseTime', 'resultCode', 'transId',
    ];

    /**
     * @param  list<string>  $fields
     * @param  array<string, mixed>  $data
     */
    public static function rawData(array $fields, array $data): string
    {
        $pairs = [];

        foreach ($fields as $field) {
            $pairs[] = $field.'='.self::stringify($data[$field] ?? '');
        }

        return implode('&', $pairs);
    }

    /**
     * Signature of a create request. `$data` holds every CREATE_FIELDS value
     * except the access key.
     *
     * @param  array<string, mixed>  $data
     */
    public static function signCreate(array $data, string $accessKey, string $secretKey): string
    {
        return hash_hmac('sha256', self::rawData(self::CREATE_FIELDS, ['accessKey' => $accessKey] + $data), $secretKey);
    }

    /**
     * Signature MoMo puts on an IPN / redirect.
     *
     * @param  array<string, mixed>  $data
     */
    public static function signResult(array $data, string $accessKey, string $secretKey): string
    {
        return hash_hmac('sha256', self::rawData(self::RESULT_FIELDS, ['accessKey' => $accessKey] + $data), $secretKey);
    }

    /**
     * Constant-time check of the `signature` of an IPN / redirect.
     *
     * @param  array<string, mixed>  $data
     */
    public static function verifyResult(array $data, string $accessKey, string $secretKey): bool
    {
        $given = $data['signature'] ?? null;

        if ($secretKey === '' || $accessKey === '' || ! is_string($given) || $given === '') {
            return false;
        }

        return hash_equals(self::signResult($data, $accessKey, $secretKey), strtolower($given));
    }

    /**
     * Values as MoMo prints them: numbers without decoration, null as empty.
     */
    private static function stringify(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX) {
            return (string) (int) $value;
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
