<?php

namespace Database\Seeders\Support;

use App\Support\Vn;

/**
 * Where a product of the live toshiko.vn site lives in the new category tree: keyword
 * rules on its name / slug. Pure functions, no database.
 */
final class ToshikoMapping
{
    /** @var array<string, string>|null child slug => root slug */
    private static ?array $parents = null;

    /**
     * Live-site sub-category slugs that were renamed in the new tree.
     */
    private const RENAMED = [
        'ghe-massage-gia-re' => 'ghe-massage-pho-thong',
    ];

    /**
     * @return array<string, string> child slug => root slug of the new tree
     */
    public static function parents(): array
    {
        if (self::$parents !== null) {
            return self::$parents;
        }

        $structure = require database_path('seeders/data/catalog/structure.php');
        $parents = [];

        foreach ($structure['children'] as $root => $children) {
            foreach ($children as $child) {
                $parents[$child['slug']] = $root;
            }
        }

        return self::$parents = $parents;
    }

    public static function rootOf(string $categorySlug): string
    {
        return self::parents()[$categorySlug] ?? $categorySlug;
    }

    /**
     * New URL of a category of the live site ("ghe-massage-gia-re" => "/ghe-massage/ghe-massage-pho-thong"),
     * null when the slug is not a category of the new tree.
     */
    public static function categoryPath(string $oldSlug): ?string
    {
        $slug = self::RENAMED[$oldSlug] ?? $oldSlug;
        $parent = self::parents()[$slug] ?? null;

        if ($parent !== null) {
            return '/'.$parent.'/'.$slug;
        }

        $roots = ['ghe-massage', 'may-chay-bo', 'xe-dap-tap', 'may-massage', 'phong-xong-hoi', 'thiet-bi-ho-tro', 'dung-cu-the-thao'];

        return in_array($slug, $roots, true) ? '/'.$slug : null;
    }

    /**
     * @param  array<string, mixed>  $product  one entry of products.json
     */
    public static function productPath(array $product): string
    {
        return '/'.self::rootOf(self::placement($product)['category']).'/'.$product['slug'];
    }

    /**
     * Own category plus extra listing categories of a snapshot product.
     *
     * @param  array<string, mixed>  $product
     * @return array{category: string, extra: list<string>}
     */
    public static function placement(array $product): array
    {
        $text = Vn::unaccent(mb_strtolower($product['name'].' '.$product['slug']));
        $text = str_replace('-', ' ', $text);
        $has = static fn (string ...$needles): bool => array_reduce(
            $needles,
            static fn (bool $carry, string $needle): bool => $carry || str_contains($text, $needle),
            false
        );

        $extra = [];

        foreach ((array) ($product['listed_in'] ?? []) as $listed) {
            $listed = self::RENAMED[$listed] ?? $listed;

            if (isset(self::parents()[$listed])) {
                $extra[] = $listed;
            }
        }

        if ($has('sauna', 'xong hoi')) {
            return ['category' => 'phong-xong-hoi', 'extra' => []];
        }

        if ($has('ghe nang ha')) {
            return ['category' => 'ghe-nang-ha-benh-nhan', 'extra' => []];
        }

        if ($has('xe lan')) {
            return ['category' => 'xe-lan-da-nang', 'extra' => []];
        }

        if ($has('huyet ap')) {
            return ['category' => 'thiet-bi-ho-tro', 'extra' => []];
        }

        if ($has('gap bung', 'co bung')) {
            return ['category' => 'dung-cu-the-thao', 'extra' => []];
        }

        if ($has('goi massage')) {
            return ['category' => 'goi-massage', 'extra' => []];
        }

        if ($has('dai massage')) {
            return ['category' => 'dai-massage', 'extra' => []];
        }

        if ($has('sung massage')) {
            return ['category' => 'sung-massage', 'extra' => []];
        }

        if ($has('massage mat')) {
            return ['category' => 'may-massage-mat', 'extra' => []];
        }

        if ($has('massage chan', 'bon ngam chan')) {
            return ['category' => 'may-massage-chan', 'extra' => []];
        }

        if ($has('massage co vai gay')) {
            return ['category' => 'may-massage-co-vai-gay', 'extra' => []];
        }

        if ($has('may massage', 'nang co mat', 'luoc dien')) {
            return ['category' => 'may-massage', 'extra' => []];
        }

        if (str_starts_with($text, 'ghe massage') || $product['category_slug'] === 'ghe-massage') {
            if ($has('noi dia nhat', 'nhat ban')) {
                $extra[] = 'ghe-massage-nhat-ban';
            }

            return ['category' => 'ghe-massage', 'extra' => array_values(array_unique($extra))];
        }

        if ($product['category_slug'] === 'may-chay-bo' || $has('may chay bo')) {
            if ($has('da nang')) {
                $extra[] = 'may-chay-bo-da-nang';
            }

            if ($has('don nang')) {
                $extra[] = 'may-chay-bo-don-nang';
            }

            if ($has('gap gon')) {
                $extra[] = 'may-chay-bo-gap-gon';
            }

            return ['category' => 'may-chay-bo', 'extra' => array_values(array_unique($extra))];
        }

        if ($product['category_slug'] === 'xe-dap-tap' || $has('xe dap')) {
            return ['category' => 'xe-dap-tap', 'extra' => []];
        }

        return ['category' => 'thiet-bi-ho-tro', 'extra' => []];
    }
}
