<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\FilterGroup;
use App\Models\FilterOption;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Options a listing can still be filtered on, with product counts. Counts are
 * taken on the unfiltered listing (every option of the category that has
 * products), so the sidebar stays stable while the visitor ticks boxes.
 *
 * Three queries: option counts (grouped), brand counts (grouped) and the price
 * column of the listing (for the price buckets).
 *
 * Result shape (plain arrays, ready for the view):
 *   groups: list<{code, name, options: list<{slug, name, count, selected}>}>
 *   brands: list<{slug, name, count, selected}>   (only when at least two brands are listed)
 *   prices: list<{key, label, count, selected}>    (only when at least two buckets hold products)
 */
final class FacetBuilder
{
    /**
     * Round price boundaries in VND the buckets snap to.
     */
    public const EDGES = [
        500_000, 1_000_000, 2_000_000, 3_000_000, 5_000_000, 7_000_000, 10_000_000, 15_000_000, 20_000_000,
        30_000_000, 40_000_000, 50_000_000, 70_000_000, 100_000_000, 150_000_000, 200_000_000, 300_000_000,
        500_000_000, 700_000_000, 1_000_000_000,
    ];

    public const MAX_BUCKETS = 6;

    /**
     * @param  Builder<Product>  $base  the unfiltered listing query (no order, no eager loads)
     * @param  Collection<int, FilterGroup>  $groups  with `options` loaded
     * @return array{groups: list<array<string, mixed>>, brands: list<array<string, mixed>>, prices: list<array<string, mixed>>}
     */
    public function build(Builder $base, Collection $groups, ListingFilters $filters, bool $withPrices = true, bool $withBrands = true): array
    {
        return [
            'groups' => $this->groups($base, $groups, $filters),
            'brands' => $withBrands ? $this->brands($base, $filters) : [],
            'prices' => $withPrices ? $this->prices($base, $filters) : [],
        ];
    }

    /**
     * @param  Builder<Product>  $base
     * @param  Collection<int, FilterGroup>  $groups
     * @return list<array<string, mixed>>
     */
    public function groups(Builder $base, Collection $groups, ListingFilters $filters): array
    {
        $usable = ListingFilters::usableGroups($groups);
        $optionIds = [];

        foreach ($usable as $group) {
            foreach ($group->options as $option) {
                $optionIds[] = (int) $option->getKey();
            }
        }

        if ($optionIds === []) {
            return [];
        }

        $counts = DB::table('filter_option_product')
            ->whereIn('filter_option_id', $optionIds)
            ->whereIn('product_id', $this->ids($base))
            ->groupBy('filter_option_id')
            ->selectRaw('filter_option_id, count(*) as aggregate')
            ->pluck('aggregate', 'filter_option_id')
            ->map(static fn ($count): int => (int) $count)
            ->all();

        $result = [];

        foreach ($usable as $code => $group) {
            $selected = $filters->options[$code] ?? [];

            $options = $group->options
                ->map(static fn (FilterOption $option): array => [
                    'slug' => $option->slug,
                    'name' => $option->name,
                    'count' => $counts[$option->getKey()] ?? 0,
                    'selected' => in_array($option->slug, $selected, true),
                ])
                ->filter(static fn (array $option): bool => $option['count'] > 0 || $option['selected'])
                ->values()
                ->all();

            if ($options !== []) {
                $result[] = ['code' => $code, 'name' => $group->name, 'options' => $options];
            }
        }

        return $result;
    }

    /**
     * @param  Builder<Product>  $base
     * @return list<array<string, mixed>>
     */
    public function brands(Builder $base, ListingFilters $filters): array
    {
        $counts = (clone $base)->toBase()
            ->reorder()
            ->whereNotNull('products.brand_id')
            ->groupBy('products.brand_id')
            ->selectRaw('products.brand_id as brand_id, count(*) as aggregate')
            ->pluck('aggregate', 'brand_id')
            ->all();

        if (count($counts) < 2) {
            return [];
        }

        return Brand::query()
            ->active()
            ->whereKey(array_keys($counts))
            ->ordered()
            ->get(['id', 'name', 'slug'])
            ->map(static fn (Brand $brand): array => [
                'slug' => $brand->slug,
                'name' => $brand->name,
                'count' => (int) $counts[$brand->getKey()],
                'selected' => in_array($brand->slug, $filters->brands, true),
            ])
            ->values()
            ->all();
    }

