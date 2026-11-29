<?php

namespace App\Models\Pivots;

use App\Models\Concerns\BustsPageCache;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivot row of `category_product`: an extra category a product is listed in, on
 * top of its own category (`products.category_id`). A model so that attaching or
 * detaching invalidates the cached listings.
 */
class CategoryProduct extends Pivot
{
    use BustsPageCache;

    protected $table = 'category_product';

    public $timestamps = false;
}
