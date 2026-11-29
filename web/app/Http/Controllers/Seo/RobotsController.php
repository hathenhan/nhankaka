<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\RobotsTxt;
use Illuminate\Http\Response;

/**
 * `/robots.txt`, generated from the `seo.index_site` setting; see {@see RobotsTxt}.
 */
class RobotsController extends Controller
{
    public function __invoke(RobotsTxt $robots): Response
    {
        return response($robots->render(), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
