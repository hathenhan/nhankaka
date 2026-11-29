<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use Carbon\CarbonInterface;
use Database\Factories\FlashSaleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A time-boxed promotion; its items carry the sale price per product.
 * Running means: active, started, and not yet ended (`ends_at` is exclusive).
 */
class FlashSale extends Model
{
    /** @use HasFactory<FlashSaleFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'name',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<FlashSaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(FlashSaleItem::class);
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'flash_sale_items')
            ->withPivot(['sale_price', 'quantity_limit', 'sold_count'])
            ->withTimestamps();
    }

    public function scopeRunning(Builder $query, ?CarbonInterface $now = null): void
    {
        $now ??= now();

        $query->where($query->qualifyColumn('is_active'), true)
            ->where($query->qualifyColumn('starts_at'), '<=', $now)
            ->where($query->qualifyColumn('ends_at'), '>', $now);
    }

    public function scopeUpcoming(Builder $query, ?CarbonInterface $now = null): void
    {
        $query->where($query->qualifyColumn('is_active'), true)
            ->where($query->qualifyColumn('starts_at'), '>', $now ?? now());
    }

    public function isRunning(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->is_active
            && $this->starts_at !== null
            && $this->ends_at !== null
            && $this->starts_at->lte($now)
            && $this->ends_at->gt($now);
    }
}
