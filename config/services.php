<?php

return [
    'google' => [
        'client_ids' => array_values(array_filter(array_map('trim', explode(',', env('GOOGLE_OAUTH_CLIENT_IDS', ''))))),
    ],
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-1.5-flash'),
    ],
];
