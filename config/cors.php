<?php

/*
| Which websites may call this API from the browser.
| Set CORS_ALLOWED_ORIGINS in .env, with commas between addresses, for example:
| CORS_ALLOWED_ORIGINS=https://events.theaditech.com,http://localhost:5173
*/

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,http://127.0.0.1:5173'))
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // Lets the browser read the file name of downloads (certificate, QR, exports)
    'exposed_headers' => ['Content-Disposition'],

    'max_age' => 0,

    // Login uses a Bearer token, not cookies
    'supports_credentials' => false,
];