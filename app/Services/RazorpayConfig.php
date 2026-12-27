<?php

namespace App\Services;

use App\Models\SiteSetting;

/**
 * Single source of truth for active Razorpay mode ('test' or 'live').
 * Admin dashboard toggle persists `razorpayMode` inside `site_settings` (`store_settings`),
 * falling back to `RAZORPAY_MODE` from backend `.env`.
 */
class RazorpayConfig
{
    public static function isPlaceholder(?string $val): bool
    {
        $trimmed = trim((string) $val);

        return $trimmed === '' || str_contains($trimmed, 'DUMMY') || str_contains($trimmed, 'YOUR_');
    }

    /**
     * @return array{mode:string,key_id:string,key_secret:string,webhook_secret:string,test_configured:bool,live_configured:bool}
     */
    public static function active(): array
    {
        $settings = SiteSetting::getSettings();
        $envDefault = strtolower(trim((string) env('RAZORPAY_MODE', 'test'))) === 'live' ? 'live' : 'test';
        $rawMode = strtolower(trim((string) ($settings['razorpayMode'] ?? $envDefault)));
        $mode = $rawMode === 'live' ? 'live' : 'test';

        $testKeyId = (string) (env('RAZORPAY_TEST_KEY_ID') ?: env('RAZORPAY_KEY_ID') ?: '');
        $testKeySecret = (string) (env('RAZORPAY_TEST_KEY_SECRET') ?: env('RAZORPAY_KEY_SECRET') ?: '');
        $testWebhook = (string) (env('RAZORPAY_TEST_WEBHOOK_SECRET') ?: env('RAZORPAY_WEBHOOK_SECRET') ?: '');

        $liveKeyId = (string) (env('RAZORPAY_LIVE_KEY_ID') ?: '');
        $liveKeySecret = (string) (env('RAZORPAY_LIVE_KEY_SECRET') ?: '');
        $liveWebhook = (string) (env('RAZORPAY_LIVE_WEBHOOK_SECRET') ?: env('RAZORPAY_WEBHOOK_SECRET') ?: '');

        $testConfigured = ! self::isPlaceholder($testKeyId) && ! self::isPlaceholder($testKeySecret);
        $liveConfigured = ! self::isPlaceholder($liveKeyId) && ! self::isPlaceholder($liveKeySecret);

        return [
            'mode' => $mode,
            'key_id' => $mode === 'live' ? $liveKeyId : $testKeyId,
            'key_secret' => $mode === 'live' ? $liveKeySecret : $testKeySecret,
            'webhook_secret' => $mode === 'live' ? $liveWebhook : $testWebhook,
            'test_configured' => $testConfigured,
            'live_configured' => $liveConfigured,
        ];
    }
}
