<?php

namespace App\Services\Catalog;

use App\Enums\NavGroup;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Product rails of the product page:
 *
 *  - related: active products of the same category first, then of the same
 *    root category (its other children), the current product excluded;
 *  - compatible: products linked through `product_compatibilities` in either
 *    direction (the batteries of a forklift, the forklifts of a battery).
 *
 * The page's query budget is tight, so the card data is not loaded with
 * Product::withCardData() relation by relation:
 *
 *  - both rails come out of ONE product query that also selects, per card,
 *    the primary image of each card (sub-select);
 *  - the cheapest rental plan is loaded only for cards that allow rental;
 *  - categories already in hand (the page's own category and root) are reused,
 *    the others come from a category map cached with the page-cache version;
 *  - the running flash-sale items of the cards AND of the page's product come
 *    in one query joined with their flash sale.
 *
 * The cards end up with exactly the relations withCardData() would give them
 * (`primaryImage`, `category.parent`, `activeFlashSaleItem.flashSale`,
 * `minRentalPlan`), so <x-product.card> never queries.
 */
class RelatedProducts
{
    public const RELATED_LIMIT = 8;

    public const COMPATIBLE_LIMIT = 8;

    /**
     * @param  'sale'|'rental'  $mode  rental: the related rail lists rentable products only
     * @return array{related: Collection<int, Product>, compatible: Collection<int, Product>}
     */
    public function for(Product $product, string $mode = 'sale'): array
    {
        $root = $product->rootCategory();
        $compatibleIds = $this->compatibleIds($product, $root);

        $cards = $this->query($product, $root, $mode, $compatibleIds)->get();

        $compatible = $cards->filter(static fn (Product $card): bool => in_array($card->getKey(), $compatibleIds, true))
            ->take(self::COMPATIBLE_LIMIT)
            ->values();
        $related = $cards->reject(static fn (Product $card): bool => in_array($card->getKey(), $compatibleIds, true))
            ->take(self::RELATED_LIMIT)
            ->values();

        $this->loadCardData(new Collection([...$compatible->all(), ...$related->all()]), $product);

        return ['related' => $related, 'compatible' => $compatible];
    }

    /**
     * Ids linked to the product in either direction. Only industrial products
     * (forklifts, batteries) use compatibility: the others skip the query.
     *
     * @return list<int>
     */
    public function compatibleIds(Product $product, ?Category $root = null): array
    {
        $root ??= $product->rootCategory();

        if ($root === null || $root->nav_group !== NavGroup::Industrial) {
            return [];
        }

        $id = (int) $product->getKey();

        return DB::table('product_compatibilities')
            ->where('product_id', $id)
            ->orWhere('compatible_product_id', $id)
            ->get(['product_id', 'compatible_product_id'])
            ->map(static fn (object $row): int => (int) $row->product_id === $id ? (int) $row->compatible_product_id : (int) $row->product_id)
            ->reject(static fn (int $other): bool => $other === $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $compatibleIds
     * @return Builder<Product>
     */
    private function query(Product $product, ?Category $root, string $mode, array $compatibleIds): Builder
    {
        $categoryId = (int) $product->category_id;
        $rootId = (int) ($root?->getKey() ?? $categoryId);

        $query = Product::query()
            ->select('products.*')
            ->active()
            ->whereKeyNot($product->getKey())
            // Only products whose page resolves: their root category is active.
            ->whereIn('products.category_id', $this->reachableCategoryIds())
            ->where(function (Builder $query) use ($rootId, $mode, $compatibleIds): void {
                $query->where(function (Builder $query) use ($rootId, $mode): void {
                    // The root and its children in a sub-select: no lookup query.
                    $query->where(static function (Builder $query) use ($rootId): void {
                        $query->where('products.category_id', $rootId)
                            ->orWhereIn('products.category_id', Category::query()->select('id')->where('parent_id', $rootId)->toBase());
                    });
                    $this->constrainMode($query, $mode);
                });

                if ($compatibleIds !== []) {
                    $query->orWhereIn('products.id', $compatibleIds);
                }
            });

        if ($compatibleIds !== []) {
            $placeholders = implode(', ', array_fill(0, count($compatibleIds), '?'));
            $query->orderByRaw("case when products.id in ({$placeholders}) then 0 else 1 end", $compatibleIds);
        }

        $query->orderByRaw('case when products.category_id = ? then 0 else 1 end', [$categoryId])
            ->orderByDesc('products.is_featured')
            ->orderByDesc('products.sold_count')
            ->orderBy('products.id')
            ->limit(self::RELATED_LIMIT + min(count($compatibleIds), self::COMPATIBLE_LIMIT));

        // Card image and cheapest rental plan as columns of the same query.
        $image = static fn (string $column) => ProductImage::query()
            ->select($column)
            ->whereColumn('product_images.product_id', 'products.id')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(1);

        return $query->addSelect([
            'card_image_id' => $image('id'),
            'card_image_path' => $image('path'),
        ]);
    }

    private function constrainMode(Builder $query, string $mode): void
    {
        if ($mode === 'rental') {
            $query->rentable();

            return;
        }

        $query->where(static function (Builder $query): void {
            $query->where('products.allows_sale', true)->orWhere(static function (Builder $query): void {
                $query->rentable();
            });
        });
    }

    /**
     * @param  Collection<int, Product>  $cards
     */
    private function loadCardData(Collection $cards, Product $current): void
    {
        $this->setPrimaryImages($cards);
        $this->setRentalPlans($cards);
        $this->setCategories($cards, $current);
        $this->loadFlashSaleItems(new Collection([$current, ...$cards->all()]));
    }

    /**
     * @param  Collection<int, Product>  $cards
     */
    private function setPrimaryImages(Collection $cards): void
    {
        foreach ($cards as $card) {
            $id = $card->getAttribute('card_image_id');
            $path = $card->getAttribute('card_image_path');

            $card->setRelation('primaryImage', $id === null ? null : (new ProductImage)->newFromBuilder([
                'id' => (int) $id,
                'product_id' => $card->getKey(),
                'path' => $path,
            ]));

            $this->forget($card, ['card_image_id', 'card_image_path']);
        }
    }

    /**
     * The cheapest plan only matters for products that allow rental; the
     * others get null without a query.
     *
     * @param  Collection<int, Product>  $cards
     */
    private function setRentalPlans(Collection $cards): void
    {
        $rentable = $cards->filter(static fn (Product $card): bool => (bool) $card->allows_rental);

        foreach ($cards as $card) {
            if (! $card->allows_rental) {
                $card->setRelation('minRentalPlan', null);
            }
        }

        if ($rentable->isNotEmpty()) {
            (new Collection($rentable->values()->all()))->load('minRentalPlan');
        }
    }

    /**
     * Categories (with their parent) of the cards; the page's own category
     * and root are reused, the others come from the cached category map.
     *
     * @param  Collection<int, Product>  $cards
     */
    private function setCategories(Collection $cards, Product $current): void
    {
        $current->loadMissing('category.parent');

        $known = [];

        foreach (array_filter([$current->category, $current->category?->parent]) as $category) {
            $known[$category->getKey()] = $category;
        }

        $missing = $cards->pluck('category_id')->unique()->reject(static fn ($id): bool => isset($known[$id]))->values()->all();

        if ($missing !== []) {
            $all = $this->categoryMap();

            foreach ($missing as $id) {
                $category = $all[$id] ?? null;

                if ($category === null) {
                    continue;
                }

                $known[$id] = $category;

                if ($category->parent_id !== null && ! isset($known[$category->parent_id]) && isset($all[$category->parent_id])) {
                    $known[$category->parent_id] = $all[$category->parent_id];
                }
            }
        }

        foreach ($known as $category) {
            if (! $category->relationLoaded('parent')) {
                $category->setRelation('parent', $category->parent_id === null ? null : ($known[$category->parent_id] ?? null));
            }
        }

        foreach ($cards as $card) {
            $card->setRelation('category', $known[$card->category_id] ?? null);
        }
    }

    /**
     * Categories whose products have a working page: the root is active
     * (the rule of the catch-all dispatcher).
     *
     * @return list<int>
     */
    private function reachableCategoryIds(): array
    {
        $map = $this->categoryMap();
        $ids = [];

        foreach ($map as $id => $category) {
            $root = $category->parent_id === null ? $category : ($map[$category->parent_id] ?? null);

            if ($root !== null && $root->is_active) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * Every category by id (a few dozen rows), cached as plain rows with the
     * page-cache version (a category change bumps it) and hydrated per call.
     *
     * @return array<int, Category>
     */
    private function categoryMap(): array
    {
        // Plain rows: the cache store does not unserialize objects (cache.serializable_classes).
        $load = static fn (): array => Category::query()->toBase()->get()->map(static fn (object $row): array => (array) $row)->all();

        try {
            $rows = Cache::remember('catalog:category-rows:'.PageCacheVersion::current(), now()->addHour(), $load);
        } catch (Throwable) {
            $rows = $load();
        }

        $map = [];

        foreach (is_array($rows) ? $rows : $load() as $row) {
            $category = (new Category)->newFromBuilder($row);
            $map[(int) $category->getKey()] = $category;
        }

        return $map;
    }

    /**
     * `activeFlashSaleItem.flashSale` for every product in one query: the
     * items are joined with their flash sale, which is rebuilt from the row.
     *
     * @param  Collection<int, Product>  $products
     */
    private function loadFlashSaleItems(Collection $products): void
    {
        $products = $products->reject(static fn (Product $product): bool => $product->relationLoaded('activeFlashSaleItem'));

        if ($products->isEmpty()) {
            return;
        }

        (new Collection($products->values()->all()))->load(['activeFlashSaleItem' => static function ($query): void {
            $query->join('flash_sales', 'flash_sales.id', '=', 'flash_sale_items.flash_sale_id')
                ->select('flash_sale_items.*')
                ->addSelect([
                    'flash_sales.name as fs_name',
                    'flash_sales.starts_at as fs_starts_at',
                    'flash_sales.ends_at as fs_ends_at',
                    'flash_sales.is_active as fs_is_active',
                ]);
        }]);

        foreach ($products as $product) {
            $item = $product->activeFlashSaleItem;

            if (! $item instanceof FlashSaleItem) {
                continue;
            }

            $item->setRelation('flashSale', (new FlashSale)->newFromBuilder([
                'id' => $item->flash_sale_id,
                'name' => $item->getAttribute('fs_name'),
                'starts_at' => $item->getAttribute('fs_starts_at'),
                'ends_at' => $item->getAttribute('fs_ends_at'),
                'is_active' => $item->getAttribute('fs_is_active'),
            ]));

            $this->forget($item, ['fs_name', 'fs_starts_at', 'fs_ends_at', 'fs_is_active']);
        }
    }

    /**
     * Drop helper columns so the models look like normally loaded ones.
     *
     * @param  list<string>  $keys
     */
    private function forget(Model $model, array $keys): void
    {
        $model->setRawAttributes(Arr::except($model->getAttributes(), $keys), true);
    }
}
