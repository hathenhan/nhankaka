<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Content\PageController;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\Routing\ResolvedSlug;
use App\Support\Routing\SlugResolver;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dispatcher of the two catch-all routes (docs/ARCHITECTURE.md §3 and §12).
 *
 *   /{slug}          root category (sale) | rental landing | CMS page
 *   /{slug}/{child}  child category (sale only, wins) | product (sale or rental)
 *
 * It only decides *what* a URL is and hands over to CategoryController::show(),
 * ProductController::show() or Content\PageController::show(); those are called
 * through the container, so they may type-hint further dependencies.
 *
 * Owned by the kernel; the delegates belong to the catalog and content modules.
 */
class SlugController extends Controller
{
    public const MODE_SALE = 'sale';

    public const MODE_RENTAL = 'rental';

    public function __construct(private readonly SlugResolver $slugs) {}

    public function root(Request $request, string $slug): mixed
    {
        $resolved = $this->slugs->resolveRoot($slug);

        abort_if($resolved === null, 404);

        return match ($resolved->type) {
            ResolvedSlug::CATEGORY => $this->showCategory($request, $resolved->model, self::MODE_SALE),
            ResolvedSlug::RENTAL => $this->showCategory($request, $resolved->model, self::MODE_RENTAL),
            ResolvedSlug::PAGE => $this->delegate(PageController::class, 'show', [
                'request' => $request,
                'page' => $resolved->model,
            ]),
            default => abort(404),
        };
    }

    public function child(Request $request, string $slug, string $child): mixed
    {
        $resolved = $this->slugs->resolveRoot($slug);
        $root = $resolved?->category();

        // A page has nothing below it.
        abort_if($resolved === null || $root === null, 404);

        $mode = $resolved->isRental() ? self::MODE_RENTAL : self::MODE_SALE;

        if ($mode === self::MODE_SALE) {
            $childCategory = Category::query()
                ->active()
                ->where('parent_id', $root->getKey())
                ->where('slug', $child)
                ->first();

            if ($childCategory !== null) {
                // The root is already in hand: no query when the listing asks for the parent.
                $childCategory->setRelation('parent', $root);

                return $this->showCategory($request, $childCategory, self::MODE_SALE);
            }
        }

        $product = Product::query()
            ->active()
            ->where('slug', $child)
            ->with('category.parent')
            ->first();

        $productRoot = $product?->rootCategory();

        // Unknown product, or one whose own URL would not resolve either.
        abort_if($product === null || $productRoot === null || ! $productRoot->is_active, 404);

        if (! $productRoot->is($root)) {
            return $this->redirectToCanonical($request, $product, $mode);
        }

        if ($mode === self::MODE_RENTAL && $product->rental_url === null) {
            // Under the rental landing but not for rent: the sale page is the only one.
            return $this->redirectToCanonical($request, $product, self::MODE_SALE);
        }

        return $this->delegate(ProductController::class, 'show', [
            'request' => $request,
            'product' => $product,
            'mode' => $mode,
        ]);
    }

    private function showCategory(Request $request, Category $category, string $mode): mixed
    {
        return $this->delegate(CategoryController::class, 'show', [
            'request' => $request,
            'category' => $category,
            'mode' => $mode,
        ]);
    }

    /**
     * Call a controller action through the container: the named parameters are
     * passed as given, anything else the method type-hints is injected.
     *
     * @param  class-string  $controller
     * @param  array<string, mixed>  $parameters
     */
    private function delegate(string $controller, string $method, array $parameters): mixed
    {
        return app()->call([app($controller), $method], $parameters);
    }

    /**
     * 301 to the product's own URL (its rental URL in rental mode when it has one),
     * keeping the query string so campaign parameters survive.
     */
    private function redirectToCanonical(Request $request, Product $product, string $mode): Response
    {
        $target = $mode === self::MODE_RENTAL
            ? ($product->rental_url ?? $product->url)
            : $product->url;

        $query = (string) $request->server->get('QUERY_STRING', '');

        return redirect()->to($query !== '' ? $target.'?'.$query : $target, 301);
    }
}
