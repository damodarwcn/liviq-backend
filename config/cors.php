<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'docs/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_unique(array_merge([
        'http://localhost:3000',
        'http://localhost:3001',
        'http://localhost:3002',
        'http://localhost:3003',
        'http://localhost:3004',
        'http://127.0.0.1:3000',
        'http://127.0.0.1:3001',
        'http://127.0.0.1:3002',
        'https://prajwalwcn-liviqsuperadmin.vercel.app',
        'https://liviq-business.netlify.app',
        'https://liviq-agencies.vercel.app/'
    ], array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))))),

    'allowed_origins_patterns' => [
        '#^https://.*\.vercel\.app$#',
    ],
 
    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,
];
