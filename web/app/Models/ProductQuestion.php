<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use App\Support\Vn;
use Database\Factories\ProductQuestionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Public question on a product page; answers are child rows (`parent_id`),
 * staff answers carry `is_staff`.
 */
class ProductQuestion extends Model
{
    /** @use HasFactory<ProductQuestionFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'product_id',
        'parent_id',
        'customer_id',
        'author_name',
        'phone',
        'email',
        'content',
        'is_approved',
        'is_staff',
    ];

    protected $attributes = [
        'is_approved' => false,
        'is_staff' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_approved' => 'boolean',
            'is_staff' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductQuestion, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<ProductQuestion, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->oldest()->oldest('id');
    }

    /**
     * @return HasMany<ProductQuestion, $this>
     */
    public function approvedReplies(): HasMany
    {
        return $this->replies()->where('is_approved', true);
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

    public function scopeApproved(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_approved'), true);
    }

    /**
     * Top-level questions (not answers).
     */
    public function scopeRoots(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('parent_id'));
    }

    /**
     * Only approved questions and answers are rendered.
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
}
