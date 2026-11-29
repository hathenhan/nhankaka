<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Product question submission (`questions.store`).
 *
 * Kernel stub: the **catalog** module implements this controller.
 */
class QuestionController extends Controller
{
    public function store(Request $request, Product $product): Response
    {
        abort(501, 'Not implemented yet');
    }
}
