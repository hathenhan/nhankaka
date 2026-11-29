<?php

namespace App\Models\Pivots;

use App\Models\Concerns\BustsPageCache;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivot row of `product_compatibilities` (e.g. battery ↔ forklift). A model so that
 * linking or unlinking products invalidates the cached product and finder pages.
 */
class ProductCompatibility extends Pivot
{
    use BustsPageCache;

    protected $table = 'product_compatibilities';

    public $timestamps = false;
}
