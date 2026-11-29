<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Category listing, called by SlugController (no route of its own).
 * `$category` is a root or a child; `$mode` is "sale" or "rental" (rental: roots only).
 *
 * Kernel stub: the **catalog** module implements this controller.
 */
class CategoryController extends Controller
{
    public function show(Request $request, Category $category, string $mode): Response
    {
        abort(501, 'Not implemented yet');
    }
}
