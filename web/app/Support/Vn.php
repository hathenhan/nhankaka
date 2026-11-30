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
     * A phone number grouped for reading: mobile "0981580000" => "0981 580 000", landline
     * "02838123456" => "028 3812 3456", hotline "1900123456" => "1900 123 456". Anything that is
     * not a recognised Vietnamese number is returned trimmed and unchanged.
     */
    public static function formatPhone(?string $phone): string
    {
        $raw = trim((string) $phone);
        $digits = self::normalizePhone($raw);

        if ($digits === null || preg_match('/^\d+$/', $digits) !== 1) {
            return $raw;
        }

        return match (true) {
            preg_match('/^(1[89]00)(\d{3})(\d{3})$/', $digits, $m) === 1 => "{$m[1]} {$m[2]} {$m[3]}",
            preg_match('/^(1[89]00)(\d{4})$/', $digits, $m) === 1 => "{$m[1]} {$m[2]}",
            preg_match('/^(02\d)(\d{4})(\d{4})$/', $digits, $m) === 1 => "{$m[1]} {$m[2]} {$m[3]}",
            preg_match('/^(0[35789]\d{2})(\d{3})(\d{3})$/', $digits, $m) === 1 => "{$m[1]} {$m[2]} {$m[3]}",
            default => $raw,
        };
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
     * A name used inside a sentence ("Cho thuê {name}"): the capital of a common noun is lowered
     * ("Xe nâng điện 1,5 tấn" => "xe nâng điện 1,5 tấn"), while a proper name, an acronym or a
     * model code keeps its case ("Toshiko T21", "LED", "FLT-ST10").
     *
     * @param  list<string>  $properNames  first words that are proper names (brands)
     */
    public static function inSentence(string $name, array $properNames = ['Toshiko', 'Kagawa']): string
    {
        $name = trim($name);
        $first = (string) strtok($name, " \t");

        if ($first === '' || in_array(mb_strtolower($first), array_map('mb_strtolower', $properNames), true)) {
            return $name;
        }

        // Only "Xxxx": one capital followed by lower-case letters (no digits, no other capitals).
        if (preg_match('/^\p{Lu}\p{Ll}+$/u', $first) !== 1) {
            return $name;
        }

        return mb_strtolower(mb_substr($name, 0, 1)).mb_substr($name, 1);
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
