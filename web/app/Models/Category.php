<?php

namespace App\Models;

use App\Enums\NavGroup;
use App\Models\Concerns\BustsPageCache;
use App\Models\Concerns\HasSlug;
use App\Models\Concerns\PreparesForSave;
use App\Models\Pivots\CategoryProduct;
use Database\Factories\CategoryFactory;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Product category. The tree has exactly two levels: a root ("/ghe-massage") and
 * its children ("/ghe-massage/ghe-massage-cao-cap"). Saving a category under a
 * child, or moving a category that has children under another one, throws a
 * DomainException.
 *
 * Only a root can have a rental landing: `rental_slug` gives "/{rental_slug}"
 * (e.g. "/thue-xe-nang-dien") and is refused on a child.
 *
 * @property-read string $url
 * @property-read string|null $rental_url
 * @property-read bool $has_rental
 */
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use BustsPageCache, HasFactory, HasSlug, PreparesForSave;

    /**
     * Depth limit of the tree (root, child).
     */
    public const MAX_DEPTH = 2;

    protected $fillable = [
        'parent_id',
        'name',
        'slug',
        'nav_group',
        'short_description',
        'content',
        'image_path',
        'icon',
        'banner_path',
        'faqs',
        'meta_title',
        'meta_description',
        'rental_slug',
        'rental_name',
        'rental_short_description',
        'rental_content',
        'rental_faqs',
        'rental_meta_title',
        'rental_meta_description',
        'free_shipping',
        'show_in_menu',
        'is_featured',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'nav_group' => 'health',
        'free_shipping' => true,
        'show_in_menu' => true,
        'is_featured' => false,
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nav_group' => NavGroup::class,
            'faqs' => 'array',
            'rental_faqs' => 'array',
            'free_shipping' => 'boolean',
            'show_in_menu' => 'boolean',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected function prepareForSave(): void
    {
        $this->fillSlugWhenEmpty();
        $this->guardTwoLevelTree();
    }

    /**
     * Keep the tree two levels deep and rental landings on roots only.
     *
     * Runs inside save() (see PreparesForSave), so it also holds while model events
     * are faked. Bulk query-builder writes bypass it.
     *
     * @throws DomainException
     */
    protected function guardTwoLevelTree(): void
    {
        $attributes = $this->getAttributes();
        $parentId = $attributes['parent_id'] ?? null;

        if ($parentId === null) {
            return;
        }

        if (filled($attributes['rental_slug'] ?? null)) {
            throw new DomainException('Only a root category can have a rental landing (rental_slug).');
        }

        if ($this->exists && ! $this->isDirty('parent_id')) {
            return;
        }

        if ($this->exists && (int) $parentId === (int) $this->getKey()) {
            throw new DomainException('A category cannot be its own parent.');
        }

        $parentIsChild = static::query()->whereKey($parentId)->whereNotNull('parent_id')->exists();

        if ($parentIsChild) {
            throw new DomainException('The category tree has two levels: a child category cannot have children.');
        }

        if ($this->exists && static::query()->where('parent_id', $this->getKey())->exists()) {
            throw new DomainException('The category tree has two levels: a category that has children cannot become a child.');
        }
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Products filed directly under this category (not under its children).
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Products of another category that are additionally listed here
     * (pivot `category_product`). See Product::scopeInCategory() for the full listing rule.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function extraProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'category_product')
            ->using(CategoryProduct::class);
    }

    /**
     * @return HasMany<FilterGroup, $this>
     */
    public function filterGroups(): HasMany
    {
        return $this->hasMany(FilterGroup::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<Banner, $this>
     */
    public function banners(): HasMany
    {
        return $this->hasMany(Banner::class);
    }

    // -----------------------------------------------------------------
    // Accessors
    // -----------------------------------------------------------------

    /**
     * Absolute path of the sale listing: "/ghe-massage" for a root,
     * "/ghe-massage/ghe-massage-cao-cap" for a child. Uses the loaded `parent`
     * relation and only queries for it when it is not loaded.
     *
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(function (): string {
            $root = $this->root();

            return $root === $this
                ? '/'.$this->slug
                : '/'.$root->slug.'/'.$this->slug;
        });
    }

    /**
     * Absolute path of the rental landing ("/thue-xe-nang-dien"); null for a child
     * and for a root without a rental slug.
     *
     * @return Attribute<string|null, never>
     */
    protected function rentalUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->has_rental ? '/'.$this->rental_slug : null);
    }

    /**
     * A root category with a rental landing.
     *
     * @return Attribute<bool, never>
     */
    protected function hasRental(): Attribute
    {
        return Attribute::get(fn (): bool => $this->isRoot() && filled($this->rental_slug));
    }

    // -----------------------------------------------------------------
    // Tree helpers
    // -----------------------------------------------------------------

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * The root of this category: the category itself, or its parent for a child.
     * Uses the loaded `parent` relation and only queries for it when it is not loaded.
     */
    public function root(): self
    {
        if ($this->parent_id === null) {
            return $this;
        }

        $this->loadMissing('parent');

        return $this->parent ?? $this;
    }

    /**
     * Ids of this category and its parent, nearest first. Never queries.
     *
     * @return list<int>
     */
    public function ancestorIds(): array
    {
        $ids = [];

        if ($this->getKey() !== null) {
            $ids[] = (int) $this->getKey();
        }

        if ($this->parent_id !== null) {
            $ids[] = (int) $this->parent_id;
        }

        return $ids;
    }

    /**
     * Ids of this category plus its children: one query for a root, none for a
     * child (which cannot have children). Use it for listings: whereIn('category_id', …).
     *
     * @param  bool  $activeOnly  skip inactive children
     * @return list<int>
     */
    public function descendantIds(bool $activeOnly = false): array
    {
        $id = $this->getKey();

        if ($id === null) {
            return [];
        }

        if ($this->parent_id !== null) {
            return [(int) $id];
        }

        $children = static::query()
            ->where('parent_id', $id)
            ->when($activeOnly, static fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($value): int => (int) $value)
            ->all();

        return [(int) $id, ...$children];
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    public function scopeRoots(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('parent_id'));
    }

    public function scopeInMenu(Builder $query): void
    {
        $query->where($query->qualifyColumn('show_in_menu'), true);
    }

    public function scopeFeatured(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_featured'), true);
    }

    /**
     * Root categories that have a rental landing.
     */
    public function scopeRentable(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('parent_id'))
            ->whereNotNull($query->qualifyColumn('rental_slug'));
    }

    public function scopeInGroup(Builder $query, NavGroup $group): void
    {
        $query->where($query->qualifyColumn('nav_group'), $group->value);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy($query->qualifyColumn('sort_order'))->orderBy($query->qualifyColumn('name'));
    }
}
