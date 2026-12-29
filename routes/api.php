<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AdminAiController;
use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AdminInboxController;
use App\Http\Controllers\Api\V1\AdminJournalAiController;
use App\Http\Controllers\Api\V1\AdminJournalController;
use App\Http\Controllers\Api\V1\AdminProductController;
use App\Http\Controllers\Api\V1\AdminResearchController;
use App\Http\Controllers\Api\V1\AdminUiController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\MetricsController;
use App\Http\Controllers\Api\V1\OrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('e2ee')->group(function () {
    // Public Catalog, Previews, UI Config, Menus, Blog & Freebies
    Route::get('/catalog', [CatalogController::class, 'index']);
    Route::get('/ui-config', [AdminUiController::class, 'publicUiConfig']);
    Route::get('/menus', [AdminUiController::class, 'publicMenus']);
    Route::get('/blog', [AdminJournalController::class, 'publicIndex']);
    Route::get('/blog/{slug}', [AdminJournalController::class, 'publicShow']);
    Route::post('/blog/{slug}/event', [AdminJournalController::class, 'recordEvent'])->middleware('throttle:30,1');
    Route::post('/metrics/hit', [MetricsController::class, 'recordHit'])->middleware('throttle:60,1');
    Route::get('/products/{slug}', [CatalogController::class, 'showProduct']);
    Route::get('/previews/{slug}/{page}', [CatalogController::class, 'preview']);
    Route::post('/freebies/{slug}/unlock', [CatalogController::class, 'unlockFreebie'])->middleware('throttle:20,1');
    Route::get('/freebies/{slug}/download', [CatalogController::class, 'downloadFreebie'])->name('api.v1.freebies.download');

    // Public Lead Capture, Support Tickets & Review Reporting
    Route::post('/leads', [CatalogController::class, 'submitLead'])->middleware('throttle:20,1');
    Route::post('/tickets', [CatalogController::class, 'submitTicket'])->middleware('throttle:15,1');
    Route::post('/products/{productId}/reviews', [CatalogController::class, 'submitReview'])->middleware('throttle:10,1');
    Route::post('/products/{productId}/reviews/{reviewId}/report', [CatalogController::class, 'reportReview'])->middleware('throttle:20,1');

    // Auth & Demo Auth
    Route::get('/auth/public-key', [AuthController::class, 'publicKey']);
    Route::get('/auth/status', [AuthController::class, 'status']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::get('/auth/verify-email', [AuthController::class, 'verifyEmail'])->name('api.v1.auth.verify-email');
    Route::post('/auth/resend-verification', [AuthController::class, 'resendVerification'])->middleware(['auth:sanctum', 'throttle:3,1']);
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:10,1');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    Route::post('/auth/demo-login', [AuthController::class, 'demoLogin'])->middleware('throttle:10,1');
    Route::post('/auth/demo-google', [AuthController::class, 'demoGoogle'])->middleware('throttle:10,1');
    Route::get('/auth/google/url', [AuthController::class, 'googleUrl']);
    Route::get('/auth/google/callback', [AuthController::class, 'googleCallback']);
    Route::post('/auth/google/exchange', [AuthController::class, 'googleExchange'])->middleware('throttle:20,1');

    // Admin Auth
    Route::post('/auth/admin/setup', [AuthController::class, 'adminSetup'])->middleware('throttle:5,1');
    Route::post('/auth/admin/login', [AuthController::class, 'adminLogin'])->middleware('throttle:10,1');

    // Payments & Razorpay Webhook
    Route::get('/payments/config', [OrderController::class, 'paymentConfig']);
    Route::get('/coupons/welcome', [OrderController::class, 'welcomeCoupon']);
    Route::post('/coupons/welcome/claim', [OrderController::class, 'claimWelcomeCoupon'])->middleware('throttle:10,1');
    Route::post('/coupons/validate', [OrderController::class, 'validateCoupon'])->middleware('throttle:30,1');
    Route::post('/webhooks/razorpay', [OrderController::class, 'webhookRazorpay']);

    // Authenticated Customer Routes (Sanctum)
    Route::middleware('auth:sanctum')->group(function () {
        Route::patch('/account/profile', [AccountController::class, 'updateProfile'])->middleware('throttle:20,1');
        Route::post('/account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:10,1');
        Route::post('/account/deletion-request', [AccountController::class, 'requestDeletion'])->middleware('throttle:5,1');

        Route::post('/freebies/{slug}/claim', [OrderController::class, 'claimFreebieProduct'])->middleware('throttle:15,1');
        Route::post('/orders/checkout', [OrderController::class, 'checkout'])->middleware('throttle:20,1');
        Route::post('/orders/{orderId}/verify-payment', [OrderController::class, 'verifyPayment'])->middleware('throttle:20,1');
        Route::get('/orders/mine', [OrderController::class, 'mine'])->middleware('throttle:60,1');
        Route::get('/downloads/{token}', [OrderController::class, 'download'])->middleware('throttle:30,1');
    });

    // Protected Admin Routes (Sanctum + Admin Middleware)
    Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
        Route::get('/overview', [AdminController::class, 'overview']);
        Route::get('/analytics', [AdminController::class, 'analytics']);
        Route::get('/metrics/seo-performance', [MetricsController::class, 'summary']);

        // Products & Uploads
        Route::post('/products', [AdminProductController::class, 'store']);
        Route::patch('/products/{id}', [AdminProductController::class, 'update']);
        Route::post('/products/{id}/duplicate', [AdminProductController::class, 'duplicate']);
        Route::post('/products/bulk', [AdminProductController::class, 'bulk']);
        Route::delete('/products/{id}', [AdminProductController::class, 'destroy']);

        Route::post('/uploads', [AdminProductController::class, 'upload']);
        Route::get('/uploads/private/{filename}', [AdminProductController::class, 'previewPrivatePdf']);
        Route::delete('/uploads', [AdminProductController::class, 'deleteUpload']);

        // AI Suggest & Assistant
        Route::post('/ai/suggest-from-pdf', [AdminAiController::class, 'suggestFromPdf']);
        Route::post('/ai/generate', [AdminAiController::class, 'generate']);

        // Resumable AI Research Jobs & Product Suggestions (Client-driven — no cron required)
        Route::get('/ai/settings', [AdminResearchController::class, 'settings']);
        Route::put('/ai/settings', [AdminResearchController::class, 'updateSettings']);
        Route::get('/ai/jobs', [AdminResearchController::class, 'jobsIndex']);
        Route::get('/ai/jobs/{uuid}', [AdminResearchController::class, 'showJob']);
        Route::post('/ai/jobs/pdf-suggest', [AdminResearchController::class, 'createPdfSuggestJob'])->middleware('throttle:15,1');
        Route::post('/ai/jobs/product-ideas', [AdminResearchController::class, 'createProductIdeasJob'])->middleware('throttle:10,1');
        Route::post('/ai/jobs/{uuid}/advance', [AdminResearchController::class, 'advanceJob'])->middleware('throttle:60,1');
        Route::post('/ai/jobs/{uuid}/retry', [AdminResearchController::class, 'retryJob']);
        Route::post('/ai/jobs/{uuid}/cancel', [AdminResearchController::class, 'cancelJob']);
        Route::get('/ai/reports', [AdminResearchController::class, 'reportsIndex']);
        Route::delete('/ai/reports/{uuid}', [AdminResearchController::class, 'deleteReport']);

        // Coupons, Customers, Leads, Tickets, Reviews, Orders, Settings, SEO
        Route::post('/coupons', [AdminController::class, 'createCoupon']);
        Route::patch('/coupons/{code}', [AdminController::class, 'updateCoupon']);
        Route::delete('/coupons/{code}', [AdminController::class, 'deleteCoupon']);

        Route::post('/customers', [AdminController::class, 'createCustomer']);
        Route::patch('/customers/{id}', [AdminController::class, 'updateCustomer']);
        Route::delete('/customers/{id}', [AdminController::class, 'deleteCustomer']);

        Route::delete('/leads/{id}', [AdminController::class, 'deleteLead']);

        Route::patch('/tickets/{id}', [AdminController::class, 'updateTicket']);
        Route::delete('/tickets/{id}', [AdminController::class, 'deleteTicket']);

        Route::patch('/products/{id}/reviews/{reviewId}', [AdminController::class, 'updateReview']);
        Route::delete('/products/{id}/reviews/{reviewId}', [AdminController::class, 'deleteReview']);

        Route::post('/orders/sync-razorpay', [AdminController::class, 'syncRazorpayOrders']);
        Route::post('/orders/{id}/refund', [AdminController::class, 'refundOrder']);
        Route::post('/orders/{id}/reset-downloads', [AdminController::class, 'resetOrderDownloads']);

        // Razorpay Payment Mode Toggle (TEST <-> LIVE)
        Route::get('/payment-mode', function () {
            $rzp = \App\Services\RazorpayConfig::active();
            return response()->json([
                'mode' => $rzp['mode'],
                'testConfigured' => $rzp['test_configured'],
                'liveConfigured' => $rzp['live_configured'],
            ]);
        });
        Route::post('/payment-mode', function (\Illuminate\Http\Request $request) {
            $data = $request->validate([
                'mode' => ['required', 'in:test,live'],
            ]);
            $rzp = \App\Services\RazorpayConfig::active();
            $target = $data['mode'];

            if ($target === 'live' && ! $rzp['live_configured']) {
                return response()->json([
                    'error' => 'Live Razorpay keys are not configured in backend .env (RAZORPAY_LIVE_KEY_ID / RAZORPAY_LIVE_KEY_SECRET).',
                ], 422);
            }
            if ($target === 'test' && ! $rzp['test_configured']) {
                return response()->json([
                    'error' => 'Test Razorpay keys are not configured in backend .env (RAZORPAY_TEST_KEY_ID / RAZORPAY_TEST_KEY_SECRET).',
                ], 422);
            }

            $current = \App\Models\SiteSetting::getSettings();
            $previous = $rzp['mode'];
            $current['razorpayMode'] = $target;
            \App\Models\SiteSetting::updateOrCreate(
                ['key' => 'store_settings'],
                ['value' => $current]
            );
            \App\Models\ActivityLog::record(
                'Payments',
                'Admin switched Razorpay payment mode: ' . strtoupper($previous) . ' -> ' . strtoupper($target)
            );

            return response()->json([
                'ok' => true,
                'mode' => $target,
                'testConfigured' => $rzp['test_configured'],
                'liveConfigured' => $rzp['live_configured'],
                'message' => 'Payment mode switched to ' . strtoupper($target) . '!',
            ]);
        });

        // Support Mail Inbox (Hostinger IMAP/SMTP — zero ext-imap dependency)
        Route::get('/inbox', [AdminInboxController::class, 'index']);
        Route::get('/inbox/{uid}', [AdminInboxController::class, 'show'])->whereNumber('uid');
        Route::post('/inbox/send', [AdminInboxController::class, 'send'])->middleware('throttle:20,1');

        Route::patch('/settings', [AdminController::class, 'updateSettings']);
        Route::get('/ui-config', [AdminUiController::class, 'showUiConfig']);
        Route::put('/ui-config', [AdminUiController::class, 'updateUiConfig']);
        Route::get('/menus', [AdminUiController::class, 'showMenus']);
        Route::put('/menus', [AdminUiController::class, 'updateMenus']);

        Route::get('/posts', [AdminJournalController::class, 'index']);
        Route::post('/posts', [AdminJournalController::class, 'store']);
        Route::patch('/posts/{id}', [AdminJournalController::class, 'update']);
        Route::delete('/posts/{id}', [AdminJournalController::class, 'destroy']);
        Route::post('/posts/{id}/restore', [AdminJournalController::class, 'restore']);
        Route::get('/posts/{id}/versions', [AdminJournalController::class, 'listVersions']);
        Route::post('/posts/{id}/versions/{versionId}/restore', [AdminJournalController::class, 'restoreVersion']);

        // AI Journal Writer (admin only, rate limited, spend-limit guarded)
        Route::post('/journal-ai/topics', [AdminJournalAiController::class, 'topics'])->middleware('throttle:10,1');
        Route::post('/journal-ai/generate', [AdminJournalAiController::class, 'generate'])->middleware('throttle:6,1');
        Route::post('/journal-ai/regenerate-field', [AdminJournalAiController::class, 'regenerateField'])->middleware('throttle:15,1');

        Route::get('/trash', [AdminController::class, 'trashIndex']);
        Route::post('/trash/{type}/{id}/restore', [AdminController::class, 'restoreTrash']);

        Route::patch('/seo/{id}', [AdminController::class, 'updateSeo']);
        Route::post('/redirects', [AdminController::class, 'createRedirect']);
        Route::delete('/redirects/{id}', [AdminController::class, 'deleteRedirect']);
        Route::post('/maintenance/purge-demo', [AdminController::class, 'purgeDemo']);
    });
});
