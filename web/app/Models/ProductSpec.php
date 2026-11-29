<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use Database\Factories\ProductSpecFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the technical specification table ("Công suất" => "150W").
 */
class ProductSpec extends Model
{
    /** @use HasFactory<ProductSpecFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'product_id',
        'group_name',
        'label',
        'value',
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
