<?php

$frontendUrl = rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/');
$storefrontUrl = rtrim((string) env('STOREFRONT_URL', 'https://vishuestore.com'), '/');
$appUrl = rtrim((string) env('APP_URL', 'http://127.0.0.1:8000'), '/');
$extraOrigins = array_filter(array_map(
    static fn (string $origin) => rtrim(trim($origin), '/'),
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
));

$localOriginPatterns = env('APP_ENV', 'production') === 'local'
    ? ['#^https?://(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$#']
    : [];

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'storage/*'],

    'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_unique(array_filter([
        $frontendUrl,
        $storefrontUrl,
        $appUrl,
        'https://vishuestore.com',
        'https://www.vishuestore.com',
        'https://vishuestore.in',
        'https://www.vishuestore.in',
        'https://backend.vishuestore.com',
        'http://localhost:3000',
        'http://127.0.0.1:3000',
        'http://localhost:5173',
        'http://127.0.0.1:5173',
        ...$extraOrigins,
    ]))),

    'allowed_origins_patterns' => $localOriginPatterns,

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Content-Disposition'],

    'max_age' => (int) env('CORS_MAX_AGE', 0),

    'supports_credentials' => true,
];
