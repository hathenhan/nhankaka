<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Product detail page, called by SlugController (no route of its own).
 * `$mode` is "sale" or "rental" (rental-first buy box, self-canonical).
 *
 * Kernel stub: the **catalog** module implements this controller.
 */
class ProductController extends Controller
{
    public function show(Request $request, Product $product, string $mode): Response
    {
        abort(501, 'Not implemented yet');
    }
}
