<?php

namespace App\Models;

use App\Enums\StockStatus;
use App\Models\Concerns\BustsPageCache;
use App\Models\Concerns\HasSlug;
use App\Models\Concerns\PreparesForSave;
use App\Models\Concerns\ResolvesImageUrls;
use App\Models\Pivots\CategoryProduct;
use App\Models\Pivots\FilterOptionProduct;
use App\Models\Pivots\ProductCompatibility;
use App\Support\Vn;
use Carbon\CarbonInterface;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A sellable and/or rentable product.
 *
 * A product is filed under exactly one category (`category_id`, root or child),
 * which decides its URL: "/{root category slug}/{slug}". It is listed in that
 * category, in the root of that category and in every extra category attached
 * through {@see self::extraCategories()}; {@see self::scopeInCategory()} is that rule.
 *
 * Listings must go through {@see self::scopeWithCardData()} so that the accessors
 * below never query inside a loop.
 *
 * @property-read string $url
 * @property-read string|null $rental_url
 * @property-read string|null $primary_image_url
 * @property-read bool $is_rentable
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use BustsPageCache, HasFactory, HasSlug, PreparesForSave, ResolvesImageUrls;

    /**
     * Width used by the `primary_image_url` accessor (product cards).
     */
    public const CARD_IMAGE_WIDTH = 600;

    protected $fillable = [
        'category_id',
        'brand_id',
        'name',
        'slug',
        'sku',
        'model',
        'short_description',
        'description',
        'highlights',
        'promotions',
        'price',
        'list_price',
        'price_on_request',
        'allows_sale',
        'allows_rental',
        'installment_available',
        'stock_status',
        'stock_qty',
        'warranty_text',
        'video_url',
        'sold_count',
        'view_count',
        'rating_avg',
        'rating_count',
        'is_active',
        'is_featured',
        'is_hot_sale',
        'is_demo',
        'rental_summary',
        'rental_terms',
        'meta_title',
        'meta_description',
        'rental_meta_title',
        'rental_meta_description',
        'weight_kg',
        'published_at',
        'source_url',
    ];

    protected $attributes = [
        'price' => 0,
        'price_on_request' => false,
        'allows_sale' => true,
        'allows_rental' => false,
        'installment_available' => false,
        'stock_status' => 'in_stock',
        'sold_count' => 0,
        'view_count' => 0,
        'rating_avg' => 0,
        'rating_count' => 0,
        'is_active' => true,
        'is_featured' => false,
        'is_hot_sale' => false,
        'is_demo' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'highlights' => 'array',
            'promotions' => 'array',
            'price' => 'integer',
            'list_price' => 'integer',
            'price_on_request' => 'boolean',
            'allows_sale' => 'boolean',
            'allows_rental' => 'boolean',
            'installment_available' => 'boolean',
            'stock_status' => StockStatus::class,
            'stock_qty' => 'integer',
            'sold_count' => 'integer',
            'view_count' => 'integer',
            'rating_avg' => 'float',
            'rating_count' => 'integer',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'is_hot_sale' => 'boolean',
            'is_demo' => 'boolean',
            'weight_kg' => 'float',
            'published_at' => 'datetime',
        ];
    }

    protected function prepareForSave(): void
    {
        $this->fillSlugWhenEmpty();
        $this->syncSearchText();
    }

    /**
     * Counters change with every page view / order and must not flush the whole
     * page cache; on cached pages they may lag until the next bump or the cache TTL.
     *
     * @return list<string>
     */
    protected function pageCacheIgnoredAttributes(): array
    {
        return ['view_count', 'sold_count'];
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    /**
     * The product's own category (root or child); its root gives the URL.
     *
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Categories the product is listed in on top of its own one (pivot
     * `category_product`). They do not change the product's URL.
     *
     * @return BelongsToMany<Category, $this>
     */
    public function extraCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_product')
            ->using(CategoryProduct::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * Gallery, primary image first.
     *
     * @return HasMany<ProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * The card / hero image: the one flagged primary, else the first by sort order.
     * One row per product even when eager-loaded for a whole listing.
     *
     * @return HasOne<ProductImage, $this>
     */
    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->ofMany([
            'is_primary' => 'max',
            'sort_order' => 'min',
            'id' => 'min',
        ]);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function activeVariants(): HasMany
    {
        return $this->variants()->where('is_active', true);
    }

    /**
     * @return HasMany<ProductSpec, $this>
     */
    public function specs(): HasMany
    {
        return $this->hasMany(ProductSpec::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ProductFaq, $this>
     */
    public function faqs(): HasMany
    {
        return $this->hasMany(ProductFaq::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<RentalPlan, $this>
     */
    public function rentalPlans(): HasMany
    {
        return $this->hasMany(RentalPlan::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<RentalPlan, $this>
     */
    public function activeRentalPlans(): HasMany
    {
        return $this->rentalPlans()->where('is_active', true);
    }

    /**
     * The active plan with the lowest price per unit ("thuê chỉ từ …"). Units are
     * deliberately not normalised: the card shows the plan's own unit.
     *
     * @return HasOne<RentalPlan, $this>
     */
    public function minRentalPlan(): HasOne
    {
        return $this->hasOne(RentalPlan::class)->ofMany(
            ['price_per_unit' => 'min', 'id' => 'min'],
            static function (Builder $query): void {
                $query->where('is_active', true);
            },
        );
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function approvedReviews(): HasMany
    {
        return $this->reviews()->where('is_approved', true)->latest()->latest('id');
    }

    /**
     * Every question and answer of the product (threads are built from parent_id).
     *
     * @return HasMany<ProductQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(ProductQuestion::class);
    }

    /**
     * Approved top-level questions, newest first.
     *
     * @return HasMany<ProductQuestion, $this>
     */
    public function approvedQuestions(): HasMany
    {
        return $this->questions()
            ->whereNull('parent_id')
            ->where('is_approved', true)
            ->latest()
            ->latest('id');
    }

    /**
     * @return BelongsToMany<FilterOption, $this>
     */
    public function filterOptions(): BelongsToMany
    {
        return $this->belongsToMany(FilterOption::class, 'filter_option_product')
            ->using(FilterOptionProduct::class);
    }

    /**
     * Products this one works with, e.g. the forklifts a battery fits.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function compatibleProducts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_compatibilities', 'product_id', 'compatible_product_id')
            ->using(ProductCompatibility::class);
    }

    /**
     * Inverse side: products that list this one as compatible, e.g. the batteries of a forklift.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function compatibleWith(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_compatibilities', 'compatible_product_id', 'product_id')
            ->using(ProductCompatibility::class);
    }

    /**
     * @return HasMany<FlashSaleItem, $this>
     */
    public function flashSaleItems(): HasMany
    {
        return $this->hasMany(FlashSaleItem::class);
    }

    /**
     * The flash-sale price that applies right now: the sale is active and running
     * and the item has stock left. With overlapping sales the lowest price wins.
     *
     * @return HasOne<FlashSaleItem, $this>
     */
    public function activeFlashSaleItem(): HasOne
    {
        return $this->hasOne(FlashSaleItem::class)
            ->whereHas('flashSale', static function (Builder $query): void {
                $query->running();
            })
            ->where(static function (Builder $query): void {
                $query->whereNull('flash_sale_items.quantity_limit')
                    ->orWhereColumn('flash_sale_items.sold_count', '<', 'flash_sale_items.quantity_limit');
            })
            ->orderBy('flash_sale_items.sale_price')
            ->orderBy('flash_sale_items.id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<QuoteRequest, $this>
     */
    public function quoteRequests(): HasMany
    {
        return $this->hasMany(QuoteRequest::class);
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    // -----------------------------------------------------------------
    // Accessors
    // -----------------------------------------------------------------

    /**
     * Canonical absolute path "/{root category slug}/{slug}", where the root is the
     * root of the product's own category: a product filed under a child category
     * still has a two-segment URL.
     *
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(function (): string {
            $root = $this->rootCategory();

            return $root === null
                ? '/'.$this->slug
                : '/'.$root->slug.'/'.$this->slug;
        });
    }

    /**
     * Rental page "/{root category rental slug}/{slug}"; null when the root
     * category has no rental landing or the product cannot be rented.
     *
     * @return Attribute<string|null, never>
     */
    protected function rentalUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            $rentalSlug = $this->rootCategory()?->rental_slug;

            if (blank($rentalSlug) || ! $this->is_rentable) {
                return null;
            }

            return '/'.$rentalSlug.'/'.$this->slug;
        });
    }

    /**
     * Rental is switched on and at least one active plan exists.
     *
     * @return Attribute<bool, never>
     */
    protected function isRentable(): Attribute
    {
        return Attribute::get(function (): bool {
            if (! $this->allows_rental) {
                return false;
            }

            if ($this->relationLoaded('minRentalPlan')) {
                return $this->minRentalPlan !== null;
            }

            if ($this->relationLoaded('activeRentalPlans')) {
                return $this->activeRentalPlans->isNotEmpty();
            }

            if ($this->relationLoaded('rentalPlans')) {
                return $this->rentalPlans->contains('is_active', true);
            }

            $this->loadMissing('minRentalPlan');

            return $this->minRentalPlan !== null;
        });
    }

    /**
     * URL of the card image (null without any image when the image pipeline is absent).
     *
     * @return Attribute<string|null, never>
     */
    protected function primaryImageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->imageUrl(self::CARD_IMAGE_WIDTH));
    }

    /**
     * URL of the primary image at a given width.
     */
    public function imageUrl(int $width = self::CARD_IMAGE_WIDTH): ?string
    {
        return self::resolveImageUrl($this->primaryImagePath(), $width);
    }

    /**
     * Stored path of the primary image, taken from whichever image relation is
     * already loaded; queries (once) only when none is.
     */
    public function primaryImagePath(): ?string
    {
        if (! $this->relationLoaded('primaryImage') && $this->relationLoaded('images')) {
            $image = $this->images
                ->sortBy([['is_primary', 'desc'], ['sort_order', 'asc'], ['id', 'asc']])
                ->first();

            return $image?->path;
        }

        $this->loadMissing('primaryImage');

        return $this->primaryImage?->path;
    }

    /**
     * Root of the product's own category. Uses the loaded `category` (and its
     * `parent`) and only queries for what is not loaded, never through lazy loading.
     */
    public function rootCategory(): ?Category
    {
        $this->loadMissing('category');

        return $this->category?->root();
    }

    // -----------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------

    /**
     * Visible on the storefront: switched on and already published.
     */
    public function scopeActive(Builder $query, ?CarbonInterface $now = null): void
    {
        $publishedAt = $query->qualifyColumn('published_at');

        $query->where($query->qualifyColumn('is_active'), true)
            ->where(static function (Builder $query) use ($publishedAt, $now): void {
                $query->whereNull($publishedAt)->orWhere($publishedAt, '<=', $now ?? now());
            });
    }

    public function scopeForSale(Builder $query): void
    {
        $query->where($query->qualifyColumn('allows_sale'), true);
    }

    /**
     * Rental is switched on and at least one active plan exists.
     */
    public function scopeRentable(Builder $query): void
    {
        $query->where($query->qualifyColumn('allows_rental'), true)->whereHas('activeRentalPlans');
    }

    public function scopeFeatured(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_featured'), true);
    }

    public function scopeHotSale(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_hot_sale'), true);
    }

    /**
     * Products listed in a category: filed under it, filed under one of its
     * children (when it is a root), or attached to it as an extra category.
     * Everything is resolved inside the one listing query (sub-selects, no lookups).
     */
    public function scopeInCategory(Builder $query, Category $category): void
    {
        $categoryId = $category->getKey();
        $categoryColumn = $query->qualifyColumn('category_id');
        $productKey = $query->qualifyColumn($this->getKeyName());

        $query->where(static function (Builder $query) use ($category, $categoryId, $categoryColumn, $productKey): void {
            $query->where($categoryColumn, $categoryId);

            if ($category->isRoot()) {
                $query->orWhereIn(
                    $categoryColumn,
                    Category::query()->select('id')->where('parent_id', $categoryId)->toBase(),
                );
            }

            $query->orWhereExists(static function ($pivot) use ($categoryId, $productKey): void {
                $pivot->selectRaw('1')
                    ->from('category_product')
                    ->whereColumn('category_product.product_id', $productKey)
                    ->where('category_product.category_id', $categoryId);
            });
        });
    }

    /**
     * Products filed under a category or one of its children (extra categories
     * are ignored; use scopeInCategory() for storefront listings).
     */
    public function scopeInCategoryTree(Builder $query, Category $category, bool $activeCategoriesOnly = false): void
    {
        $query->whereIn($query->qualifyColumn('category_id'), $category->descendantIds($activeCategoriesOnly));
    }

    /**
     * Accent-insensitive search on name, SKU and model: every word of the term
     * must occur in `search_text` ("may chay bo" finds "Máy chạy bộ"). A term
     * without any word leaves the query unconstrained.
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $column = $query->getGrammar()->wrap($query->qualifyColumn('search_text'));

        foreach (self::searchWords($term) as $word) {
            // Standard LIKE … ESCAPE with a character that needs no quoting in SQLite or MySQL.
            $query->whereRaw("{$column} like ? escape '!'", ['%'.self::escapeLike($word).'%']);
        }
    }

    /**
     * Everything a product card needs, in a constant number of queries. The
     * category comes with its parent because the URLs are built from the root.
     */
    public function scopeWithCardData(Builder $query): void
    {
        $query->with([
            'primaryImage',
            'category.parent',
            'activeFlashSaleItem.flashSale',
            'minRentalPlan',
        ]);
    }

    /**
     * The distinct normalised words of a search term (lower-case, unaccented).
     *
     * @return list<string>
     */
    public static function searchWords(string $term): array
    {
        $normalised = Vn::searchText($term);

        return $normalised === '' ? [] : array_values(array_unique(explode(' ', $normalised)));
    }

    /**
     * Make %, _ and the escape character itself literal inside a LIKE pattern.
     */
    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    // -----------------------------------------------------------------
    // Behaviour
    // -----------------------------------------------------------------

    /**
     * Recalculate rating_avg / rating_count from the approved reviews and persist them.
     */
    public function refreshRating(): static
    {
        $stats = $this->reviews()
            ->where('is_approved', true)
            ->toBase()
            ->selectRaw('count(*) as review_count, avg(rating) as review_avg')
            ->first();

        $this->forceFill([
            'rating_count' => (int) ($stats->review_count ?? 0),
            'rating_avg' => round((float) ($stats->review_avg ?? 0), 1),
        ])->save();

        return $this;
    }

    /**
     * Keep `search_text` in step with name, SKU and model.
     */
    protected function syncSearchText(): void
    {
        $attributes = $this->getAttributes();

        $needsRebuild = ! $this->exists
            || $this->isDirty(['name', 'sku', 'model'])
            || (array_key_exists('search_text', $attributes) && blank($attributes['search_text']));

        if (! $needsRebuild) {
            return;
        }

        $this->setAttribute('search_text', Vn::searchText(
            $this->stringAttribute($attributes, 'name'),
            $this->stringAttribute($attributes, 'sku'),
            $this->stringAttribute($attributes, 'model'),
        ));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function stringAttribute(array $attributes, string $key): ?string
    {
        $value = $attributes[$key] ?? null;

        return $value === null ? null : (string) $value;
    }
}