    /**
     * Price buckets around the quintiles of the listed prices, snapped to round
     * numbers; empty buckets are dropped. The selected range is kept even when it
     * is not one of the buckets (a hand-written URL).
     *
     * @param  Builder<Product>  $base
     * @return list<array<string, mixed>>
     */
    public function prices(Builder $base, ListingFilters $filters): array
    {
        $prices = (clone $base)->toBase()
            ->reorder()
            ->where('products.price_on_request', false)
            ->where('products.price', '>', 0)
            ->orderBy('products.price')
            ->pluck('products.price')
            ->map(static fn ($price): int => (int) $price)
            ->all();

        return self::buckets($prices, $filters->priceKey, $filters->price);
    }

    /**
     * @param  list<int>  $prices  sorted ascending
     * @param  array{0: int, 1: int|null}|null  $selectedRange
     * @return list<array{key: string, label: string, count: int, selected: bool}>
     */
    public static function buckets(array $prices, ?string $selectedKey = null, ?array $selectedRange = null): array
    {
        $buckets = [];
        $total = count($prices);

        if ($total >= 2 && $prices[0] !== $prices[$total - 1]) {
            $edges = [];

            for ($i = 1; $i < self::MAX_BUCKETS; $i++) {
                $edge = self::snap($prices[(int) floor($total * $i / self::MAX_BUCKETS)]);

                if ($edge > $prices[0] && $edge <= $prices[$total - 1]) {
                    $edges[] = $edge;
                }
            }

            $edges = array_values(array_unique($edges));
            sort($edges);
            $bounds = [0, ...$edges, null];

            for ($i = 0; $i < count($bounds) - 1; $i++) {
                [$min, $max] = [$bounds[$i], $bounds[$i + 1]];
                $count = count(array_filter($prices, static fn (int $price): bool => $price >= $min && ($max === null || $price < $max)));

                if ($count > 0) {
                    $key = ListingFilters::priceKey($min, $max);
                    $buckets[] = ['key' => $key, 'label' => self::label($min, $max), 'count' => $count, 'selected' => $key === $selectedKey];
                }
            }

            if (count($buckets) < 2) {
                $buckets = [];
            }
        }

        if ($selectedKey !== null && $selectedRange !== null && ! in_array($selectedKey, array_column($buckets, 'key'), true)) {
            [$min, $max] = $selectedRange;
            $count = count(array_filter($prices, static fn (int $price): bool => $price >= $min && ($max === null || $price < $max)));
            $buckets[] = ['key' => $selectedKey, 'label' => self::label($min, $max), 'count' => $count, 'selected' => true];
        }

        return $buckets;
    }

    /**
     * "Dưới 10 triệu", "10 triệu – 20 triệu", "Trên 50 triệu".
     */
    public static function label(int $min, ?int $max): string
    {
        if ($min <= 0 && $max !== null) {
            return 'Dưới '.self::money($max);
        }

        if ($max === null) {
            return 'Từ '.self::money($min);
        }

        return self::money($min).' – '.self::money($max);
    }

    private static function money(int $amount): string
    {
        return Money::short($amount);
    }

    /**
     * Nearest round edge (by ratio) to a price.
     */
    private static function snap(int $price): int
    {
        $best = self::EDGES[0];

        foreach (self::EDGES as $edge) {
            if (abs(log($edge / max(1, $price))) < abs(log($best / max(1, $price)))) {
                $best = $edge;
            }
        }

        return $best;
    }

    /**
     * Ids of the listing as a sub-select.
     *
     * @param  Builder<Product>  $base
     */
    private function ids(Builder $base): \Illuminate\Database\Query\Builder
    {
        return (clone $base)->toBase()->reorder()->select('products.id');
    }
}
