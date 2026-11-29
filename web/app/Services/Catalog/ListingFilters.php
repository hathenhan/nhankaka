<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The filters, sort order and page of one listing request, validated against
 * what exists (unknown groups, option slugs, brands and sort values are dropped).
 *
 * Query-string contract (docs/ARCHITECTURE.md §3, catalog module):
 *
 *   ?{group code}=slug1,slug2    options of a filter group (OR within a group, AND across groups)
 *   ?gia=10-20                   price range in million VND: "min-max", "-max" or "min-" (min inclusive, max exclusive)
 *   ?thuong-hieu=toshiko,kagawa  brands
 *   ?sort=gia-tang               see self::SORTS / self::RENTAL_SORTS
 *   ?page=N
 *
 * Arrays (`con-lan[]=4d&con-lan[]=5d`, what a form posts without JavaScript) are
 * accepted too; {@see self::query()} always gives the canonical comma form.
 */
final class ListingFilters
{
    public const PRICE_KEY = 'gia';

    public const BRAND_KEY = 'thuong-hieu';

    public const SORT_KEY = 'sort';

    public const SORT_FEATURED = 'noi-bat';

    public const SORT_PRICE_ASC = 'gia-tang';

    public const SORT_PRICE_DESC = 'gia-giam';

    public const SORT_DISCOUNT = 'khuyen-mai';

    public const SORT_BEST_SELLING = 'ban-chay';

    public const SORT_NEWEST = 'moi-nhat';

    public const SORT_RENT_ASC = 'gia-thue';

    /**
     * Sale listings: value => label (first = default).
     */
    public const SORTS = [
        self::SORT_FEATURED => 'Nổi bật',
        self::SORT_PRICE_ASC => 'Giá thấp đến cao',
        self::SORT_PRICE_DESC => 'Giá cao đến thấp',
        self::SORT_DISCOUNT => 'Khuyến mãi nhiều',
        self::SORT_BEST_SELLING => 'Bán chạy',
        self::SORT_NEWEST => 'Mới nhất',
    ];

    /**
     * Rental landings: value => label (first = default).
     */
    public const RENTAL_SORTS = [
        self::SORT_RENT_ASC => 'Giá thuê thấp nhất',
        self::SORT_FEATURED => 'Nổi bật',
        self::SORT_NEWEST => 'Mới nhất',
    ];

    /**
     * Query keys that can never be a filter group code.
     */
    private const RESERVED_KEYS = [self::PRICE_KEY, self::BRAND_KEY, self::SORT_KEY, 'page', 'q'];

    /**
     * @param  array<string, list<string>>  $options  group code => selected option slugs
     * @param  array<string, list<int>>  $optionIds  group code => selected option ids
     * @param  array{0: int, 1: int|null}|null  $price  [min VND inclusive, max VND exclusive|null]
     * @param  list<string>  $brands  brand slugs
     * @param  list<int>  $brandIds
     */
    public function __construct(
        public readonly array $options = [],
        public readonly array $optionIds = [],
        public readonly ?array $price = null,
        public readonly ?string $priceKey = null,
        public readonly array $brands = [],
        public readonly array $brandIds = [],
        public readonly string $sort = self::SORT_FEATURED,
        public readonly string $defaultSort = self::SORT_FEATURED,
        public readonly int $page = 1,
    ) {}

    /**
     * @param  Collection<int, FilterGroup>  $groups  active groups with `options` loaded
     * @param  Collection<int, Brand>|null  $brands  brands that may be filtered on
     * @param  array<string, string>  $sorts  allowed sort values (first = default)
     */
    public static function fromRequest(Request $request, Collection $groups, ?Collection $brands = null, array $sorts = self::SORTS): self
    {
        $options = [];
        $optionIds = [];

        foreach (self::usableGroups($groups) as $code => $group) {
            $wanted = self::values($request->query($code));

            if ($wanted === []) {
                continue;
            }

            $selected = $group->options
                ->filter(static fn (FilterOption $option): bool => in_array($option->slug, $wanted, true))
                ->values();

            if ($selected->isNotEmpty()) {
                $options[$code] = $selected->pluck('slug')->all();
                $optionIds[$code] = $selected->map(static fn (FilterOption $option): int => (int) $option->getKey())->all();
            }
        }

        $brandSlugs = [];
        $brandIds = [];

        if ($brands !== null) {
            $wanted = self::values($request->query(self::BRAND_KEY));
            $selected = $brands->filter(static fn (Brand $brand): bool => in_array($brand->slug, $wanted, true))->values();
            $brandSlugs = $selected->pluck('slug')->all();
            $brandIds = $selected->map(static fn (Brand $brand): int => (int) $brand->getKey())->all();
        }

        [$price, $priceKey] = self::parsePrice($request->query(self::PRICE_KEY));

        $default = (string) array_key_first($sorts);
        $sort = $request->query(self::SORT_KEY);
        $sort = is_string($sort) && array_key_exists(trim($sort), $sorts) ? trim($sort) : $default;

        $page = $request->query('page');
        $page = is_string($page) && preg_match('/^\d{1,6}$/', $page) === 1 ? max(1, (int) $page) : 1;

        return new self($options, $optionIds, $price, $priceKey, $brandSlugs, $brandIds, $sort, $default, $page);
    }

