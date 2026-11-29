<?php

namespace App\Services\Payment\Support;

use Illuminate\Http\Request;

/**
 * Request data exactly as the gateway sent it.
 *
 * `$request->input()` has been through TrimStrings and ConvertEmptyStringsToNull,
 * which would change values that are part of a signature; these readers go back
 * to the raw query string and the raw body.
 */
final class RawInput
{
    /**
     * @return array<string, mixed>
     */
    public static function query(Request $request): array
    {
        $query = (string) $request->server->get('QUERY_STRING', '');

        if ($query === '') {
            return [];
        }

        parse_str($query, $parsed);

        return $parsed;
    }

    /**
     * Body of a POST: a JSON object, or a form-encoded body.
     *
     * @return array<string, mixed>
     */
    public static function body(Request $request): array
    {
        $content = (string) $request->getContent();

        if ($content === '') {
            return [];
        }

        // Big transaction ids must not turn into floats.
        $decoded = json_decode($content, true, 32, JSON_BIGINT_AS_STRING);

        if (is_array($decoded)) {
            return $decoded;
        }

        if (json_last_error() === JSON_ERROR_NONE) {
            return [];
        }

        parse_str($content, $parsed);

        return $parsed;
    }

    /**
     * Body when there is one, else the query string (gateways that notify by GET or POST).
     *
     * @return array<string, mixed>
     */
    public static function any(Request $request): array
    {
        return self::body($request) ?: self::query($request);
    }

    /**
     * Trimmed scalar as a string, null for anything else.
     */
    public static function string(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * A non-negative whole number given as int, numeric string or integral float.
     */
    public static function amount(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (is_float($value)) {
            return $value >= 0 && floor($value) === $value && $value < PHP_INT_MAX ? (int) $value : null;
        }

        if (is_string($value) && preg_match('/^\d{1,15}$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
