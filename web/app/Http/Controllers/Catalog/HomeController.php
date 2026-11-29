<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Home page (`catalog.home`).
 *
 * Kernel stub: the **catalog** module implements this controller.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort(501, 'Not implemented yet');
    }
}
