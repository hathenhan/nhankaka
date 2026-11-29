<?php

namespace Database\Seeders\Support;

use App\Models\Category;
use App\Models\Product;

/**
 * Child categories without a single active product are switched off (they would render an
 * empty listing), and switched on again as soon as products exist.
 */
final class CategoryActivation
{
    /**
     * @return list<string> slugs of the child categories that are inactive after the sync
     */
    public static function sync(): array
    {
        $inactive = [];

        Category::query()->whereNotNull('parent_id')->get()->each(function (Category $child) use (&$inactive): void {
            $hasProducts = Product::query()->active()->inCategory($child)->exists();

            if ($child->is_active !== $hasProducts) {
                $child->is_active = $hasProducts;
                $child->save();
            }

            if (! $hasProducts) {
                $inactive[] = $child->slug;
            }
        });

        return $inactive;
    }
}
