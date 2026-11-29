<?php

namespace App\Models\Pivots;

use App\Models\Concerns\BustsPageCache;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivot row of `filter_option_product`. A model (rather than a bare table) so that
 * attaching or detaching a filter option invalidates the cached listings.
 */
class FilterOptionProduct extends Pivot
{
    use BustsPageCache;

    protected $table = 'filter_option_product';

    public $timestamps = false;
}
