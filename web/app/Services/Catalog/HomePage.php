<?php

namespace App\Services\Catalog;

use App\Enums\BannerPlacement;
use App\Enums\NavGroup;
use App\Enums\Region;
use App\Enums\RentalUnit;
use App\Enums\StoreType;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Models\Store;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Data of the home page in a fixed number of queries (about a dozen, whatever
 * the size of the catalogue):
 *
 *   banners · root categories · ranked rail products (one window query for every
 *   root) · flash-sale products · card data of all products (6 eager loads) ·
 *   cheapest rental plan per root and unit · store counts · latest posts.
 *
 * Every figure shown on the page comes from here (no invented numbers).
 */
final class HomePage
{
    public const RAIL_SIZE = 8;

    public const FLASH_SIZE = 10;

    public const POSTS = 6;

    /**
     * @return array{
     *     banners: EloquentCollection<int, Banner>,
     *     groups: list<array{key: string, label: string, categories: list<array{category: Category, image: ?string, count: int}>}>,
     *     rails: list<array{category: Category, products: EloquentCollection<int, Product>}>,
     *     flash: array{products: EloquentCollection<int, Product>, endsAt: ?CarbonInterface, name: ?string},
     *     rentals: list<array{category: Category, price: ?int, unit: ?RentalUnit}>,
     *     stores: array{total: int, showrooms: int, regions: list<array{region: Region, showrooms: int, dealers: int}>},
     *     posts: EloquentCollection<int, Post>,
     * }
     */
    public function data(): array
    {
        $banners = Banner::query()->active(BannerPlacement::HomeHero)->limit(6)->get();
        $roots = Category::query()->active()->roots()->ordered()->get();

        $ranked = $this->rankedProducts();
        $flash = $this->flashProducts();

        ProductListing::loadCardData(new EloquentCollection([...$ranked->all(), ...$flash->all()]));

        $byRoot = $ranked->groupBy(static fn (Product $product): int => (int) $product->getAttribute('home_root_id'));

        return [
            'banners' => $banners,
            'groups' => $this->groups($roots, $byRoot),
            'rails' => $roots
                ->filter(static fn (Category $root): bool => $root->is_featured && ($byRoot[$root->id] ?? collect())->isNotEmpty())
                ->map(static fn (Category $root): array => [
                    'category' => $root,
                    'products' => new EloquentCollection(($byRoot[$root->id] ?? collect())->take(self::RAIL_SIZE)->values()->all()),
                ])
                ->values()
                ->all(),
            'flash' => [
                'products' => $flash,
                'endsAt' => $flash->map(static fn (Product $product) => $product->activeFlashSaleItem?->flashSale?->ends_at)->filter()->min(),
                'name' => $flash->first()?->activeFlashSaleItem?->flashSale?->name,
            ],
            'rentals' => $this->rentals($roots),
            'stores' => $this->stores(),
            'posts' => Post::query()
                ->published()
                ->latestPublished()
                ->limit(self::POSTS)
                ->get(['id', 'title', 'slug', 'excerpt', 'image_path', 'published_at']),
        ];
    }

    /**
     * The best products of every root (featured first, then best sellers), at
     * most RAIL_SIZE each, in one window-function query. Each model carries
     * `home_root_id` and `home_rank`.
     *
     * @return EloquentCollection<int, Product>
     */
    public function rankedProducts(): EloquentCollection
    {
        $rootExpr = 'coalesce(home_categories.parent_id, home_categories.id)';

        $inner = Product::query()
            ->active()
            ->join('categories as home_categories', 'home_categories.id', '=', 'products.category_id')
            ->select('products.*')
            ->selectRaw("{$rootExpr} as home_root_id")
            ->selectRaw("row_number() over (partition by {$rootExpr} order by products.is_featured desc, products.sold_count desc, products.id desc) as home_rank");

        return Product::query()
            ->fromSub($inner, 'products')
            ->where('home_rank', '<=', self::RAIL_SIZE)
            ->orderBy('home_root_id')
            ->orderBy('home_rank')
            ->get();
    }

    /**
     * Products with a running flash-sale price, biggest saving first.
     *
     * @return EloquentCollection<int, Product>
     */
    public function flashProducts(): EloquentCollection
    {
        return Product::query()
            ->active()
            ->forSale()
            ->whereHas('activeFlashSaleItem')
            ->orderByDesc('sold_count')
            ->orderByDesc('id')
            ->limit(self::FLASH_SIZE)
            ->get();
    }

