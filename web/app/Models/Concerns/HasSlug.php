<?php

namespace App\Models\Concerns;

use App\Support\Vn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Fills an empty `slug` from another column (Vietnamese-safe, unique in the model's
 * table). An explicitly given slug is never touched: clashes then surface as a
 * unique-constraint error instead of a silently different URL.
 *
 * The model calls fillSlugWhenEmpty() from its prepareForSave() (see PreparesForSave).
 *
 * Root-level slugs (categories, rental landings, pages) must additionally be unique
 * across those entities; that check belongs to SlugResolver and the admin forms.
 *
 * @mixin Model
 */
trait HasSlug
{
    /**
     * Column the slug is derived from.
     */
    protected function slugSource(): string
    {
        return 'name';
    }

    protected function fillSlugWhenEmpty(): void
    {
        $attributes = $this->getAttributes();

        if (filled($attributes['slug'] ?? null)) {
            return;
        }

        // Partially selected model: the slug was simply not loaded, leave it alone.
        if ($this->exists && ! array_key_exists('slug', $attributes)) {
            return;
        }

        $base = Str::limit(Vn::slug((string) ($attributes[$this->slugSource()] ?? '')), 230, '');

        if ($base === '') {
            $base = Str::lower(Str::random(8));
        }

        $this->setAttribute('slug', static::uniqueSlug($base, $this->getKey()));
    }

    /**
     * First free slug among "base", "base-2", "base-3"…
     */
    public static function uniqueSlug(string $base, int|string|null $ignoreId = null): string
    {
        $base = trim($base, '-');
        $slug = $base;
        $suffix = 2;

        while (
            static::query()
                ->where('slug', $slug)
                ->when($ignoreId !== null, static fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
