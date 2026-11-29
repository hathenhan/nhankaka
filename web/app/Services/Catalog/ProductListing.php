<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Product queries of the storefront listings (category, rental landing, search):
 * one paginated query, filtered with sub-selects on the indexed columns, and the
 * card data eager-loaded in a constant number of queries.
 */
final class ProductListing
{
    public const PER_PAGE = 24;

    public const MODE_SALE = 'sale';

    public const MODE_RENTAL = 'rental';

    /**
     * Active products listed in a category (own category, its children, extra
     * categories); rental mode keeps only rentable ones.
     *
     * @return Builder<Product>
     */
    public function forCategory(Category $category, string $mode = self::MODE_SALE): Builder
    {
        $query = Product::query()->active()->inCategory($category);

        if ($mode === self::MODE_RENTAL) {
            $query->rentable();
        }

        return $query;
    }

    /**
     * Active products matching a search term (accent-insensitive).
     *
     * @return Builder<Product>
     */
    public function forSearch(string $term): Builder
    {
        return Product::query()->active()->search($term);
    }

    /**
     * Apply the option, price and brand filters.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function filter(Builder $query, ListingFilters $filters): Builder
    {
        $productKey = $query->qualifyColumn('id');

        // One sub-select per group: options of a group are OR-ed, groups AND-ed.
        foreach ($filters->optionIds as $ids) {
            $query->whereExists(static function (QueryBuilder $sub) use ($ids, $productKey): void {
                $sub->selectRaw('1')
                    ->from('filter_option_product')
                    ->whereColumn('filter_option_product.product_id', $productKey)
                    ->whereIn('filter_option_product.filter_option_id', $ids);
            });
        }

        if ($filters->price !== null) {
            [$min, $max] = $filters->price;
            $price = $query->qualifyColumn('price');

            $query->where($query->qualifyColumn('price_on_request'), false)
                ->where($price, '>', 0)
                ->where($price, '>=', $min);

            if ($max !== null) {
                $query->where($price, '<', $max);
            }
        }

        if ($filters->brandIds !== []) {
            $query->whereIn($query->qualifyColumn('brand_id'), $filters->brandIds);
        }

        return $query;
    }

    /**
     * Order a listing. Flash-sale prices are ignored by the price orders (the
     * indexed `price` column decides); price-on-request products come last.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function sort(Builder $query, string $sort): Builder
    {
        $t = static fn (string $column): string => $query->qualifyColumn($column);

        match ($sort) {
            ListingFilters::SORT_PRICE_ASC => $query->orderBy($t('price_on_request'))->orderBy($t('price')),
            ListingFilters::SORT_PRICE_DESC => $query->orderBy($t('price_on_request'))->orderByDesc($t('price')),
            ListingFilters::SORT_DISCOUNT => $query->orderByRaw($this->discountExpression($query).' desc')->orderByDesc($t('sold_count')),
            ListingFilters::SORT_BEST_SELLING => $query->orderByDesc($t('sold_count')),
            ListingFilters::SORT_NEWEST => $query->orderByRaw('coalesce('.$this->wrap($query, 'published_at').', '.$this->wrap($query, 'created_at').') desc'),
            ListingFilters::SORT_RENT_ASC => $query->orderBy($this->cheapestPlan($query)),
            default => $query->orderByDesc($t('is_featured'))->orderByDesc($t('sold_count')),
        };

        // A stable tie-breaker keeps pages from overlapping.
        return $query->orderByDesc($t('id'));
    }

    /**
     * Run the listing query for one page, with the card data.
     *
     * @param  Builder<Product>  $query
     * @param  array<string, string>  $appends  query parameters every page link keeps
     */
    public function paginate(Builder $query, int $page, string $path, array $appends = [], int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return $query
            ->withCardData()
            ->paginate($perPage, ['*'], 'page', $page)
            ->withPath($path)
            ->appends($appends);
    }

    /**
     * Load the card relations on products fetched without withCardData()
     * (one query per relation for the whole collection).
     *
     * @param  EloquentCollection<int, Product>  $products
     * @return EloquentCollection<int, Product>
     */
    public static function loadCardData(EloquentCollection $products): EloquentCollection
    {
        if ($products->isEmpty()) {
            return $products;
        }

        return $products->load(Product::query()->withCardData()->getEagerLoads());
    }

    /**
     * Up to `$limit` hot-sale products of a category, best sellers first.
     *
     * @return EloquentCollection<int, Product>
     */
    public function hotSale(Category $category, int $limit = 4): EloquentCollection
    {
        return Product::query()
            ->active()
            ->inCategory($category)
            ->hotSale()
            ->orderByDesc('sold_count')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Correlated sub-select: lowest active plan price of the product.
     *
     * @param  Builder<Product>  $query
     */
    private function cheapestPlan(Builder $query): QueryBuilder
    {
        return $query->getQuery()->newQuery()
            ->from('rental_plans')
            ->selectRaw('min(rental_plans.price_per_unit)')
            ->whereColumn('rental_plans.product_id', $query->qualifyColumn('id'))
            ->where('rental_plans.is_active', true);
    }

    /**
     * Whole discount percent from list price and price (0 without a list price).
     *
     * @param  Builder<Product>  $query
     */
    private function discountExpression(Builder $query): string
    {
        $price = $this->wrap($query, 'price');
        $list = $this->wrap($query, 'list_price');

        return "(case when {$list} > {$price} and {$price} > 0 then ({$list} - {$price}) * 100 / {$list} else 0 end)";
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function wrap(Builder $query, string $column): string
    {
        return $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));
    }
}
