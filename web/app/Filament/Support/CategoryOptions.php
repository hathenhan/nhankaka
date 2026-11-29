<?php

namespace App\Filament\Support;

use App\Models\Category;

/**
 * Select options that show the two-level category tree ("Ghế massage",
 * "— Ghế massage 4D"). One query per call.
 */
final class CategoryOptions
{
    public const CHILD_PREFIX = '— ';

    /**
     * Every category in tree order: id => label.
     *
     * @return array<int, string>
     */
    public static function tree(): array
    {
        $categories = Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'parent_id', 'name']);
        $options = [];

        foreach ($categories->whereNull('parent_id') as $root) {
            $options[$root->id] = $root->name;

            foreach ($categories->where('parent_id', $root->id) as $child) {
                $options[$child->id] = self::CHILD_PREFIX.$child->name;
            }
        }

        return $options;
    }

    /**
     * Root categories only: id => name.
     *
     * @return array<int, string>
     */
    public static function roots(): array
    {
        return Category::query()->roots()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all();
    }
}
