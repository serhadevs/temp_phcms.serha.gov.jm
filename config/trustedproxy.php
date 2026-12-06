<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | IP addresses or CIDR ranges of the reverse proxy / load balancer that
    | sits in front of the app in production, comma separated, e.g.
    | TRUSTED_PROXIES=10.0.0.5,10.0.1.0/24
    |
    | Only requests arriving from these addresses may set X-Forwarded-*
    | headers. Leave unset when no proxy is in front of the app.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
