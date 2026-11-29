<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * View counter beacon (`products.view`): page-cached product pages report a view
 * through this POST; answers 204.
 *
 * Kernel stub: the **catalog** module implements this controller.
 */
class ProductViewController extends Controller
{
    public function __invoke(Request $request, Product $product): Response
    {
        abort(501, 'Not implemented yet');
    }
}
