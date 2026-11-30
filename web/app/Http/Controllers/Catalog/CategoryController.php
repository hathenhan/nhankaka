<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\FilterGroup;
use App\Models\Product;
use App\Services\Catalog\FacetBuilder;
use App\Services\Catalog\ListingFilters;
use App\Services\Catalog\ProductListing;
use App\Services\Seo\ListingSeo;
use App\Services\Seo\MetaDefaults;
use App\Support\Media\ImageUrl;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Category listing, called by SlugController (no route of its own).
 * `$category` is a root or a child; `$mode` is "sale" or "rental" (rental: roots only).
 *
 * Sale: /{root} and /{root}/{child}. Rental landing: /{rental_slug}, rentable
 * products only, cheapest plan first. Filters, sort and page come from the query
 * string ({@see ListingFilters}); the HTML holds nothing visitor-specific, so the
 * page cache can keep every URL.
 */
class CategoryController extends Controller
{
    public function __construct(
        private readonly ProductListing $listing,
        private readonly FacetBuilder $facets,
    ) {}

    public function show(Request $request, Category $category, string $mode): Response
    {
        $rental = $mode === SlugController::MODE_RENTAL;
        abort_if($rental && ! $category->has_rental, 404);

        $root = $category->root();
        $baseUrl = $rental ? (string) $category->rental_url : $category->url;
        $sorts = $rental ? ListingFilters::RENTAL_SORTS : ListingFilters::SORTS;

        $groups = $this->filterGroups($root);
        $brands = $request->query->has(ListingFilters::BRAND_KEY)
            ? Brand::query()->active()->get(['id', 'name', 'slug'])
            : new EloquentCollection;
        $filters = ListingFilters::fromRequest($request, $groups, $brands, $sorts);

        $base = $this->listing->forCategory($category, $rental ? ProductListing::MODE_RENTAL : ProductListing::MODE_SALE);
        $query = $this->listing->sort($this->listing->filter(clone $base, $filters), $filters->sort);

        if ($rental) {
            $query->with('activeRentalPlans');
        }

        $products = $this->listing->paginate($query, $filters->page, $baseUrl, $filters->query());

        abort_if($filters->page > 1 && $filters->page > $products->lastPage(), 404);

        $facets = $this->facets->build($base, $groups, $filters, withPrices: ! $rental);
        $plain = $filters->page === 1 && ! $filters->isFiltered() && $filters->isDefaultSort();
        $hotSale = ! $rental && $plain ? $this->listing->hotSale($category) : new EloquentCollection;
        ProductListing::loadCardData($hotSale);

        $children = $rental ? new EloquentCollection : $this->childCategories($root);
        $breadcrumb = $this->breadcrumb($category, $root, $rental);
        $faqs = $this->faqs($rental ? $category->rental_faqs : $category->faqs);

        $seo = $this->seo($request, $category, $rental, $baseUrl, $products, $filters, $groups, $breadcrumb, $faqs);

        return response()->view($rental ? 'catalog.rental.show' : 'catalog.category.show', [
            'seo' => $seo,
            'category' => $category,
            'root' => $root,
            'mode' => $mode,
            'baseUrl' => $baseUrl,
            'products' => $products,
            'filters' => $filters,
            'facets' => $facets,
            'sorts' => $sorts,
            'hotSale' => $hotSale,
            'children' => $children,
            'breadcrumb' => $breadcrumb,
            'faqs' => $faqs,
            'hotline' => Settings::get('site.hotline_sales'),
        ]);
    }

    /**
     * Active filter groups of the root category plus the global ones, options included.
     *
     * @return EloquentCollection<int, FilterGroup>
     */
    private function filterGroups(Category $root): EloquentCollection
    {
        return FilterGroup::query()
            ->active()
            ->forCategories([(int) $root->getKey()])
            ->ordered()
            ->with('options')
            ->get();
    }

    /**
     * @return EloquentCollection<int, Category>
     */
    private function childCategories(Category $root): EloquentCollection
    {
        $children = $root->children()->active()->get();

        // Every chip links below this root: no query for the parent.
        $children->each(static fn (Category $child) => $child->setRelation('parent', $root));

        return $children;
    }

    /**
     * @return list<array{0: string, 1: string|null}>
     */
    private function breadcrumb(Category $category, Category $root, bool $rental): array
    {
        $items = [['Trang chủ', '/']];

        if ($rental) {
            $items[] = [$category->rental_name ?: 'Thuê '.mb_strtolower($category->name), $category->rental_url];

            return $items;
        }

        if (! $category->isRoot()) {
            $items[] = [$root->name, $root->url];
        }

        $items[] = [$category->name, $category->url];

        return $items;
    }

    /**
     * Clean [q, a] pairs from the JSON column.
     *
     * @return list<array{q: string, a: string}>
     */
    private function faqs(mixed $faqs): array
    {
        return collect(is_array($faqs) ? $faqs : [])
            ->map(static fn ($item): ?array => is_array($item) && filled($item['q'] ?? null) && filled($item['a'] ?? null)
                ? ['q' => (string) $item['q'], 'a' => (string) $item['a']]
                : null)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, FilterGroup>  $groups
     * @param  list<array{0: string, 1: string|null}>  $breadcrumb
     * @param  list<array{q: string, a: string}>  $faqs
     */
    private function seo(
        Request $request,
        Category $category,
        bool $rental,
        string $baseUrl,
        LengthAwarePaginator $products,
        ListingFilters $filters,
        Collection $groups,
        array $breadcrumb,
        array $faqs,
    ): SeoData {
        $defaults = $rental ? MetaDefaults::forRentalCategory($category) : MetaDefaults::forCategory($category);
        $name = $rental ? ($category->rental_name ?: $category->name) : $category->name;
        $intro = $rental ? $category->rental_short_description : $category->short_description;

        $seo = SeoData::make()
            ->title(($rental ? $category->rental_meta_title : $category->meta_title) ?: $defaults->title)
            ->description(($rental ? $category->rental_meta_description : $category->meta_description) ?: $defaults->description)
            ->image($this->ogImage($category, $products));

        ListingSeo::apply($seo, $request, $baseUrl, $products, ListingFilters::filterKeys($groups), $filters->defaultSort);

        if ($products->total() === 0) {
            $seo->noindex();
        }

        $items = $products->getCollection();

        $seo->schema(
            Schema::breadcrumb($breadcrumb),
            Schema::collectionPage($name, $seo->getCanonical(), $intro),
            $rental ? $this->rentalItemList($items, $name) : Schema::itemList($items, $name),
            Schema::faq($faqs),
        );

        // No Product nodes here: Google takes Product markup from the product's own page only, a
        // listing carries the ItemList. Each rental page has its own rental Product node.

        return $seo;
    }

    /**
     * ItemList whose entries point to the rental pages.
     *
     * @param  iterable<Product>  $products
     * @return array<string, mixed>
     */
    private function rentalItemList(iterable $products, string $name): array
    {
        $list = Schema::itemList($products, $name);

        if ($list === []) {
            return [];
        }

        $position = 0;

        foreach ($products as $product) {
            $list['itemListElement'][$position]['url'] = Schema::url($product->rental_url ?? $product->url);
            $position++;
        }

        return $list;
    }

    private function ogImage(Category $category, LengthAwarePaginator $products): ?string
    {
        $path = $category->banner_path ?: $category->image_path;

        if (filled($path)) {
            return ImageUrl::for($path, 1200);
        }

        $first = $products->getCollection()->first();

        return $first instanceof Product ? $first->imageUrl(1080) : null;
    }
}
