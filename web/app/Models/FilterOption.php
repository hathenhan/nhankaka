<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use App\Models\Pivots\FilterOptionProduct;
use Database\Factories\FilterOptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One selectable value of a filter group ("Con lăn 4D"); `slug` is the query-string value.
 */
class FilterOption extends Model
{
    /** @use HasFactory<FilterOptionFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'filter_group_id',
        'name',
        'slug',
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
     * @return BelongsTo<FilterGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(FilterGroup::class, 'filter_group_id');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'filter_option_product')
            ->using(FilterOptionProduct::class);
    }
}
