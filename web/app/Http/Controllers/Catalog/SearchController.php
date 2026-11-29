<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Search results page (`catalog.search`) and JSON suggestions (`catalog.suggest`).
 *
 * Kernel stub: the **catalog** module implements this controller.
 */
class SearchController extends Controller
{
    public function index(Request $request): Response
    {
        abort(501, 'Not implemented yet');
    }

    public function suggest(Request $request): Response
    {
        abort(501, 'Not implemented yet');
    }
}