    /**
     * Groups whose code can be used as a query key, keyed by code (first group wins on a clash).
     *
     * @param  Collection<int, FilterGroup>  $groups
     * @return array<string, FilterGroup>
     */
    public static function usableGroups(Collection $groups): array
    {
        $usable = [];

        foreach ($groups as $group) {
            $code = (string) $group->code;

            if ($code === '' || in_array($code, self::RESERVED_KEYS, true) || isset($usable[$code])) {
                continue;
            }

            $usable[$code] = $group;
        }

        return $usable;
    }

    /**
     * Every query key that filters a listing with these groups (for ListingSeo).
     *
     * @param  Collection<int, FilterGroup>  $groups
     * @return list<string>
     */
    public static function filterKeys(Collection $groups): array
    {
        return [...array_keys(self::usableGroups($groups)), self::PRICE_KEY, self::BRAND_KEY];
    }

    /**
     * "10-20" → [[10_000_000, 20_000_000], "10-20"]; "50-" → [[50_000_000, null], "50-"].
     *
     * @return array{0: array{0: int, 1: int|null}|null, 1: string|null}
     */
    public static function parsePrice(mixed $value): array
    {
        if (! is_string($value) || preg_match('/^\s*(\d{1,5}(?:[.,]\d{1,2})?)?\s*-\s*(\d{1,5}(?:[.,]\d{1,2})?)?\s*$/', $value, $match) !== 1) {
            return [null, null];
        }

        $min = isset($match[1]) && $match[1] !== '' ? (float) str_replace(',', '.', $match[1]) : null;
        $max = isset($match[2]) && $match[2] !== '' ? (float) str_replace(',', '.', $match[2]) : null;

        if ($min === null && $max === null) {
            return [null, null];
        }

        $min ??= 0.0;

        if ($max !== null && $max <= $min) {
            if ($max === $min) {
                return [null, null];
            }

            [$min, $max] = [$max, $min];
        }

        $range = [(int) round($min * 1_000_000), $max === null ? null : (int) round($max * 1_000_000)];

        return [$range, self::priceKey($range[0], $range[1])];
    }

    /**
     * 10_000_000, 20_000_000 → "10-20"; 500_000, null → "0.5-".
     */
    public static function priceKey(int $min, ?int $max): string
    {
        return self::millions($min).'-'.($max === null ? '' : self::millions($max));
    }

    private static function millions(int $amount): string
    {
        $value = rtrim(rtrim(number_format($amount / 1_000_000, 2, '.', ''), '0'), '.');

        return $value === '' ? '0' : $value;
    }

    public function isFiltered(): bool
    {
        return $this->options !== [] || $this->price !== null || $this->brands !== [];
    }

    public function isDefaultSort(): bool
    {
        return $this->sort === $this->defaultSort;
    }

    public function activeCount(): int
    {
        return array_sum(array_map('count', $this->options)) + count($this->brands) + ($this->price === null ? 0 : 1);
    }

    /**
     * Canonical query parameters of this state (filters, then sort when not the default).
     * `$without` drops one value ([key, value]) or a whole key ([key, null]).
     *
     * @param  array{0: string, 1: string|null}|null  $without
     * @return array<string, string>
     */
    public function query(?array $without = null, bool $withSort = true): array
    {
        $query = [];

        foreach ($this->options as $code => $slugs) {
            $slugs = $this->drop($code, $slugs, $without);

            if ($slugs !== []) {
                $query[$code] = implode(',', $slugs);
            }
        }

        if ($this->priceKey !== null && ($without === null || $without[0] !== self::PRICE_KEY)) {
            $query[self::PRICE_KEY] = $this->priceKey;
        }

        $brands = $this->drop(self::BRAND_KEY, $this->brands, $without);

        if ($brands !== []) {
            $query[self::BRAND_KEY] = implode(',', $brands);
        }

        if ($withSort && ! $this->isDefaultSort() && ($without === null || $without[0] !== self::SORT_KEY)) {
            $query[self::SORT_KEY] = $this->sort;
        }

        return $query;
    }

    /**
     * URL of this listing with one value (or key) removed, back on page 1.
     *
     * @param  array{0: string, 1: string|null}|null  $without
     */
    public function url(string $baseUrl, ?array $without = null, bool $withSort = true): string
    {
        $query = http_build_query($this->query($without, $withSort), '', '&', PHP_QUERY_RFC3986);

        // Commas are legal in a query string and keep the URL readable.
        return $query === '' ? $baseUrl : $baseUrl.'?'.str_replace('%2C', ',', $query);
    }

    /**
     * @param  list<string>  $values
     * @param  array{0: string, 1: string|null}|null  $without
     * @return list<string>
     */
    private function drop(string $key, array $values, ?array $without): array
    {
        if ($without === null || $without[0] !== $key) {
            return $values;
        }

        if ($without[1] === null) {
            return [];
        }

        return array_values(array_filter($values, static fn (string $value): bool => $value !== $without[1]));
    }

    /**
     * "a,b" | ["a", "b,c"] → ["a", "b", "c"] (lower-case, trimmed, unique, at most 30).
     *
     * @return list<string>
     */
    private static function values(mixed $raw): array
    {
        $parts = [];

        foreach (is_array($raw) ? $raw : [$raw] as $item) {
            if (! is_string($item)) {
                continue;
            }

            foreach (explode(',', mb_substr($item, 0, 500)) as $part) {
                $part = mb_strtolower(trim($part));

                if ($part !== '' && preg_match('/^[a-z0-9-]{1,80}$/', $part) === 1) {
                    $parts[] = $part;
                }
            }
        }

        return array_slice(array_values(array_unique($parts)), 0, 30);
    }
}
