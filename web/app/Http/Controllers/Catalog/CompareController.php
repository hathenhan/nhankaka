<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Product comparison kept in the session (`compare.*`): at most 3 products of one root category.
 *
 * Kernel stub: the **catalog** module implements this controller.
 */
class CompareController extends Controller
{
    public function show(Request $request): Response
    {
        abort(501, 'Not implemented yet');
    }

    public function add(Request $request): Response
    {
        abort(501, 'Not implemented yet');
    }

    public function remove(Request $request): Response
    {
        abort(501, 'Not implemented yet');
    }

    public function clear(Request $request): Response
    {
        abort(501, 'Not implemented yet');
    }

    public function status(Request $request): Response
    {
        abort(501, 'Not implemented yet');
    }
}
