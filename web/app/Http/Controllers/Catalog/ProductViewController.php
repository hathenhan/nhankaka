<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * View counter beacon (`products.view`, throttled): page-cached product pages
 * report one view per page view from JavaScript. The counter is bumped with a
 * query-builder increment, so neither `updated_at` nor the page cache changes.
 */
class ProductViewController extends Controller
{
    public function __invoke(Request $request, Product $product): Response
    {
        // Only storefront-visible products count; one UPDATE, no model events.
        Product::query()->active()->whereKey($product->getKey())->toBase()->increment('view_count');

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
