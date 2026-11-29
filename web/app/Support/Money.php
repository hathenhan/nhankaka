<?php

namespace App\Support;

/**
 * Formatting and parsing of VND amounts. Money is `int` đồng everywhere in the
 * application; nothing here uses floating point.
 */
final class Money
{
    private const THOUSAND = 1_000;

    private const MILLION = 1_000_000;

    private const BILLION = 1_000_000_000;

    /**
     * Unit words accepted by {@see self::parse()}, already lower-cased and unaccented.
     *
     * @var array<string, int>
     */
    private const UNITS = [
        'ty' => self::BILLION,
        'ti' => self::BILLION,
        'trieu' => self::MILLION,
        'tr' => self::MILLION,
        'nghin' => self::THOUSAND,
        'ngan' => self::THOUSAND,
        'k' => self::THOUSAND,
    ];

    /**
     * Full amount with dot thousands separators: 27990000 => "27.990.000đ".
     */
    public static function format(int $amount): string
    {
        return self::group($amount).'đ';
    }

    /**
     * Compact amount for cards and badges: "27,99 triệu", "1,2 tỷ"; amounts below
     * one million keep the full form ("499.000đ"). At most two decimals, rounded
     * half up, trailing zeros dropped.
     */
    public static function short(int $amount): string
    {
        $absolute = abs($amount);

        if ($absolute < self::MILLION) {
            return self::format($amount);
        }

        $sign = $amount < 0 ? '-' : '';

        // Hundredths of a million, rounded half up; 999.995 million and above reads as "tỷ".
        $hundredths = intdiv($absolute + 5_000, 10_000);

        if ($hundredths < 100_000) {
            return $sign.self::decimal($hundredths).' triệu';
        }

        return $sign.self::decimal(intdiv($absolute + 5_000_000, 10_000_000)).' tỷ';
    }

    /**
     * Read an amount typed or printed in the usual Vietnamese ways:
     * "27.990.000đ", "27,990,000 VND", "27990000", "27,99 triệu", "1,2 tỷ", "500k".
     *
     * A dot or comma followed by exactly three digits is a thousands separator;
     * otherwise it is the decimal mark. After a unit word ("triệu", "tỷ", "nghìn")
     * a single comma is always the decimal mark, as Vietnamese writes it. The
     * result is rounded half up to whole đồng. Text without any digit parses as 0.
     */
    public static function parse(string $value): int
    {
        $text = mb_strtolower(Vn::unaccent($value), 'UTF-8');

        if (preg_match('/(-)?\s*(\d[\d.,\s]*)\s*([a-z]+)?/u', $text, $matches) !== 1) {
            return 0;
        }

        $negative = ($matches[1] ?? '') === '-';
        $number = rtrim(preg_replace('/\s+/u', '', $matches[2]) ?? '', '.,');
        $multiplier = self::UNITS[$matches[3] ?? ''] ?? 1;

        [$integer, $fraction] = self::splitNumber($number, $multiplier > 1);

        $amount = (int) $integer * $multiplier;

        if ($fraction !== '') {
            // Nine decimals are more than enough for "tỷ" and keep the arithmetic in int range.
            $fraction = substr($fraction, 0, 9);
            $scale = 10 ** strlen($fraction);

            $amount += intdiv((int) $fraction * $multiplier * 2 + $scale, $scale * 2);
        }

        return $negative ? -$amount : $amount;
    }

    /**
     * @return array{string, string} integer digits, fraction digits
     */
    private static function splitNumber(string $number, bool $hasUnit): array
    {
        $lastDot = strrpos($number, '.');
        $lastComma = strrpos($number, ',');
        $decimalAt = null;

        if ($hasUnit && $lastComma !== false && substr_count($number, ',') === 1 && ($lastDot === false || $lastDot < $lastComma)) {
            $decimalAt = $lastComma;
        } else {
            $last = max($lastDot === false ? -1 : $lastDot, $lastComma === false ? -1 : $lastComma);

            if ($last >= 0 && strlen($number) - $last - 1 !== 3) {
                $decimalAt = $last;
            }
        }

        if ($decimalAt === null) {
            return [self::digits($number), ''];
        }

        return [self::digits(substr($number, 0, $decimalAt)), self::digits(substr($number, $decimalAt + 1))];
    }

    private static function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    /**
     * 2799 => "27,99"; 120 => "1,2"; 123450 => "1.234,5".
     */
    private static function decimal(int $hundredths): string
    {
        $fraction = rtrim(str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT), '0');

        return self::group(intdiv($hundredths, 100)).($fraction === '' ? '' : ','.$fraction);
    }

    private static function group(int $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
