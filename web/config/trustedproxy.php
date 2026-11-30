<?php

/*
 | Reverse proxies whose X-Forwarded-* headers are believed
 | (Illuminate\Http\Middleware\TrustProxies reads `trustedproxy.proxies`).
 |
 | Nothing is trusted by default: with nginx + PHP-FPM on one machine (deploy/nginx.conf)
 | the client address is REMOTE_ADDR and a forwarded header can only come from the
 | visitor, who could otherwise pick any IP (every per-IP rate limit keys on it) or host.
 |
 | Behind a load balancer or CDN set TRUSTED_PROXIES to its addresses, comma separated
 | (IPs or CIDR ranges, e.g. "10.0.0.0/8,172.16.0.0/12"). "*" trusts whatever connects to
 | PHP: only safe when the application is reachable through the proxy alone and the proxy
 | overwrites (not appends to) X-Forwarded-For.
 */

$proxies = trim((string) env('TRUSTED_PROXIES', ''));

return [

    'proxies' => match (true) {
        $proxies === '' => null,
        $proxies === '*' => '*',
        default => array_values(array_filter(array_map('trim', explode(',', $proxies)))),
    },

];
