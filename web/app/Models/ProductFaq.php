<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use Database\Factories\ProductFaqFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Editorial question & answer shown on the product page (and as FAQ schema).
 */
class ProductFaq extends Model
{
    /** @use HasFactory<ProductFaqFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'product_id',
        'question',
        'answer',
        'sort_order',
    ];

    protected $attributes = [
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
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
}
