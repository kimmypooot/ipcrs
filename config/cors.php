<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/public/*'],  // none yet; kept so a public feed needs only a route

    'allowed_methods' => ['GET'],

    // Origins allowed to read a public feed from the browser.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('PUBLIC_API_ORIGINS', 'https://cscro8.com'))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
