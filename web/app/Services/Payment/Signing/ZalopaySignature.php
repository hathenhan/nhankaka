<?php

namespace App\Services\Payment\Signing;

/**
 * ZaloPay (API v2) MACs: HMAC-SHA256 over fields joined with "|", lower-case hex.
 * key1 signs what we send, key2 signs what ZaloPay sends back.
 */
final class ZalopaySignature
{
    /**
     * Fields of the browser redirect that are covered by its checksum.
     */
    public const REDIRECT_FIELDS = ['appid', 'apptransid', 'pmcid', 'bankcode', 'amount', 'discountamount', 'status'];

    /**
     * mac of POST /v2/create: app_id|app_trans_id|app_user|amount|app_time|embed_data|item.
     *
     * @param  array<string, mixed>  $order
     */
    public static function signCreate(array $order, string $key1): string
    {
        $data = implode('|', [
            self::stringify($order['app_id'] ?? ''),
            self::stringify($order['app_trans_id'] ?? ''),
            self::stringify($order['app_user'] ?? ''),
            self::stringify($order['amount'] ?? ''),
            self::stringify($order['app_time'] ?? ''),
            self::stringify($order['embed_data'] ?? ''),
            self::stringify($order['item'] ?? ''),
        ]);

        return hash_hmac('sha256', $data, $key1);
    }

    /**
     * mac of POST /v2/query: app_id|app_trans_id|key1.
     */
    public static function signQuery(string $appId, string $appTransId, string $key1): string
    {
        return hash_hmac('sha256', $appId.'|'.$appTransId.'|'.$key1, $key1);
    }

    /**
     * mac of a callback: HMAC of the `data` JSON string exactly as it was received.
     */
    public static function signCallback(string $data, string $key2): string
    {
        return hash_hmac('sha256', $data, $key2);
    }

    public static function verifyCallback(mixed $data, mixed $mac, string $key2): bool
    {
        if ($key2 === '' || ! is_string($data) || $data === '' || ! is_string($mac) || $mac === '') {
            return false;
        }

        return hash_equals(self::signCallback($data, $key2), strtolower($mac));
    }

    /**
     * checksum of the browser redirect:
     * appid|apptransid|pmcid|bankcode|amount|discountamount|status.
     *
     * @param  array<string, mixed>  $query
     */
    public static function signRedirect(array $query, string $key2): string
    {
        $parts = [];

        foreach (self::REDIRECT_FIELDS as $field) {
            $parts[] = self::stringify($query[$field] ?? '');
        }

        return hash_hmac('sha256', implode('|', $parts), $key2);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public static function verifyRedirect(array $query, string $key2): bool
    {
        $given = $query['checksum'] ?? null;

        if ($key2 === '' || ! is_string($given) || $given === '') {
            return false;
        }

        return hash_equals(self::signRedirect($query, $key2), strtolower($given));
    }

    private static function stringify(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
