<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Purchasable variant of a product (colour, capacity…) with its own price.
 */
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'product_id',
        'name',
        'sku',
        'price',
        'list_price',
        'stock_qty',
        'is_default',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'is_default' => false,
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'list_price' => 'integer',
            'stock_qty' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }
}
