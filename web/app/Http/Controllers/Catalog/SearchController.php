<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\SearchRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\ListingFilters;
use App\Services\Catalog\Pricing;
use App\Services\Catalog\ProductListing;
use App\Services\Seo\MetaDefaults;
use App\Support\Money;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use App\Support\Vn;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Search results page (`catalog.search`, noindex) and JSON suggestions
 * (`catalog.suggest`, docs/ARCHITECTURE.md §12). Accent-insensitive through
 * Product::search(); matching categories are listed first.
 */
class SearchController extends Controller
{
    public const SUGGEST_PRODUCTS = 6;

    public const SUGGEST_CATEGORIES = 4;

    public const SUGGEST_TTL = 60;

    public function __construct(private readonly ProductListing $listing) {}

    public function index(SearchRequest $request): Response
    {
        $term = $request->term();
        $filters = ListingFilters::fromRequest($request, new EloquentCollection);
        $hasWords = Product::searchWords($term) !== [];

        $categories = $hasWords ? $this->matchingCategories($term) : new EloquentCollection;
        $query = $hasWords
            ? $this->listing->sort($this->listing->forSearch($term), $filters->sort)
            : Product::query()->whereRaw('1 = 0');

        $products = $this->listing->paginate($query, $filters->page, '/search', ['q' => $term, ...$filters->query()]);

        abort_if($filters->page > 1 && $filters->page > $products->lastPage(), 404);

        $popular = $products->total() === 0
            ? Category::query()->active()->roots()->inMenu()->ordered()->get()
            : new EloquentCollection;

        $meta = MetaDefaults::forSearch($term);
        $seo = SeoData::make()
            ->title($meta->title)
            ->description($meta->description)
            ->canonical('/search'.($term === '' ? '' : '?q='.rawurlencode($term)))
            ->noindex()
            ->schema(Schema::breadcrumb([['Trang chủ', '/'], ['Tìm kiếm', null]]));

        return response()->view('catalog.search.index', [
            'seo' => $seo,
            'term' => $term,
            'products' => $products,
            'filters' => $filters,
            'categories' => $categories,
            'popular' => $popular,
            'sorts' => ListingFilters::SORTS,
            'hotline' => Settings::get('site.hotline_sales'),
        ]);
    }

    public function suggest(SearchRequest $request, Pricing $pricing): JsonResponse
    {
        $term = $request->term();
        $normalised = Vn::searchText($term);

        $payload = $normalised === ''
            ? ['query' => $term, 'products' => [], 'categories' => []]
            : Cache::remember('catalog:suggest:'.md5($normalised), self::SUGGEST_TTL, function () use ($term, $pricing): array {
                $products = $this->listing
                    ->sort($this->listing->forSearch($term), ListingFilters::SORT_FEATURED)
                    ->withCardData()
                    ->limit(self::SUGGEST_PRODUCTS)
                    ->get();

                return [
                    'query' => $term,
                    'products' => $products->map(static function (Product $product) use ($pricing): array {
                        $quote = $pricing->quote($product);

                        return [
                            'name' => $product->name,
                            'url' => $product->url,
                            'image' => $product->imageUrl(120),
                            'price_text' => $quote->onRequest || $quote->price <= 0 ? 'Liên hệ báo giá' : Money::format($quote->price),
                        ];
                    })->values()->all(),
                    'categories' => $this->matchingCategories($term)
                        ->take(self::SUGGEST_CATEGORIES)
                        ->map(static fn (Category $category): array => ['name' => $category->name, 'url' => $category->url])
                        ->values()
                        ->all(),
                ];
            });

        return response()->json($payload)->header('Cache-Control', 'public, max-age='.self::SUGGEST_TTL);
    }

    /**
     * Active categories whose (unaccented) name contains every word of the term;
     * roots first. One query: the category list is small.
     *
     * @return EloquentCollection<int, Category>
     */
    private function matchingCategories(string $term): EloquentCollection
    {
        $words = Product::searchWords($term);

        if ($words === []) {
            return new EloquentCollection;
        }

        $all = Category::query()->active()->ordered()->get();
        $roots = $all->whereNull('parent_id')->keyBy('id');

        return $all
            ->filter(static function (Category $category) use ($words, $roots): bool {
                if ($category->parent_id !== null && ! $roots->has($category->parent_id)) {
                    return false; // the parent is switched off: its URL would not resolve
                }

                $name = Vn::searchText($category->name);

                foreach ($words as $word) {
                    if (! str_contains($name, $word)) {
                        return false;
                    }
                }

                return true;
            })
            ->each(static function (Category $category) use ($roots): void {
                if ($category->parent_id !== null) {
                    $category->setRelation('parent', $roots[$category->parent_id]);
                }
            })
            ->sortBy(static fn (Category $category): int => $category->parent_id === null ? 0 : 1)
            ->values();
    }
}
