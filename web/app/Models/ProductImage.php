<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use App\Models\Concerns\ResolvesImageUrls;
use Database\Factories\ProductImageFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gallery image. `path` is relative to the `public` disk or an absolute http(s) URL.
 *
 * @property-read string|null $url
 */
class ProductImage extends Model
{
    /** @use HasFactory<ProductImageFactory> */
    use BustsPageCache, HasFactory, ResolvesImageUrls;

    /**
     * Width used by the `url` accessor (product gallery).
     */
    public const GALLERY_WIDTH = 1200;

    protected $fillable = [
        'product_id',
        'path',
        'alt',
        'sort_order',
        'is_primary',
    ];

    protected $attributes = [
        'sort_order' => 0,
        'is_primary' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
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
     * @return Attribute<string|null, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->urlFor(self::GALLERY_WIDTH));
    }

    public function urlFor(int $width): ?string
    {
        return self::resolveImageUrl($this->path, $width);
    }
}
