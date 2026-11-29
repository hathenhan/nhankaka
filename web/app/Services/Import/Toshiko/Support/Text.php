<?php

namespace App\Services\Import\Toshiko\Support;

final class Text
{
    /** Collapses every whitespace run (including nbsp / zero-width characters) and trims. */
    public static function clean(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $value = str_replace(["\u{00A0}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}"], [' ', '', '', '', ''], $value);

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    public static function nullable(?string $value): ?string
    {
        $value = self::clean($value);

        return $value === '' ? null : $value;
    }

    /** "27.990.000đ" → 27990000; returns null when the text holds no amount. */
    public static function money(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return $digits === '' ? null : (int) $digits;
    }

    /** "-30%" → 30 */
    public static function percent(?string $value): ?int
    {
        if ($value === null || ! preg_match('/(\d{1,3})\s*%/', $value, $match)) {
            return null;
        }

        return (int) $match[1];
    }

    /** "Đã bán 11.450" → 11450, "Đã bán 11,5k" → 11500, "Đã bán 883" → 883 */
    public static function soldCount(?string $value): ?int
    {
        if ($value === null || ! preg_match('/(\d[\d.,]*)\s*(k|tr)?/iu', $value, $match)) {
            return null;
        }

        $suffix = mb_strtolower($match[2] ?? '');

        if ($suffix === '') {
            $digits = preg_replace('/\D+/', '', $match[1]) ?? '';

            return $digits === '' ? null : (int) $digits;
        }

        $number = (float) str_replace(',', '.', str_replace('.', '', $match[1]));

        return (int) round($number * ($suffix === 'k' ? 1_000 : 1_000_000));
    }

    /** "18/06/2025" → "2025-06-18" */
    public static function vnDate(?string $value): ?string
    {
        if ($value === null || ! preg_match('#(\d{1,2})/(\d{1,2})/(\d{4})#', $value, $match)) {
            return null;
        }

        if (! checkdate((int) $match[2], (int) $match[1], (int) $match[3])) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $match[3], $match[2], $match[1]);
    }

    /** First integer found in the text ("31 sản phẩm" → 31). */
    public static function firstInt(?string $value): ?int
    {
        if ($value === null || ! preg_match('/\d[\d.]*/', $value, $match)) {
            return null;
        }

        return (int) str_replace('.', '', $match[0]);
    }
}
