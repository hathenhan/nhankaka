<?php

namespace App\Services\Seo\Audit;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Store;
use App\Support\Routing\SlugResolver;

/**
 * The URLs an audit visits: the home page, every root category and rental
 * landing, then a spread sample of products (sale and rental pages), child
 * categories, posts, CMS pages and stores, up to the limit.
 */
class AuditTargets
{
    /** @var list<string> */
    public const SAMPLED_KINDS = ['product', 'rental-product', 'category', 'post', 'page', 'store'];

    /**
     * @return list<array{url: string, kind: string}>
     */
    public function collect(int $limit): array
    {
        $limit = max(1, $limit);
        $targets = [['url' => '/', 'kind' => 'home']];

        $roots = Category::query()->active()->roots()->ordered()->get();

        foreach ($roots as $root) {
            $targets[] = ['url' => $root->url, 'kind' => 'category'];
        }

        foreach ($roots as $root) {
            if ($root->rental_url !== null) {
                $targets[] = ['url' => $root->rental_url, 'kind' => 'rental-category'];
            }
        }

        $pools = [
            'product' => $this->products(false, $limit),
            'rental-product' => $this->products(true, $limit),
            'category' => $this->childCategories($limit),
            'post' => $this->posts($limit),
            'page' => $this->pages($limit),
            'store' => $this->stores($limit),
        ];

        // Round-robin over the pools so that no kind starves the others.
        while (count($targets) < $limit && array_filter($pools) !== []) {
            foreach ($pools as $kind => &$pool) {
                if ($pool !== [] && count($targets) < $limit) {
                    $targets[] = ['url' => array_shift($pool), 'kind' => $kind];
                }
            }
            unset($pool);
        }

        return array_slice($targets, 0, $limit);
    }

    /**
     * @return list<string>
     */
    private function products(bool $rental, int $limit): array
    {
        $ids = Product::query()->active()
            ->when($rental, static fn ($query) => $query->rentable())
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $products = Product::query()->whereIn('id', $this->spread($ids, $limit))->with(['category.parent', 'minRentalPlan'])->orderBy('id')->get();

        return $products
            ->map(static fn (Product $product): ?string => $rental ? $product->rental_url : $product->url)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function childCategories(int $limit): array
    {
        $ids = Category::query()->active()->whereNotNull('parent_id')->orderBy('id')->pluck('id')->all();

        return Category::query()->whereIn('id', $this->spread($ids, $limit))->with('parent')->orderBy('id')->get()
            ->filter(static fn (Category $category): bool => $category->parent?->is_active === true)
            ->map(static fn (Category $category): string => $category->url)
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function posts(int $limit): array
    {
        $ids = Post::query()->published()->orderBy('id')->pluck('id')->all();

        return Post::query()->whereIn('id', $this->spread($ids, $limit))->orderBy('id')->get(['id', 'slug'])
            ->map(static fn (Post $post): string => $post->url)->values()->all();
    }

    /**
     * @return list<string>
     */
    private function pages(int $limit): array
    {
        $slugs = app(SlugResolver::class);

        return Page::query()->active()->ordered()->get(['id', 'slug', 'sort_order', 'title'])
            ->reject(static fn (Page $page): bool => $slugs->isReserved($page->slug))
            ->take($limit)
            ->map(static fn (Page $page): string => $page->url)->values()->all();
    }

    /**
     * @return list<string>
     */
    private function stores(int $limit): array
    {
        return Store::query()->active()->ordered()->take($limit)->get(['id', 'slug', 'sort_order', 'name'])
            ->map(static fn (Store $store): string => $store->url)->values()->all();
    }

    /**
     * At most $count ids spread evenly over the list (the same ones on every run).
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function spread(array $ids, int $count): array
    {
        $total = count($ids);

        if ($total <= $count) {
            return $ids;
        }

        $picked = [];

        for ($i = 0; $i < $count; $i++) {
            $picked[] = $ids[intdiv($i * $total, $count)];
        }

        return $picked;
    }
}
