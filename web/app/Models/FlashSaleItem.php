<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use Database\Factories\FlashSaleItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sale price of one product inside a flash sale, optionally limited in quantity.
 */
class FlashSaleItem extends Model
{
    /** @use HasFactory<FlashSaleItemFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'flash_sale_id',
        'product_id',
        'sale_price',
        'quantity_limit',
        'sold_count',
    ];

    protected $attributes = [
        'sold_count' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sale_price' => 'integer',
            'quantity_limit' => 'integer',
            'sold_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FlashSale, $this>
     */
    public function flashSale(): BelongsTo
    {
        return $this->belongsTo(FlashSale::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Units still available at the sale price; null means unlimited.
     */
    public function remainingQuantity(): ?int
    {
        return $this->quantity_limit === null
            ? null
            : max(0, $this->quantity_limit - $this->sold_count);
    }

    public function isSoldOut(): bool
    {
        return $this->remainingQuantity() === 0;
    }
}
