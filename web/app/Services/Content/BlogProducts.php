<?php

namespace App\Services\Content;

use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Which product category a blog category sells ("tu-van-ghe-massage" -> "ghe-massage") and the
 * products shown in the rail under a post.
 */
final class BlogProducts
{
    /**
     * Blog category slug => root product category slug.
     */
    public const MAP = [
        'tu-van-ghe-massage' => 'ghe-massage',
        'tu-van-may-chay-bo' => 'may-chay-bo',
        'tu-van-xe-dap-tap' => 'xe-dap-tap',
        'tu-van-may-massage' => 'may-massage',
        'tu-van-phong-xong-hoi' => 'phong-xong-hoi',
        'tu-van-thiet-bi-ho-tro' => 'thiet-bi-ho-tro',
        'tu-van-may-lam-da' => 'may-lam-da',
        'tu-van-xe-nang-dien' => 'xe-nang-dien',
        'tu-van-pin-xe-nang' => 'pin-xe-nang',
    ];

    public function categoryFor(Post $post): ?Category
    {
        $slug = $post->category?->slug;
        $target = $slug === null ? null : (self::MAP[$slug] ?? null);

        return $target === null ? null : Category::query()->active()->roots()->where('slug', $target)->first();
    }

    /**
     * @return Collection<int, Product>
     */
    public function forCategory(?Category $category, int $limit = 4): Collection
    {
        if ($category === null) {
            return new Collection;
        }

        return Product::query()
            ->active()
            ->inCategory($category)
            ->withCardData()
            ->orderByDesc('is_featured')
            ->orderByDesc('sold_count')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }
}
