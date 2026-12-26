<?php

$frontendUrl = rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/');
$appUrl = rtrim((string) env('APP_URL', 'http://127.0.0.1:8000'), '/');
$extraOrigins = array_filter(array_map(
    static fn (string $origin) => rtrim(trim($origin), '/'),
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
));

$localOriginPatterns = env('APP_ENV', 'production') === 'local'
    ? ['#^https?://(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$#']
    : [];

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_unique(array_filter([
        $frontendUrl,
        $appUrl,
        'http://localhost:3000',
        'http://127.0.0.1:3000',
        ...$extraOrigins,
    ]))),

    'allowed_origins_patterns' => $localOriginPatterns,

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 600,

    'supports_credentials' => true,
];
