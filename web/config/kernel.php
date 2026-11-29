<?php

/*
 | Settings of the HTTP kernel (app/Providers/AppServiceProvider.php,
 | app/Http/Middleware). Read through config() so they survive `config:cache`.
 */

return [

    /*
     | Directory under public/ that holds the Vite build. Several developers (or
     | agents) can build assets side by side by giving each checkout its own
     | VITE_BUILD_DIRECTORY, e.g. "build-alice"; vite.config.js reads the same
     | variable. Empty = the default "build".
     */
    'vite_build_directory' => env('VITE_BUILD_DIRECTORY'),

    /*
     | Attribution capture (App\Http\Middleware\CaptureAttribution): how long a
     | captured click is considered the source of an order or lead.
     */
    'attribution' => [
        'session_key' => 'attribution',
        'max_length' => 255,
    ],

    /*
     | Redirect lookup (App\Http\Middleware\ApplyRedirects) and root-slug map
     | (App\Support\Routing\SlugResolver): seconds a cached map lives. The maps are
     | keyed by the page-cache version, so an edit shows up at once; the TTL only
     | cleans up maps of old versions.
     */
    'map_ttl' => (int) env('KERNEL_MAP_TTL', 3600),

];
