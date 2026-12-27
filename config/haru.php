<?php

$razorpayMode = strtolower(trim((string) env('RAZORPAY_MODE', 'test'))) === 'live' ? 'live' : 'test';

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
    'storefront_url' => rtrim((string) env('STOREFRONT_URL', 'https://vishuestore.com'), '/'),
    'admin_email' => env('ADMIN_NOTIFICATION_EMAIL', 'info.vishwjeetkumar@gmail.com'),
    'cors_allowed_origins' => env('CORS_ALLOWED_ORIGINS', ''),
    'demo_mode' => filter_var(env('APP_DEMO_MODE', true), FILTER_VALIDATE_BOOL),
    'demo_bypass_email' => env('DEMO_BYPASS_EMAIL', 'demo@harupaper.in'),
    'admin_passcode' => env('ADMIN_PASSCODE'),
    'razorpay' => [
        'mode' => $razorpayMode,
        'key_id' => $razorpayMode === 'live'
            ? (env('RAZORPAY_LIVE_KEY_ID') ?: env('RAZORPAY_KEY_ID'))
            : (env('RAZORPAY_TEST_KEY_ID') ?: env('RAZORPAY_KEY_ID')),
        'key_secret' => $razorpayMode === 'live'
            ? (env('RAZORPAY_LIVE_KEY_SECRET') ?: env('RAZORPAY_KEY_SECRET'))
            : (env('RAZORPAY_TEST_KEY_SECRET') ?: env('RAZORPAY_KEY_SECRET')),
        'webhook_secret' => $razorpayMode === 'live'
            ? (env('RAZORPAY_LIVE_WEBHOOK_SECRET') ?: env('RAZORPAY_WEBHOOK_SECRET'))
            : (env('RAZORPAY_TEST_WEBHOOK_SECRET') ?: env('RAZORPAY_WEBHOOK_SECRET')),
    ],
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
    ],
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    ],
    'research' => [
        'fx_api_url' => env('FX_API_URL', 'https://api.frankfurter.app/latest'),
        'default_monthly_limit_inr' => (float) env('AI_MONTHLY_LIMIT_INR', 2000),
        'default_min_price_inr' => (int) env('AI_MIN_PRICE_INR', 49),
    ],
    'uploads' => [
        'max_pdf_kb' => 51200, // 50 MB
        'max_image_kb' => 15360, // 15 MB
    ],
    'support_mail' => [
        'imap_host' => env('SUPPORT_IMAP_HOST', 'imap.hostinger.com'),
        'imap_port' => (int) env('SUPPORT_IMAP_PORT', 993),
        'imap_encryption' => env('SUPPORT_IMAP_ENCRYPTION', 'ssl'),
        'smtp_host' => env('SUPPORT_SMTP_HOST', 'smtp.hostinger.com'),
        'smtp_port' => (int) env('SUPPORT_SMTP_PORT', 465),
        'smtp_encryption' => env('SUPPORT_SMTP_ENCRYPTION', 'ssl'),
        'username' => env('SUPPORT_MAIL_USERNAME', 'support@vishuestore.com'),
        'password' => env('SUPPORT_MAIL_PASSWORD', ''),
    ],
];