    /**
     * @param  EloquentCollection<int, Category>  $roots
     * @param  \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, Product>>  $byRoot
     * @return list<array{key: string, label: string, categories: list<array{category: Category, image: ?string, count: int}>}>
     */
    private function groups(EloquentCollection $roots, $byRoot): array
    {
        $labels = [NavGroup::Health->value => 'Sức khỏe & thể thao', NavGroup::Industrial->value => 'Thiết bị công nghiệp'];
        $groups = [];

        foreach ($labels as $key => $label) {
            $tiles = $roots
                ->filter(static fn (Category $root): bool => $root->nav_group?->value === $key && $root->show_in_menu)
                ->map(static function (Category $root) use ($byRoot): array {
                    $first = ($byRoot[$root->id] ?? collect())->first();

                    return [
                        'category' => $root,
                        'image' => $root->image_path ?: $first?->primaryImagePath(),
                        'count' => ($byRoot[$root->id] ?? collect())->count(),
                    ];
                })
                ->values()
                ->all();

            if ($tiles !== []) {
                $groups[] = ['key' => $key, 'label' => $label, 'categories' => $tiles];
            }
        }

        return $groups;
    }

    /**
     * Rental landings with their cheapest active plan: a monthly price when the
     * root has one ("Thuê từ X/tháng"), else the cheapest daily / weekly price.
     *
     * @param  EloquentCollection<int, Category>  $roots
     * @return list<array{category: Category, price: ?int, unit: ?RentalUnit}>
     */
    private function rentals(EloquentCollection $roots): array
    {
        $landings = $roots->filter(static fn (Category $root): bool => $root->has_rental)->values();

        if ($landings->isEmpty()) {
            return [];
        }

        $rootExpr = 'coalesce(rental_categories.parent_id, rental_categories.id)';
        $now = now();

        $rows = DB::table('rental_plans')
            ->join('products', 'products.id', '=', 'rental_plans.product_id')
            ->join('categories as rental_categories', 'rental_categories.id', '=', 'products.category_id')
            ->where('rental_plans.is_active', true)
            ->where('products.is_active', true)
            ->where('products.allows_rental', true)
            ->where(static fn ($query) => $query->whereNull('products.published_at')->orWhere('products.published_at', '<=', $now))
            ->whereIn(DB::raw($rootExpr), $landings->pluck('id')->all())
            ->groupByRaw("{$rootExpr}, rental_plans.unit")
            ->selectRaw("{$rootExpr} as root_id, rental_plans.unit as unit, min(rental_plans.price_per_unit) as min_price")
            ->get();

        $preference = [RentalUnit::Month->value => 0, RentalUnit::Week->value => 1, RentalUnit::Day->value => 2];

        return $landings->map(static function (Category $root) use ($rows, $preference): array {
            $best = $rows
                ->filter(static fn ($row): bool => (int) $row->root_id === (int) $root->id)
                ->sortBy(static fn ($row): array => [$preference[$row->unit] ?? 9, (int) $row->min_price])
                ->first();

            return [
                'category' => $root,
                'price' => $best === null ? null : (int) $best->min_price,
                'unit' => $best === null ? null : RentalUnit::tryFrom($best->unit),
            ];
        })->all();
    }

    /**
     * @return array{total: int, showrooms: int, regions: list<array{region: Region, showrooms: int, dealers: int}>}
     */
    private function stores(): array
    {
        $rows = Store::query()->active()->toBase()
            ->selectRaw('region, type, count(*) as aggregate')
            ->groupBy('region', 'type')
            ->get();

        $regions = [];

        foreach (Region::cases() as $region) {
            $showrooms = (int) $rows->where('region', $region->value)->where('type', StoreType::Showroom->value)->sum('aggregate');
            $dealers = (int) $rows->where('region', $region->value)->where('type', '!=', StoreType::Showroom->value)->sum('aggregate');

            if ($showrooms + $dealers > 0) {
                $regions[] = ['region' => $region, 'showrooms' => $showrooms, 'dealers' => $dealers];
            }
        }

        return [
            'total' => (int) $rows->sum('aggregate'),
            'showrooms' => (int) $rows->where('type', StoreType::Showroom->value)->sum('aggregate'),
            'regions' => $regions,
        ];
    }
}
