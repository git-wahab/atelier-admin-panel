<?php

/*
 * The storefront's origins, listed explicitly per environment. No wildcard:
 * these endpoints create orders, and an origin list is the one thing standing
 * between this API and a form on somebody else's site posting to it.
 *
 * CORS does not stop a direct HTTP client — nothing browser-side can — which
 * is why it is one layer of several rather than the defence.
 */
return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],

    /*
     * Comma-separated in the environment, so adding a preview deployment is a
     * configuration change rather than a release.
     */
    'allowed_origins' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('STOREFRONT_ORIGINS', ''))),
    )),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Content-Type', 'X-Requested-With'],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 3600,

    /*
     * There are no cookies on the public API, so there is nothing to send
     * credentials for — and `true` here would forbid the explicit origin list
     * from ever being relaxed safely.
     */
    'supports_credentials' => false,

];
