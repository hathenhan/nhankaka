<?php

/*
|--------------------------------------------------------------------------
| Toshiko CRM
|--------------------------------------------------------------------------
|
| Orders, leads and quote requests are pushed to the CRM by queued jobs
| (App\Services\Crm\ToshikoCrmClient). Nothing is sent unless CRM_ENABLED=true.
| The password may also be stored encrypted in the admin settings.
|
*/

return [

    'enabled' => (bool) env('CRM_ENABLED', false),

    'base_url' => rtrim((string) env('TOSHIKO_CRM_BASE_URL', 'https://crm.toshiko.vn'), '/'),

    'email' => env('TOSHIKO_CRM_EMAIL'),

    'password' => env('TOSHIKO_CRM_PASSWORD'),

    // Value of the "Source" field of records created from this site.
    'source' => env('TOSHIKO_CRM_SOURCE', 'WEB'),

    // HTTP timeout in seconds.
    'timeout' => (int) env('TOSHIKO_CRM_TIMEOUT', 30),

    // Seconds the bearer token is cached before logging in again.
    'token_ttl' => (int) env('TOSHIKO_CRM_TOKEN_TTL', 3600),

];
