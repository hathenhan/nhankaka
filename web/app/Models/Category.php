<?php

namespace App\Models;

use App\Enums\NavGroup;
use App\Models\Concerns\BustsPageCache;
use App\Models\Concerns\HasSlug;
use App\Models\Concerns\PreparesForSave;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Product category, at most three levels deep. Its slug is a root-level URL; a
 * category with a `rental_slug` also has a rental landing at `/{rental_slug}`.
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
     * Depth limit of the tree (root, child, grandchild).
     */
    public const MAX_DEPTH = 3;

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
     * Products filed directly under this category (not under its descendants).
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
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
     * Absolute path of the sale listing: "/ghe-massage".
     *
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => '/'.$this->slug);
    }

    /**
     * Absolute path of the rental landing ("/thue-xe-nang-dien"), null without a rental slug.
     *
     * @return Attribute<string|null, never>
     */
    protected function rentalUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => filled($this->rental_slug) ? '/'.$this->rental_slug : null);
    }

    /**
     * @return Attribute<bool, never>
     */
    protected function hasRental(): Attribute
    {
        return Attribute::get(fn (): bool => filled($this->rental_slug));
    }

    // -----------------------------------------------------------------
    // Tree helpers
    // -----------------------------------------------------------------

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * The top-level ancestor (the category itself when it is a root). Uses already
     * loaded `parent` relations and only queries for the missing ones.
     */
    public function root(): self
    {
        $node = $this;

        for ($depth = 1; $depth < self::MAX_DEPTH && $node->parent_id !== null; $depth++) {
            $node->loadMissing('parent');

            if ($node->parent === null) {
                break;
            }

            $node = $node->parent;
        }

        return $node;
    }

    /**
     * Ids of this category and its ancestors, nearest first.
     *
     * @return list<int>
     */
    public function ancestorIds(): array
    {
        $ids = [];
        $node = $this;

        for ($depth = 1; $depth <= self::MAX_DEPTH && $node !== null; $depth++) {
            if ($node->getKey() !== null) {
                $ids[] = (int) $node->getKey();
            }

            if ($node->parent_id === null) {
                break;
            }

            $node->loadMissing('parent');
            $node = $node->parent;
        }

        return $ids;
    }

    /**
     * Ids of this category plus all its descendants (children and grandchildren),
     * resolved with a single query. Use it for listings: whereIn('category_id', …).
     *
     * @param  bool  $activeOnly  skip inactive descendants (and everything below them)
     * @return list<int>
     */
    public function descendantIds(bool $activeOnly = false): array
    {
        $id = $this->getKey();

        if ($id === null) {
            return [];
        }

        $children = static::query()
            ->select('id')
            ->where('parent_id', $id)
            ->when($activeOnly, static fn (Builder $query) => $query->where('is_active', true));

        $descendants = static::query()
            ->where(static function (Builder $query) use ($id, $children): void {
                $query->where('parent_id', $id)->orWhereIn('parent_id', $children);
            })
            ->when($activeOnly, static fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($value): int => (int) $value)
            ->all();

        return [(int) $id, ...$descendants];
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
     * Categories that have a rental landing.
     */
    public function scopeRentable(Builder $query): void
    {
        $query->whereNotNull($query->qualifyColumn('rental_slug'));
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
