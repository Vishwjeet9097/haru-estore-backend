<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\CrmCustomer;
use App\Models\DownloadGrant;
use App\Models\EmailLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RazorpayWebhook;
use App\Services\HaruMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrderController extends Controller
{
    private function isPlaceholderKey(string $val): bool
    {
        $trimmed = trim($val);

        return $trimmed === '' || str_contains($trimmed, 'DUMMY') || str_contains($trimmed, 'YOUR_');
    }

    private function hasLiveRazorpay(): bool
    {
        $demoMode = (bool) config('haru.demo_mode');
        $rzp = \App\Services\RazorpayConfig::active();

        return ! $demoMode && ! $this->isPlaceholderKey($rzp['key_id']) && ! $this->isPlaceholderKey($rzp['key_secret']);
    }

    public function paymentConfig(): JsonResponse
    {
        $demoMode = (bool) config('haru.demo_mode');
        $rzp = \App\Services\RazorpayConfig::active();
        $hasLive = $this->hasLiveRazorpay();

        return response()->json([
            'mode' => $hasLive ? 'razorpay' : 'demo_bypass',
            'gatewayEnv' => $rzp['mode'],
            'keyId' => $hasLive ? $rzp['key_id'] : 'rzp_test_DUMMY_KEY_ID',
            'demoBypassAllowed' => ! $hasLive,
            'demoEmail' => $demoMode ? config('haru.demo_bypass_email') : null,
        ]);
    }

    public function welcomeCoupon(): JsonResponse
    {
        $coupon = Coupon::where('is_welcome', true)
            ->where('active', true)
            ->latest()
            ->first();

        if (! $coupon) {
            return response()->json(['coupon' => null]);
        }

        return response()->json([
            'coupon' => [
                'code' => $coupon->code,
                'discountPercent' => (int) $coupon->discount_percent,
                'minOrder' => (int) $coupon->min_order,
                'description' => $coupon->description ?: "Save {$coupon->discount_percent}% on your very first order at Vishu eStore.",
                'endsAt' => $coupon->ends_at?->toIso8601String(),
            ],
        ]);
    }

    public function claimWelcomeCoupon(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:30'],
            'countryCode' => ['nullable', 'string', 'max:10'],
        ]);

        $email = isset($data['email']) ? strtolower(trim($data['email'])) : '';
        $rawPhone = isset($data['phone']) ? preg_replace('/[^0-9]/', '', $data['phone']) : '';
        $countryCode = trim((string) ($data['countryCode'] ?? '+91'));

        if ($email === '' && strlen($rawPhone) < 6) {
            return response()->json([
                'error' => 'Please enter a valid email address or phone number to claim your welcome gift.',
            ], 422);
        }

        if ($email !== '' && \App\Services\DisposableEmailGuard::isDisposable($email)) {
            return response()->json([
                'error' => \App\Services\DisposableEmailGuard::rejectionMessage(),
                'reasonCode' => 'disposable_email',
            ], 422);
        }

        $coupon = Coupon::where('is_welcome', true)->where('active', true)->latest()->first();
        if (! $coupon) {
            return response()->json(['error' => 'No active welcome coupon right now.'], 404);
        }

        $fullPhone = $rawPhone !== '' ? ($countryCode . $rawPhone) : null;

        // Strictly once per email or phone
        $already = DB::table('welcome_coupon_claims')
            ->where(function ($q) use ($email, $fullPhone) {
                if ($email !== '') {
                    $q->orWhere('email', $email);
                }
                if ($fullPhone !== null) {
                    $q->orWhere('phone', $fullPhone);
                }
            })
            ->exists();

        if ($already) {
            return response()->json([
                'error' => 'Looks like this welcome gift was already claimed with that email or phone number. Each visitor can claim it once!',
                'alreadyClaimed' => true,
            ], 422);
        }

        $sentEmail = false;
        if ($email !== '') {
            $sentEmail = true;
            $couponId = $coupon->id;
            dispatch(static function () use ($email, $couponId) {
                $fresh = Coupon::find($couponId);
                if ($fresh) {
                    app(HaruMailer::class)->sendWelcomeCoupon($email, $fresh);
                }
            })->afterResponse();
        }

        DB::table('welcome_coupon_claims')->insert([
            'coupon_code' => $coupon->code,
            'email' => $email !== '' ? $email : null,
            'phone' => $fullPhone,
            'country_code' => $rawPhone !== '' ? $countryCode : null,
            'ip_address' => $request->ip(),
            'sent_email' => $sentEmail,
            'claimed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ActivityLog::record('Coupons', "Welcome coupon {$coupon->code} claimed by " . ($email ?: $fullPhone));

        return response()->json([
            'coupon' => [
                'code' => $coupon->code,
                'discountPercent' => (int) $coupon->discount_percent,
                'minOrder' => (int) $coupon->min_order,
            ],
            'sentEmail' => $sentEmail,
            'message' => $sentEmail
                ? "Yay! We've sent {$coupon->code} to {$email} — check your inbox (and spam just in case)."
                : "Yay! Your welcome coupon {$coupon->code} is unlocked. Use it once at checkout!",
        ], 201);
    }

    public function validateCoupon(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'subtotal' => ['nullable', 'integer', 'min:0'],
            'productIds' => ['nullable', 'array'],
            'productIds.*' => ['string', 'max:100'],
        ]);

        $normalized = Coupon::normalizeCode($data['code']);
        if ($normalized === '') {
            return response()->json([
                'error' => 'Please enter a coupon code.',
                'reasonCode' => 'empty',
            ], 422);
        }

        $coupon = Coupon::withTrashed()->where('code', $normalized)->first();
        if (! $coupon) {
            return response()->json([
                'error' => "Coupon code \"{$normalized}\" was not found. Please check the spelling and try again.",
                'reasonCode' => 'not_found',
            ], 404);
        }

        $productSubtotals = [];
        $subtotal = (int) ($data['subtotal'] ?? 0);
        if (! empty($data['productIds'])) {
            $ids = array_values(array_unique(array_filter($data['productIds'])));
            $products = Product::whereIn('external_id', $ids)
                ->where('active', true)
                ->where('publish_status', 'published')
                ->get();
            $subtotal = 0;
            foreach ($products as $p) {
                $effectivePrice = $p->sale_price !== null ? (int) $p->sale_price : (int) $p->price;
                $productSubtotals[$p->external_id] = $effectivePrice;
                $subtotal += $effectivePrice;
            }
        }

        $userId = ($request->user('sanctum') ?? $request->user())?->id;
        $eval = $coupon->evaluateForCart($subtotal, $productSubtotals, $userId);
        if (! $eval['ok']) {
            return response()->json([
                'error' => $eval['error'],
                'reasonCode' => $eval['reasonCode'],
            ], $eval['status']);
        }

        return response()->json([
            'coupon' => $coupon->toApiArray(),
            'discount' => $eval['discount'],
            'subtotal' => $subtotal,
            'eligibleSubtotal' => $eval['eligibleSubtotal'],
        ]);
    }

    public function claimFreebieProduct(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        if (\App\Services\DisposableEmailGuard::isDisposable((string) $user->email)) {
            return response()->json([
                'error' => \App\Services\DisposableEmailGuard::rejectionMessage(),
                'reasonCode' => 'disposable_email',
            ], 422);
        }

        $product = Product::where('slug', $slug)
            ->where('active', true)
            ->where('publish_status', 'published')
            ->first();

        if (! $product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        $country = $request->input('country');
        if (! $product->isFreeRightNow(is_string($country) ? $country : null)) {
            return response()->json([
                'error' => 'This product is not currently available as a freebie.',
                'reasonCode' => 'not_free_now',
            ], 422);
        }

        // One claim per user per product — return existing grant if already claimed
        $existingOrder = Order::with(['items', 'downloads'])
            ->where('user_id', $user->id)
            ->where('order_type', 'free')
            ->where('status', 'paid')
            ->whereHas('items', fn ($q) => $q->where('product_id', $product->id))
            ->first();

        if ($existingOrder) {
            return response()->json([
                'alreadyClaimed' => true,
                'order' => $existingOrder->toApiArray(),
                'message' => 'Already in your Library — download it anytime!',
            ], 200);
        }

        $marketingConsent = (bool) $request->boolean('marketingConsent', false);
        $orderNumber = 'FREE-' . now('Asia/Kolkata')->format('Ymd') . '-' . strtoupper(Str::random(4));

        $order = DB::transaction(function () use ($user, $product, $orderNumber, $marketingConsent) {
            $ord = Order::create([
                'external_id' => 'ord-free-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                'order_number' => $orderNumber,
                'user_id' => $user->id,
                'customer_name' => $user->name,
                'customer_email' => $user->email,
                'is_guest' => false,
                'is_demo' => false,
                'subtotal' => 0,
                'discount' => 0,
                'coupon_code' => null,
                'gst_amount' => 0,
                'total' => 0,
                'payment_method' => 'free',
                'razorpay_payment_id' => 'FREE_' . strtoupper(Str::random(10)),
                'razorpay_order_id' => 'free_' . Str::random(10),
                'status' => 'paid',
                'order_type' => 'free',
                'marketing_consent' => $marketingConsent,
            ]);

            OrderItem::create([
                'order_id' => $ord->id,
                'product_id' => $product->id,
                'product_external_id' => $product->external_id,
                'title' => $product->title,
                'price' => 0,
                'quantity' => 1,
                'format' => $product->format,
            ]);

            DownloadGrant::create([
                'token' => 'dl_' . Str::random(32),
                'order_id' => $ord->id,
                'product_id' => $product->id,
                'product_external_id' => $product->external_id,
                'product_title' => $product->title,
                'format' => $product->format,
                'file_size' => $product->file_size ?? '2 MB',
                'expires_at' => now()->addDays(30),
                'max_downloads' => 5,
                'downloads_used' => 0,
                'art' => $product->art ?? 'planner-daily',
            ]);

            $product->increment('free_claims_count');
            ActivityLog::record('Freebies', "Freebie claimed: {$product->title} by {$user->email}");

            return $ord;
        });

        $order->load(['items', 'downloads']);
        $orderId = $order->id;
        $payId = (string) $order->razorpay_payment_id;
        dispatch(static function () use ($orderId, $payId) {
            $fresh = Order::with('items')->find($orderId);
            if ($fresh) {
                app(HaruMailer::class)->sendOrderConfirmation($fresh, $payId);
            }
        })->afterResponse();

        return response()->json([
            'alreadyClaimed' => false,
            'order' => $order->toApiArray(),
            'message' => "Yay! {$product->title} is now in your Library for free.",
        ], 201);
    }

    public function checkout(Request $request): JsonResponse
    {
        $user = $request->user();
        if (\App\Services\DisposableEmailGuard::isDisposable((string) $user->email)) {
            return response()->json([
                'error' => \App\Services\DisposableEmailGuard::rejectionMessage(),
                'reasonCode' => 'disposable_email',
            ], 422);
        }
        if ($user->role !== 'admin' && $user->email_verified_at === null) {
            return response()->json([
                'error' => 'Please verify your email address before completing your purchase. Check your inbox (and spam folder) or click Resend verification email.',
                'reasonCode' => 'email_not_verified',
            ], 403);
        }
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['required', 'string'],
            'couponCode' => ['nullable', 'string', 'max:50'],
            'wantGst' => ['required', 'boolean'],
            'gstin' => ['nullable', 'string', 'max:30'],
            'companyName' => ['nullable', 'string', 'max:160'],
            'billingState' => ['nullable', 'string', 'max:100'],
            'customerName' => ['required', 'string', 'min:2', 'max:120'],
            'ageConfirmed18Plus' => ['accepted'],
            'paymentMethod' => ['required', 'in:upi,card,netbanking,wallet'],
        ]);

        $ids = collect($data['items'])->pluck('productId')->unique()->values()->all();
        $products = Product::whereIn('external_id', $ids)
            ->where('active', true)
            ->where('publish_status', 'published')
            ->get()
            ->keyBy('external_id');

        if ($products->count() !== count($ids)) {
            return response()->json(['error' => 'One or more selected products are unavailable.'], 422);
        }

        $subtotal = 0;
        $paidSubtotal = 0;
        $productSubtotals = [];
        $country = $request->input('country');
        foreach ($ids as $pid) {
            $p = $products[$pid];
            $effectivePrice = $p->effectivePrice(is_string($country) ? $country : null);
            $productSubtotals[$pid] = $effectivePrice;
            $subtotal += $effectivePrice;
            if ($effectivePrice > 0) {
                $paidSubtotal += $effectivePrice;
            }
        }

        $discount = 0;
        $appliedCode = null;
        if (! empty($data['couponCode'])) {
            $normalized = Coupon::normalizeCode($data['couponCode']);
            $coupon = Coupon::withTrashed()->where('code', $normalized)->first();
            if (! $coupon) {
                return response()->json([
                    'error' => "Coupon code \"{$normalized}\" was not found.",
                    'reasonCode' => 'not_found',
                ], 422);
            }
            // Coupons and minimum order strictly apply to PAID items only (mixed cart safe!)
            $eval = $coupon->evaluateForCart($paidSubtotal, array_filter($productSubtotals, fn ($v) => $v > 0), $user->id);
            if (! $eval['ok']) {
                return response()->json([
                    'error' => $eval['error'],
                    'reasonCode' => $eval['reasonCode'],
                ], $eval['status']);
            }
            $discount = $eval['discount'];
            $appliedCode = $coupon->code;
        }

        $taxable = max(0, $paidSubtotal - $discount);
        $gstAmount = $taxable > 0 && $data['wantGst'] ? (int) round($taxable * 0.18) : 0;
        $total = $taxable + $gstAmount;
        $isFreeOrder = ($total === 0);
        $useRazorpay = ! $isFreeOrder && $this->hasLiveRazorpay();
        $orderNumber = 'VISHU-' . now('Asia/Kolkata')->format('Ymd') . '-' . strtoupper(Str::random(4));
        $razorpayOrderId = 'order_' . Str::random(14);

        if ($useRazorpay) {
            if ($total < 1) {
                return response()->json(['error' => 'Order total must be at least ₹1 for online payment.'], 422);
            }

            $rzp = \App\Services\RazorpayConfig::active();
            $keyId = $rzp['key_id'];
            $keySecret = $rzp['key_secret'];
            try {
                $rzpRes = Http::withBasicAuth($keyId, $keySecret)
                    ->acceptJson()
                    ->timeout(15)
                    ->post('https://api.razorpay.com/v1/orders', [
                        'amount' => $total * 100, // paise
                        'currency' => 'INR',
                        'receipt' => $orderNumber,
                        'notes' => [
                            'customer_email' => $user->email,
                        ],
                    ]);

                $rzpJson = $rzpRes->json();
                if (! $rzpRes->successful() || empty($rzpJson['id'])) {
                    Log::error('Razorpay order creation failed', [
                        'status' => $rzpRes->status(),
                        'body' => $rzpJson,
                    ]);
                    $msg = is_array($rzpJson) ? ($rzpJson['error']['description'] ?? 'Could not initialize Razorpay payment.') : 'Could not initialize Razorpay payment.';

                    return response()->json(['error' => $msg], 502);
                }

                $razorpayOrderId = (string) $rzpJson['id'];
            } catch (\Throwable $e) {
                Log::error('Razorpay order creation exception', ['message' => $e->getMessage()]);

                return response()->json(['error' => 'Could not connect to Razorpay. Please try again.'], 502);
            }
        }

        $order = DB::transaction(function () use ($user, $data, $ids, $products, $subtotal, $discount, $appliedCode, $gstAmount, $total, $orderNumber, $razorpayOrderId, $useRazorpay) {
            $order = Order::create([
                'external_id' => 'ord-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                'order_number' => $orderNumber,
                'user_id' => $user->id,
                'customer_name' => strip_tags(trim($data['customerName'])),
                'customer_email' => $user->email,
                'is_guest' => false,
                'is_demo' => ! $useRazorpay,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'coupon_code' => $appliedCode,
                'gst_amount' => $gstAmount,
                'total' => $total,
                'gstin' => $data['wantGst'] ? strtoupper(trim($data['gstin'] ?? '')) : null,
                'company_name' => $data['wantGst'] ? strip_tags(trim($data['companyName'] ?? '')) : null,
                'billing_state' => $data['wantGst'] ? strip_tags(trim($data['billingState'] ?? '')) : null,
                'payment_method' => $data['paymentMethod'],
                'razorpay_order_id' => $razorpayOrderId,
                'status' => 'pending',
            ]);

            foreach ($ids as $pid) {
                $p = $products[$pid];
                $effectivePrice = $p->sale_price !== null ? (int) $p->sale_price : (int) $p->price;
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $p->id,
                    'product_external_id' => $p->external_id,
                    'title' => $p->title,
                    'price' => $effectivePrice,
                    'quantity' => 1,
                    'format' => $p->format,
                ]);
            }

            return $order;
        });

        $order->load(['items', 'downloads']);
        $payload = $order->toApiArray();
        $payload['paymentMode'] = $useRazorpay ? 'razorpay' : 'demo_bypass';

        return response()->json(['order' => $payload], 201);
    }

    public function verifyPayment(Request $request, string $orderExternalId): JsonResponse
    {
        $user = $request->user();
        $order = Order::with(['items.product', 'downloads'])
            ->where('external_id', $orderExternalId)
            ->first();

        if (! $order || ($order->user_id !== $user->id && $user->role !== 'admin')) {
            return response()->json(['error' => 'Order not found.'], 404);
        }

        $data = $request->validate([
            'outcome' => ['required', 'in:success,fail,cancel'],
            'razorpay_payment_id' => ['nullable', 'string'],
            'razorpay_signature' => ['nullable', 'string'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($data['outcome'] !== 'success') {
            $reason = $data['reason'] ?? ($data['outcome'] === 'cancel' ? 'Checkout cancelled by customer.' : 'Payment failed or declined.');
            $this->markOrderFailed($order, $reason);

            return response()->json(['error' => $reason], 402);
        }

        if ($this->hasLiveRazorpay()) {
            $paymentId = (string) ($data['razorpay_payment_id'] ?? '');
            $signature = (string) ($data['razorpay_signature'] ?? '');
            $keySecret = \App\Services\RazorpayConfig::active()['key_secret'];

            if ($paymentId === '' || $signature === '') {
                return response()->json(['error' => 'Missing Razorpay payment verification details.'], 422);
            }

            $expected = hash_hmac('sha256', $order->razorpay_order_id . '|' . $paymentId, $keySecret);
            if (! hash_equals($expected, $signature)) {
                $this->markOrderFailed($order, 'Invalid Razorpay payment signature.');

                return response()->json(['error' => 'Invalid Razorpay payment signature.'], 400);
            }

            // Fetch authoritative payment method (card, upi, netbanking, wallet) from Razorpay
            $realMethod = $this->fetchRazorpayPaymentMethod($paymentId);
            if ($realMethod !== null) {
                $order->payment_method = $realMethod;
                $order->save();
            }
        }

        if ($order->status !== 'paid') {
            $this->markOrderPaid($order, $data['razorpay_payment_id'] ?? ('pay_demo_' . Str::random(10)));
        }

        $order->refresh()->load(['items', 'downloads']);

        return response()->json(['order' => $order->toApiArray()]);
    }

    public function webhookRazorpay(Request $request): JsonResponse
    {
        $secret = \App\Services\RazorpayConfig::active()['webhook_secret'];
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $rawBody = $request->getContent();

        $hasRealSecret = ! empty($secret) && ! str_contains($secret, 'DUMMY');
        if (! $hasRealSecret && ! config('haru.demo_mode')) {
            return response()->json(['error' => 'Webhook verification secret is not configured.'], 401);
        }
        if ($hasRealSecret) {
            $expected = hash_hmac('sha256', $rawBody, $secret);
            if (! hash_equals($expected, $signature)) {
                return response()->json(['error' => 'Invalid webhook signature.'], 401);
            }
        }

        $payload = $request->all();
        $eventId = (string) ($request->header('X-Razorpay-Event-Id') ?: ($payload['event'] ?? 'evt') . '_' . md5($rawBody));

        if (RazorpayWebhook::where('event_id', $eventId)->exists()) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        $rzpOrderId = $payload['payload']['payment']['entity']['order_id']
            ?? $payload['payload']['refund']['entity']['notes']['order_id']
            ?? null;
        $rzpPaymentId = $payload['payload']['payment']['entity']['id']
            ?? $payload['payload']['refund']['entity']['payment_id']
            ?? null;
        $rzpMethod = $payload['payload']['payment']['entity']['method'] ?? null;
        $event = (string) ($payload['event'] ?? 'unknown');

        RazorpayWebhook::create([
            'event_id' => $eventId,
            'event' => $event,
            'razorpay_order_id' => $rzpOrderId,
            'payload' => $payload,
            'processed_at' => now(),
        ]);

        if ($event === 'payment.captured' && $rzpOrderId) {
            $order = Order::with(['items.product', 'downloads'])->where('razorpay_order_id', $rzpOrderId)->first();
            if ($order) {
                if (is_string($rzpMethod) && $rzpMethod !== '') {
                    $order->payment_method = strtolower($rzpMethod);
                    $order->save();
                }
                if ($order->status !== 'paid') {
                    $this->markOrderPaid($order, $rzpPaymentId ?: ('pay_' . Str::random(10)));
                }
            }
        } elseif ($event === 'payment.failed' && $rzpOrderId) {
            $order = Order::with(['items.product', 'downloads'])->where('razorpay_order_id', $rzpOrderId)->first();
            if ($order && $order->status !== 'paid') {
                if (is_string($rzpMethod) && $rzpMethod !== '') {
                    $order->payment_method = strtolower($rzpMethod);
                    $order->save();
                }
                $reason = (string) ($payload['payload']['payment']['entity']['error_description'] ?? 'Payment declined by bank/UPI.');
                $this->markOrderFailed($order, $reason);
            }
        } elseif (in_array($event, ['refund.created', 'refund.processed', 'payment.refunded'], true)) {
            $order = Order::with('downloads')
                ->where(function ($q) use ($rzpPaymentId, $rzpOrderId) {
                    if ($rzpPaymentId) {
                        $q->orWhere('razorpay_payment_id', $rzpPaymentId);
                    }
                    if ($rzpOrderId) {
                        $q->orWhere('razorpay_order_id', $rzpOrderId);
                    }
                })
                ->first();
            if ($order && $order->status !== 'refunded') {
                $order->status = 'refunded';
                $order->save();
                ActivityLog::record('Orders', "Order {$order->order_number} marked refunded via Razorpay webhook ({$event})");
            }
        }

        return response()->json(['ok' => true]);
    }

    public function mine(Request $request): JsonResponse
    {
        $orders = Order::with(['items', 'downloads'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get()
            ->map(fn (Order $o) => $o->toApiArray())
            ->values();

        return response()->json(['orders' => $orders]);
    }

    public function download(Request $request, string $token): BinaryFileResponse|JsonResponse
    {
        $user = $request->user();
        $grant = DownloadGrant::with(['order', 'product'])->where('token', $token)->first();

        if (! $grant || ! $grant->order) {
            return response()->json(['error' => 'Download link not found.'], 404);
        }

        if ($grant->order->user_id !== $user->id && $user->role !== 'admin') {
            return response()->json(['error' => 'You do not have permission to download this file.'], 403);
        }

        if ($grant->order->status !== 'paid') {
            return response()->json(['error' => 'Order is not paid or has been refunded.'], 403);
        }

        if ($grant->expires_at->isPast()) {
            return response()->json(['error' => 'Download link has expired. Contact support to reset.'], 403);
        }

        if ($grant->downloads_used >= $grant->max_downloads) {
            return response()->json(['error' => 'Download limit reached for this file.'], 403);
        }

        $product = $grant->product;
        $filename = basename($product?->pdf_filename ?: (($product?->slug ?: 'vishu-edition') . '.pdf'));
        $path = Storage::disk('local')->path("pdfs/{$filename}");

        if (! file_exists($path)) {
            return response()->json(['error' => 'PDF file missing on server.'], 404);
        }

        $grant->increment('downloads_used');

        return response()->download($path, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    private function markOrderPaid(Order $order, string $paymentId): void
    {
        DB::transaction(function () use ($order, $paymentId) {
            $order->status = 'paid';
            $order->razorpay_payment_id = $paymentId;
            $order->save();

            foreach ($order->items as $item) {
                $p = $item->product;
                DownloadGrant::create([
                    'token' => 'dl_' . Str::random(32),
                    'order_id' => $order->id,
                    'product_id' => $p?->id,
                    'product_external_id' => $item->product_external_id,
                    'product_title' => $item->title,
                    'format' => $item->format,
                    'file_size' => $p?->file_size ?? '2 MB',
                    'expires_at' => now()->addDays(30),
                    'max_downloads' => 5,
                    'downloads_used' => 0,
                    'art' => $p?->art ?? 'planner-daily',
                ]);
            }

            $crm = CrmCustomer::firstOrNew(['email' => $order->customer_email]);
            if (! $crm->exists) {
                $crm->external_id = 'cust-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
                $crm->name = $order->customer_name;
                $crm->segment = 'New Customer';
                $crm->tags = ['Buyer'];
                $crm->notes = '';
                $crm->orders_count = 0;
                $crm->lifetime_spend = 0;
                $crm->newsletter_consent = false;
            }
            $crm->orders_count += 1;
            $crm->lifetime_spend += (int) $order->total;
            $crm->segment = $crm->orders_count > 1 ? 'Repeat Buyer' : $crm->segment;
            $crm->last_active = now('Asia/Kolkata')->format('d M Y');
            $crm->save();

            if ($order->coupon_code) {
                $couponRow = Coupon::where('code', Coupon::normalizeCode($order->coupon_code))->lockForUpdate()->first();
                if ($couponRow) {
                    $couponRow->increment('used_count');
                }
            }

            ActivityLog::record('Orders', "Order {$order->order_number} paid (₹{$order->total})");
        });

        // Dispatch after response so checkout redirects immediately without waiting on SMTP
        $orderId = $order->id;
        dispatch(static function () use ($orderId, $paymentId) {
            $fresh = Order::with('items')->find($orderId);
            if ($fresh) {
                app(HaruMailer::class)->sendOrderConfirmation($fresh, $paymentId);
            }
        })->afterResponse();
    }

    private function fetchRazorpayPaymentMethod(string $paymentId): ?string
    {
        $keyId = (string) config('haru.razorpay.key_id');
        $keySecret = (string) config('haru.razorpay.key_secret');
        if ($keyId === '' || $keySecret === '') {
            return null;
        }
        try {
            $res = Http::withBasicAuth($keyId, $keySecret)
                ->acceptJson()
                ->timeout(10)
                ->get("https://api.razorpay.com/v1/payments/{$paymentId}");
            if ($res->successful()) {
                $method = strtolower(trim((string) $res->json('method')));
                if ($method !== '') {
                    return $method;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Could not fetch Razorpay payment method', [
                'payment_id' => $paymentId,
                'message' => $e->getMessage(),
            ]);
        }

        return null;
    }

    private function markOrderFailed(Order $order, string $reason): void
    {
        if (in_array($order->status, ['paid', 'failed'], true)) {
            return;
        }

        $order->status = 'failed';
        $order->save();

        ActivityLog::record('Orders', "Order {$order->order_number} payment failed: {$reason}");
        $orderId = $order->id;
        dispatch(static function () use ($orderId, $reason) {
            $fresh = Order::with('items')->find($orderId);
            if ($fresh) {
                app(HaruMailer::class)->sendPaymentFailed($fresh, $reason);
            }
        })->afterResponse();
    }
}
