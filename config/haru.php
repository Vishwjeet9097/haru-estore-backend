<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
    'cors_allowed_origins' => env('CORS_ALLOWED_ORIGINS', ''),
    'demo_mode' => filter_var(env('APP_DEMO_MODE', true), FILTER_VALIDATE_BOOL),
    'demo_bypass_email' => env('DEMO_BYPASS_EMAIL', 'demo@harupaper.in'),
    'admin_passcode' => env('ADMIN_PASSCODE'),
    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
    ],
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
    ],
    'uploads' => [
        'max_pdf_kb' => 51200, // 50 MB
        'max_image_kb' => 15360, // 15 MB
    ],
];
