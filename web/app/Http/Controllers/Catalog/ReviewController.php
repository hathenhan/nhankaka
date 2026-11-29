<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Review submission (`reviews.store`).
 *
 * Kernel stub: the **catalog** module implements this controller.
 */
class ReviewController extends Controller
{
    public function store(Request $request, Product $product): Response
    {
        abort(501, 'Not implemented yet');
    }
}
