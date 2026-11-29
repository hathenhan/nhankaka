<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Vietnamese text and phone-number helpers shared by every module.
 */
final class Vn
{
    /**
     * Base letter => every precomposed Vietnamese variant of it.
     */
    private const ACCENTS = [
        'a' => 'àáảãạăằắẳẵặâầấẩẫậ',
        'A' => 'ÀÁẢÃẠĂẰẮẲẴẶÂẦẤẨẪẬ',
        'd' => 'đ',
        'D' => 'Đ',
        'e' => 'èéẻẽẹêềếểễệ',
        'E' => 'ÈÉẺẼẸÊỀẾỂỄỆ',
        'i' => 'ìíỉĩị',
        'I' => 'ÌÍỈĨỊ',
        'o' => 'òóỏõọôồốổỗộơờớởỡợ',
        'O' => 'ÒÓỎÕỌÔỒỐỔỖỘƠỜỚỞỠỢ',
        'u' => 'ùúủũụưừứửữự',
        'U' => 'ÙÚỦŨỤƯỪỨỬỮỰ',
        'y' => 'ỳýỷỹỵ',
        'Y' => 'ỲÝỶỸỴ',
    ];

    /**
     * Mobile prefixes in use after the 2018 renumbering (03x, 05x, 07x, 08x, 09x).
     */
    private const PHONE_PATTERN = '/^(?:0[35789]\d{8}|02\d{8,9})$/';

    /** @var array<string, string>|null */
    private static ?array $translation = null;

    /**
     * Normalise a Vietnamese phone number to the national `0xxxxxxxxx` form.
     *
     * Spaces, dots, dashes and parentheses are removed and a `+84` / `84` / `0084`
     * country prefix becomes `0`. Other characters are kept, so garbage input still
     * fails {@see self::isValidPhone()}. Returns null when nothing is left.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $phone = preg_replace('/[\s.\-()\x{00A0}\x{2000}-\x{200B}\x{202F}]+/u', '', $phone) ?? '';

        if ($phone === '') {
            return null;
        }

        if (str_starts_with($phone, '+84')) {
            $phone = substr($phone, 3);
        } elseif (str_starts_with($phone, '0084')) {
            $phone = substr($phone, 4);
        } elseif (str_starts_with($phone, '84') && strlen($phone) >= 11) {
            $phone = substr($phone, 2);
        } else {
            return $phone;
        }

        if ($phone === '') {
            return null;
        }

        // "+84 (0) 981 580 000" keeps its trunk zero; "+84 981 580 000" needs one.
        return str_starts_with($phone, '0') ? $phone : '0'.$phone;
    }

    /**
     * Whether the value is a Vietnamese mobile (10 digits, 03/05/07/08/09) or
     * landline (02 + 8–9 digits) number. Accepts any format normalizePhone() understands.
     */
    public static function isValidPhone(?string $phone): bool
    {
        $phone = self::normalizePhone($phone);

        return $phone !== null && preg_match(self::PHONE_PATTERN, $phone) === 1;
    }

    /**
     * Strip Vietnamese diacritics (precomposed and decomposed forms, đ/Đ included).
     */
    public static function unaccent(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $value = strtr($value, self::translation());

        // Decomposed input (NFD): the base letters are plain ASCII followed by combining marks.
        return preg_replace('/[\x{0300}-\x{036F}]+/u', '', $value) ?? $value;
    }

    /**
     * URL slug that is safe for Vietnamese text: "Ghế massage Đà Nẵng" => "ghe-massage-da-nang".
     */
    public static function slug(string $value): string
    {
        return Str::slug(self::unaccent($value));
    }

    /**
     * Build the normalised haystack / needle used for accent-insensitive search:
     * lower-cased, unaccented, whitespace collapsed. Empty parts are skipped.
     */
    public static function searchText(?string ...$parts): string
    {
        $text = implode(' ', array_filter($parts, static fn (?string $part): bool => $part !== null && $part !== ''));

        $text = mb_strtolower(self::unaccent($text), 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * @return array<string, string>
     */
    private static function translation(): array
    {
        if (self::$translation !== null) {
            return self::$translation;
        }

        $map = [];

        foreach (self::ACCENTS as $base => $variants) {
            foreach (mb_str_split($variants, 1, 'UTF-8') as $variant) {
                $map[$variant] = $base;
            }
        }

        return self::$translation = $map;
    }
}
