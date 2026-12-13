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

    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['*'], // در محیط توسعه برای دسترسی راحت فرانت
    'allowed_headers' => ['*'],

];

// return [

//     'paths' => ['api/*', 'sanctum/csrf-cookie'],

//     'allowed_methods' => ['*'],

//     // دامنه‌های فرانت که اجازه دریافت اطلاعات دارند:
//     'allowed_origins' => [
//         'https://vizotag.ir',
//         'https://www.vizotag.ir',
//         'http://localhost:3000',
//         'http://localhost:5173',
//     ],

//     'allowed_origins_patterns' => [],

//     'allowed_headers' => ['*'],

//     'exposed_headers' => [],

//     'max_age' => 86400,

//     'supports_credentials' => true,

// ];