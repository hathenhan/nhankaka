<?php

namespace App\Support;

use App\Enums\Region;

/**
 * The 34 provinces / cities of Vietnam after the 2025 merger, read from
 * config/vn_provinces.php. Codes are our own slugs ("ha-noi", "ho-chi-minh")
 * and are what `province_code` columns store.
 */
final class Provinces
{
    /**
     * Every province in display order, keyed by code.
     *
     * @return array<string, array{name: string, region: string}>
     */
    public static function all(): array
    {
        return config('vn_provinces.provinces', []);
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function exists(?string $code): bool
    {
        return $code !== null && $code !== '' && isset(self::all()[$code]);
    }

    public static function name(?string $code): ?string
    {
        return $code === null ? null : (self::all()[$code]['name'] ?? null);
    }

    public static function region(?string $code): ?Region
    {
        $region = $code === null ? null : (self::all()[$code]['region'] ?? null);

        return $region === null ? null : Region::tryFrom($region);
    }

    /**
     * code => name, in display order, for selects and `Rule::in(array_keys(...))`.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_map(static fn (array $province): string => $province['name'], self::all());
    }

    /**
     * Region value => (code => name), regions in north / central / south order.
     *
     * @return array<string, array<string, string>>
     */
    public static function byRegion(): array
    {
        $grouped = [];

        foreach (Region::cases() as $region) {
            $grouped[$region->value] = [];
        }

        foreach (self::all() as $code => $province) {
            $grouped[$province['region']][$code] = $province['name'];
        }

        return $grouped;
    }

    /**
     * Region label => (code => name): the shape of an <optgroup> select.
     *
     * @return array<string, array<string, string>>
     */
    public static function groupedOptions(): array
    {
        $grouped = [];

        foreach (self::byRegion() as $region => $provinces) {
            $grouped[Region::from($region)->label()] = $provinces;
        }

        return $grouped;
    }

    /**
     * Map the name of one of the 63 pre-merger provinces / cities (or of a current
     * one) to the current code: "Tỉnh Bắc Giang" => "bac-ninh", "TP.HCM" =>
     * "ho-chi-minh", "ba ria - vung tau" => "ho-chi-minh". Accents, case,
     * punctuation and the prefixes "Tỉnh" / "Thành phố" / "TP." do not matter.
     * Returns null for a name that is not a province.
     */
    public static function fromLegacyName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        // Punctuation separates words ("TP.Hà Nội", "Bà Rịa–Vũng Tàu") before slugging.
        $slug = Vn::slug(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? $name);

        if ($slug === '') {
            return null;
        }

        $candidates = [$slug];

        // "tp" may be glued to the name ("TPHCM" is an alias, "tp-ho-chi-minh" is not).
        $stripped = preg_replace('/^(?:tinh|thanh-pho|tp)-/', '', $slug) ?? $slug;

        if ($stripped !== $slug && $stripped !== '') {
            $candidates[] = $stripped;
        }

        foreach ($candidates as $candidate) {
            $code = self::lookup($candidate);

            if ($code !== null) {
                return $code;
            }
        }

        return null;
    }

    private static function lookup(string $slug): ?string
    {
        $legacy = config('vn_provinces.legacy', []);
        $aliases = config('vn_provinces.aliases', []);

        // Spaces are often dropped in imports ("Hanoi", "Daklak", "BacGiang").
        $compact = str_replace('-', '', $slug);

        foreach ([$legacy, $aliases] as $map) {
            if (isset($map[$slug])) {
                return $map[$slug];
            }
        }

        foreach ([$legacy, $aliases] as $map) {
            foreach ($map as $key => $code) {
                if (str_replace('-', '', (string) $key) === $compact) {
                    return $code;
                }
            }
        }

        return self::exists($slug) ? $slug : null;
    }
}
