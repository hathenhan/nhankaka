<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use App\Support\Vn;
use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Customer review. Only approved reviews are public; whenever the set of approved
 * reviews (or one of their ratings) changes, the product rating is recalculated.
 */
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use BustsPageCache, HasFactory;

    public const MIN_RATING = 1;

    public const MAX_RATING = 5;

    protected $fillable = [
        'product_id',
        'customer_id',
        'author_name',
        'phone',
        'email',
        'rating',
        'content',
        'images',
        'is_approved',
        'is_verified_purchase',
        'admin_reply',
        'replied_at',
    ];

    protected $attributes = [
        'is_approved' => false,
        'is_verified_purchase' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'images' => 'array',
            'is_approved' => 'boolean',
            'is_verified_purchase' => 'boolean',
            'replied_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static function (Review $review): void {
            if ($review->changesPublicReviews()) {
                $review->refreshProductRating();

                // An approved review that moved to another product also leaves the old one.
                if (! $review->wasRecentlyCreated && $review->isDirty('product_id')) {
                    Product::query()->find($review->getOriginal('product_id'))?->refreshRating();
                }
            }
        });

        static::deleted(static function (Review $review): void {
            if ($review->is_approved) {
                $review->refreshProductRating();
            }
        });
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function phone(): Attribute
    {
        return Attribute::set(static fn (?string $value): ?string => Vn::normalizePhone($value));
    }

    /**
     * Clamp the rating into 1–5 whatever the caller sends.
     *
     * @return Attribute<int, int>
     */
    protected function rating(): Attribute
    {
        return Attribute::set(
            static fn (mixed $value): int => max(self::MIN_RATING, min(self::MAX_RATING, (int) $value)),
        );
    }

    public function scopeApproved(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_approved'), true);
    }

    public function scopePending(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_approved'), false);
    }

    /**
     * Only approved reviews are rendered, so a pending review never touches cached pages.
     */
    public function shouldBustPageCacheOnCreate(): bool
    {
        return (bool) $this->is_approved;
    }

    public function shouldBustPageCacheOnUpdate(): bool
    {
        return $this->isDirty('is_approved') || ($this->is_approved && $this->visibleDirtyAttributes() !== []);
    }

    public function shouldBustPageCacheOnDelete(): bool
    {
        return (bool) $this->is_approved;
    }

    /**
     * Whether the save in progress changes what the public sees: the review became
     * or stopped being approved, or an approved review was edited.
     * Only meaningful inside the `saved` event (getDirty() is still the written set).
     */
    protected function changesPublicReviews(): bool
    {
        return $this->isDirty('is_approved') || ($this->is_approved && $this->isDirty());
    }

    protected function refreshProductRating(): void
    {
        Product::query()->find($this->product_id)?->refreshRating();
    }
}
