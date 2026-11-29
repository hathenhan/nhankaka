<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\LlmsTxt;
use Illuminate\Http\Response;

/**
 * `/llms.txt`; see {@see LlmsTxt}.
 */
class LlmsController extends Controller
{
    public function __invoke(LlmsTxt $llms): Response
    {
        return response($llms->render(), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
