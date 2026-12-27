<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\CrmCustomer;
use App\Models\DeletionRequest;
use App\Models\EmailLog;
use App\Models\JournalPost;
use App\Models\NewsletterLead;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\RedirectRule;
use App\Models\SeoEntry;
use App\Models\SiteSetting;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function overview(): JsonResponse
    {
        return response()->json([
            'products' => Product::with('reviews')->orderBy('id')->get()->map(fn (Product $p) => $p->toAdminArray())->values(),
            'orders' => Order::with(['items', 'downloads'])->latest()->get()->map(fn (Order $o) => $o->toApiArray())->values(),
            'coupons' => Coupon::latest()->get()->map(fn (Coupon $c) => $c->toApiArray())->values(),
            'crmCustomers' => CrmCustomer::latest()->get()->map(fn (CrmCustomer $c) => $c->toApiArray())->values(),
            'leads' => NewsletterLead::latest()->get()->map(fn (NewsletterLead $l) => $l->toApiArray())->values(),
            'tickets' => SupportTicket::latest()->get()->map(fn (SupportTicket $t) => $t->toApiArray())->values(),
            'emailLogs' => EmailLog::latest()->get()->map(fn (EmailLog $e) => $e->toApiArray())->values(),
            'deletionRequests' => DeletionRequest::latest()->get()->map(fn (DeletionRequest $d) => $d->toApiArray())->values(),
            'activityLog' => ActivityLog::latest()->limit(100)->get()->map(fn (ActivityLog $a) => $a->toApiArray())->values(),
            'seoEntries' => SeoEntry::orderBy('id')->get()->map(fn (SeoEntry $s) => $s->toApiArray())->values(),
            'redirects' => RedirectRule::latest()->get()->map(fn (RedirectRule $r) => $r->toApiArray())->values(),
            'staff' => User::where('role', 'admin')->get()->map(fn (User $u) => [
                'id' => 'staff-' . $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->staff_role ?: 'Owner',
                'permissions' => $u->staff_permissions ?: 'Full store access',
            ])->values(),
            'settings' => SiteSetting::getSettings(),
            'uiConfig' => SiteSetting::getUiConfig(),
            'menus' => SiteSetting::getMenus(),
            'posts' => JournalPost::orderByDesc('featured')->orderByDesc('id')->get()->map(fn (JournalPost $p) => $p->toApiArray())->values(),
            'usersCount' => User::where('role', 'customer')->count(),
            'trashCounts' => [
                'products' => Product::onlyTrashed()->count(),
                'coupons' => Coupon::onlyTrashed()->count(),
                'posts' => JournalPost::onlyTrashed()->count(),
                'customers' => CrmCustomer::onlyTrashed()->count(),
                'tickets' => SupportTicket::onlyTrashed()->count(),
                'leads' => NewsletterLead::onlyTrashed()->count(),
                'redirects' => RedirectRule::onlyTrashed()->count(),
            ],
        ]);
    }

    public function analytics(Request $request): JsonResponse
    {
        $period = in_array($request->query('period'), ['week', 'month', 'quarter'], true)
            ? $request->query('period')
            : 'month';

        $orders = Order::with(['items', 'downloads'])->get();
        $freeOrders = $orders->filter(fn (Order $o) => ($o->order_type ?? 'paid') === 'free' || (int) $o->total === 0);
        // Strictly exclude FREE orders from paid revenue and AOV
        $paidOrders = $orders->filter(fn (Order $o) => $o->status === 'paid' && ($o->order_type ?? 'paid') !== 'free' && (int) $o->total > 0);
        $products = Product::with('reviews')->get();

        $totalRevenue = (int) $paidOrders->sum('total');
        $paidCount = $paidOrders->count();
        $avgOrder = $paidCount > 0 ? (int) round($totalRevenue / $paidCount) : 0;
        $refundedCount = $orders->where('status', 'refunded')->count();
        $refundRate = $orders->count() > 0 ? round(($refundedCount / $orders->count()) * 100, 1) : 0;

        $allReviews = $products->flatMap->reviews;
        $approvedReviews = $allReviews->where('approved', true);
        $avgRating = $approvedReviews->count() > 0 ? round($approvedReviews->avg('rating'), 1) : 0;

        $categoryLabels = [
            'kids-learning' => 'Kids Learning',
            'calendars-2027' => '2027 Calendars',
            'planners' => 'Planners',
            'ebooks' => 'E-books',
            'printables' => 'Printables',
            'bundles' => 'Bundles',
        ];

        $byCategory = collect($categoryLabels)->map(function ($label, $slug) use ($products, $paidOrders) {
            $catProducts = $products->where('category', $slug);
            $catIds = $catProducts->pluck('external_id')->all();
            $rev = 0;
            $units = 0;
            foreach ($paidOrders as $o) {
                foreach ($o->items as $it) {
                    if (in_array($it->product_external_id, $catIds, true)) {
                        $rev += $it->price * $it->quantity;
                        $units += $it->quantity;
                    }
                }
            }
            return [
                'slug' => $slug,
                'label' => $label,
                'revenue' => $rev,
                'units' => $units,
                'productsCount' => $catProducts->count(),
                'pdfCount' => $catProducts->where('has_real_pdf', true)->count(),
            ];
        })->values();

        $topProducts = $products->map(function (Product $p) use ($paidOrders) {
            $units = 0;
            $rev = 0;
            foreach ($paidOrders as $o) {
                foreach ($o->items as $it) {
                    if ($it->product_external_id === $p->external_id) {
                        $units += $it->quantity;
                        $rev += $it->price * $it->quantity;
                    }
                }
            }
            return [
                'productId' => $p->external_id,
                'slug' => $p->slug,
                'title' => $p->title,
                'category' => $p->category,
                'units' => $units,
                'revenue' => $rev,
                'price' => (int) $p->price,
                'thumbnailUrl' => $p->image_url,
            ];
        })->sortByDesc('revenue')->take(6)->values();

        $days = $period === 'week' ? 7 : ($period === 'quarter' ? 90 : 30);
        $trend = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = now('Asia/Kolkata')->subDays($i);
            $dateStr = $d->toDateString();
            $dayOrders = $paidOrders->filter(fn (Order $o) => $o->created_at?->timezone('Asia/Kolkata')->toDateString() === $dateStr);
            $trend[] = [
                'date' => $dateStr,
                'label' => $d->format('d M'),
                'revenue' => (int) $dayOrders->sum('total'),
                'orders' => $dayOrders->count(),
            ];
        }

        // Grouped series tailored to the Revenue Analytics capsule-bar + trend-line chart
        $bucketSize = $period === 'week' ? 1 : ($period === 'quarter' ? 15 : 5);
        $series = [];
        foreach (array_chunk($trend, $bucketSize) as $idx => $chunk) {
            $first = $chunk[0] ?? null;
            $last = $chunk[count($chunk) - 1] ?? $first;
            $label = $first
                ? ($bucketSize === 1 ? $first['label'] : ($first['label'] === $last['label'] ? $first['label'] : "{$first['label']}–{$last['label']}"))
                : "P{$idx}";
            $series[] = [
                'key' => $first['date'] ?? "bucket-{$idx}",
                'label' => $label,
                'revenue' => array_sum(array_column($chunk, 'revenue')),
                'orders' => array_sum(array_column($chunk, 'orders')),
            ];
        }

        return response()->json([
            'period' => $period,
            'timezone' => 'Asia/Kolkata',
            'summary' => [
                'totalRevenue' => $totalRevenue,
                'paidOrdersCount' => $paidCount,
                'freeOrdersCount' => $freeOrders->count(),
                'freeClaimsTotal' => (int) $products->sum('free_claims_count'),
                'failedOrdersCount' => $orders->where('status', 'failed')->count(),
                'pendingOrdersCount' => $orders->where('status', 'pending')->count(),
                'avgOrderValue' => $avgOrder,
                'refundRate' => $refundRate,
                'publishedProductsCount' => $products->where('publish_status', 'published')->count(),
                'totalProductsCount' => $products->count(),
                'realPdfProductsCount' => $products->where('has_real_pdf', true)->count(),
                'totalGrants' => $orders->flatMap->downloads->count(),
                'totalDownloadsUsed' => (int) $orders->flatMap->downloads->sum('downloads_used'),
                'approvedReviewsCount' => $approvedReviews->count(),
                'pendingReviewsCount' => $allReviews->where('approved', false)->count(),
                'avgRating' => $avgRating,
                'crmCustomersCount' => CrmCustomer::count(),
                'leadsCount' => NewsletterLead::count(),
                'openTicketsCount' => SupportTicket::where('status', 'open')->count(),
                'registeredUsersCount' => User::where('role', 'customer')->count(),
            ],
            'byCategory' => $byCategory,
            'topProducts' => $topProducts,
            'orderStatusCounts' => [
                'paid' => $paidCount,
                'pending' => $orders->where('status', 'pending')->count(),
                'refunded' => $refundedCount,
                'failed' => $orders->where('status', 'failed')->count(),
            ],
            'couponPerformance' => Coupon::all()->map(function (Coupon $c) use ($paidOrders) {
                $used = $paidOrders->where('coupon_code', $c->code);
                return [
                    'code' => $c->code,
                    'uses' => $used->count(),
                    'discountTotal' => (int) $used->sum('discount'),
                ];
            })->values(),
            'leadSources' => [
                'newsletter' => NewsletterLead::where('source', 'Footer Newsletter')->count(),
                'freebieUnlock' => NewsletterLead::where('source', 'Free Download Unlock')->count(),
            ],
            'dailyTrend' => $trend,
            'series' => $series,
        ]);
    }

    public function createCoupon(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:50'],
            'discountPercent' => ['required', 'integer', 'min:1', 'max:95'],
            'minOrder' => ['required', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after_or_equal:startsAt'],
            'usageLimit' => ['nullable', 'integer', 'min:1'],
            'perUserLimit' => ['nullable', 'integer', 'min:1'],
            'applicableProductIds' => ['nullable', 'array'],
            'applicableProductIds.*' => ['string', 'max:100'],
            'isWelcome' => ['nullable', 'boolean'],
        ]);

        $code = Coupon::normalizeCode($data['code']);
        if (strlen($code) < 2) {
            return response()->json(['error' => 'Coupon code must contain at least 2 characters.'], 422);
        }

        $existing = Coupon::withTrashed()->where('code', $code)->first();
        if ($existing && ! $existing->trashed()) {
            return response()->json(['error' => "Coupon {$code} already exists."], 422);
        }

        $isWelcome = (bool) ($data['isWelcome'] ?? false);
        if ($isWelcome) {
            // Only one active welcome popup coupon at a time
            Coupon::where('is_welcome', true)->update(['is_welcome' => false]);
        }

        $payload = [
            'discount_percent' => (int) $data['discountPercent'],
            'min_order' => (int) $data['minOrder'],
            'description' => trim($data['description'] ?? ''),
            'active' => true,
            'is_welcome' => $isWelcome,
            'starts_at' => $data['startsAt'] ?? null,
            'ends_at' => $data['endsAt'] ?? null,
            'usage_limit' => $data['usageLimit'] ?? null,
            'per_user_limit' => $isWelcome ? 1 : ($data['perUserLimit'] ?? null),
            'applicable_product_ids' => null,
        ];

        if ($existing && $existing->trashed()) {
            $existing->restore();
            $existing->update($payload);
            $coupon = $existing->fresh();
        } else {
            $coupon = Coupon::create(array_merge(['code' => $code, 'used_count' => 0], $payload));
        }

        ActivityLog::record('Admin', "Created coupon: {$coupon->code}");

        return response()->json(['coupon' => $coupon->toApiArray()], 201);
    }

    public function updateCoupon(Request $request, string $code): JsonResponse
    {
        $normalized = Coupon::normalizeCode($code);
        $coupon = Coupon::where('code', $normalized)->first();
        if (! $coupon) {
            return response()->json(['error' => 'Coupon not found.'], 404);
        }

        if ($request->has('active')) {
            $coupon->active = (bool) $request->boolean('active');
        }
        if ($request->has('isWelcome')) {
            $flag = (bool) $request->boolean('isWelcome');
            if ($flag) {
                Coupon::where('id', '!=', $coupon->id)->where('is_welcome', true)->update(['is_welcome' => false]);
                $coupon->per_user_limit = 1;
            }
            $coupon->is_welcome = $flag;
        }
        if ($request->has('discountPercent')) {
            $coupon->discount_percent = max(1, min(95, (int) $request->input('discountPercent')));
        }
        if ($request->has('minOrder')) {
            $coupon->min_order = max(0, (int) $request->input('minOrder'));
        }
        if ($request->has('description')) {
            $coupon->description = trim((string) $request->input('description'));
        }
        if ($request->has('startsAt')) {
            $coupon->starts_at = $request->input('startsAt') ?: null;
        }
        if ($request->has('endsAt')) {
            $coupon->ends_at = $request->input('endsAt') ?: null;
        }
        if ($request->has('usageLimit')) {
            $val = $request->input('usageLimit');
            $coupon->usage_limit = ($val === null || $val === '') ? null : max(1, (int) $val);
        }
        if ($request->has('perUserLimit')) {
            $val = $request->input('perUserLimit');
            $coupon->per_user_limit = ($val === null || $val === '') ? null : max(1, (int) $val);
        }
        if ($request->has('applicableProductIds')) {
            $ids = $request->input('applicableProductIds');
            $coupon->applicable_product_ids = is_array($ids) && count($ids) > 0
                ? array_values(array_unique(array_filter($ids)))
                : null;
        }
        $coupon->save();

        return response()->json(['coupon' => $coupon->toApiArray()]);
    }

    public function deleteCoupon(string $code): JsonResponse
    {
        Coupon::where('code', Coupon::normalizeCode($code))->delete();
        return response()->json(['ok' => true]);
    }

    public function createCustomer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'segment' => ['required', 'string', 'max:50'],
            'tags' => ['nullable', 'array'],
            'notes' => ['nullable', 'string'],
            'newsletterConsent' => ['nullable', 'boolean'],
        ]);

        $email = strtolower(trim($data['email']));
        $existingCustomer = CrmCustomer::withTrashed()->where('email', $email)->first();
        if ($existingCustomer && ! $existingCustomer->trashed()) {
            return response()->json(['error' => 'Customer with this email already exists in CRM.'], 422);
        }

        if ($existingCustomer && $existingCustomer->trashed()) {
            $existingCustomer->restore();
            $existingCustomer->update([
                'name' => strip_tags(trim($data['name'])),
                'segment' => $data['segment'],
                'tags' => $data['tags'] ?? [],
                'notes' => $data['notes'] ?? '',
                'last_active' => now('Asia/Kolkata')->format('d M Y'),
                'newsletter_consent' => (bool) ($data['newsletterConsent'] ?? false),
            ]);
            $customer = $existingCustomer->fresh();
        } else {
            $customer = CrmCustomer::create([
                'external_id' => 'cust-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                'name' => strip_tags(trim($data['name'])),
                'email' => $email,
                'segment' => $data['segment'],
                'tags' => $data['tags'] ?? [],
                'notes' => $data['notes'] ?? '',
                'orders_count' => 0,
                'lifetime_spend' => 0,
                'last_active' => now('Asia/Kolkata')->format('d M Y'),
                'newsletter_consent' => (bool) ($data['newsletterConsent'] ?? false),
            ]);
        }

        return response()->json(['customer' => $customer->toApiArray()], 201);
    }

    public function updateCustomer(Request $request, string $externalId): JsonResponse
    {
        $customer = CrmCustomer::where('external_id', $externalId)->first();
        if (! $customer) {
            return response()->json(['error' => 'Customer not found.'], 404);
        }

        if ($request->has('segment')) $customer->segment = $request->input('segment');
        if ($request->has('tags')) $customer->tags = $request->input('tags', []);
        if ($request->has('notes')) $customer->notes = (string) $request->input('notes', '');
        $customer->save();

        return response()->json(['customer' => $customer->toApiArray()]);
    }

    public function deleteCustomer(string $externalId): JsonResponse
    {
        CrmCustomer::where('external_id', $externalId)->delete();
        return response()->json(['ok' => true]);
    }

    public function deleteLead(string $externalId): JsonResponse
    {
        NewsletterLead::where('external_id', $externalId)->delete();
        return response()->json(['ok' => true]);
    }

    public function updateTicket(Request $request, string $externalId): JsonResponse
    {
        $ticket = SupportTicket::where('external_id', $externalId)->first();
        if (! $ticket) {
            return response()->json(['error' => 'Ticket not found.'], 404);
        }

        if ($request->has('reply')) {
            $ticket->reply = strip_tags((string) $request->input('reply'));
            EmailLog::create([
                'external_id' => 'eml-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                'to' => $ticket->email,
                'subject' => "Re: {$ticket->subject}",
                'category' => 'Support',
                'body_preview' => mb_substr($ticket->reply, 0, 140),
                'sent_at_label' => now('Asia/Kolkata')->format('d M, H:i'),
            ]);
        }
        if ($request->has('status')) $ticket->status = $request->input('status');
        if ($request->has('followUpDate')) $ticket->follow_up_date = $request->input('followUpDate');
        $ticket->save();

        return response()->json(['ticket' => $ticket->toApiArray()]);
    }

    public function deleteTicket(string $externalId): JsonResponse
    {
        SupportTicket::where('external_id', $externalId)->delete();
        return response()->json(['ok' => true]);
    }

    public function updateReview(Request $request, string $productExternalId, string $reviewExternalId): JsonResponse
    {
        $product = Product::where('external_id', $productExternalId)->first();
        if (! $product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        $review = ProductReview::where('product_id', $product->id)->where('external_id', $reviewExternalId)->first();
        if (! $review) {
            return response()->json(['error' => 'Review not found.'], 404);
        }

        if ($request->has('approved')) $review->approved = (bool) $request->boolean('approved');
        if ($request->has('reported')) $review->reported = (bool) $request->boolean('reported');
        $review->save();

        $product->load('reviews');

        return response()->json(['product' => $product->toAdminArray()]);
    }

    public function deleteReview(string $productExternalId, string $reviewExternalId): JsonResponse
    {
        $product = Product::where('external_id', $productExternalId)->first();
        if ($product) {
            ProductReview::where('product_id', $product->id)->where('external_id', $reviewExternalId)->delete();
        }
        return response()->json(['ok' => true]);
    }

    public function syncRazorpayOrders(Request $request): JsonResponse
    {
        $keyId = (string) config('haru.razorpay.key_id');
        $keySecret = (string) config('haru.razorpay.key_secret');
        if ($keyId === '' || $keySecret === '' || str_contains($keyId, 'DUMMY')) {
            return response()->json(['error' => 'Razorpay API keys are not configured.'], 422);
        }

        $orderId = $request->input('orderId');
        $query = Order::with(['items', 'downloads'])
            ->whereNotNull('razorpay_payment_id')
            ->where('razorpay_payment_id', 'like', 'pay_%')
            ->where('razorpay_payment_id', 'not like', 'pay_demo_%');

        if ($orderId) {
            $query->where('external_id', $orderId);
        } else {
            $query->latest()->limit(30);
        }

        $orders = $query->get();
        $updated = 0;

        foreach ($orders as $order) {
            try {
                $res = \Illuminate\Support\Facades\Http::withBasicAuth($keyId, $keySecret)
                    ->acceptJson()
                    ->timeout(10)
                    ->get("https://api.razorpay.com/v1/payments/{$order->razorpay_payment_id}");
                if (! $res->successful()) {
                    continue;
                }
                $pay = $res->json();
                if (! is_array($pay)) {
                    continue;
                }
                $changed = false;

                $method = strtolower(trim((string) ($pay['method'] ?? '')));
                if ($method !== '' && $order->payment_method !== $method) {
                    $order->payment_method = $method;
                    $changed = true;
                }

                $rzpStatus = strtolower((string) ($pay['status'] ?? ''));
                $amount = (int) ($pay['amount'] ?? 0);
                $amountRefunded = (int) ($pay['amount_refunded'] ?? 0);
                $refundStatus = strtolower((string) ($pay['refund_status'] ?? ''));

                if ($rzpStatus === 'refunded' || in_array($refundStatus, ['full', 'partial'], true) || $amountRefunded > 0) {
                    if ($order->status !== 'refunded') {
                        $refundedInr = round($amountRefunded / 100, 2);
                        $order->status = 'refunded';
                        $changed = true;
                        $label = $refundStatus === 'partial' ? "partially refunded (₹{$refundedInr})" : 'refunded';
                        ActivityLog::record('Orders', "Order {$order->order_number} synced as {$label} from Razorpay");
                    }
                } elseif ($rzpStatus === 'captured' && $order->status === 'pending') {
                    $order->status = 'paid';
                    $changed = true;
                    ActivityLog::record('Orders', "Order {$order->order_number} synced as paid from Razorpay");
                } elseif ($rzpStatus === 'failed' && $order->status === 'pending') {
                    $order->status = 'failed';
                    $changed = true;
                }

                if ($changed) {
                    $order->save();
                    $updated++;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return response()->json([
            'ok' => true,
            'checked' => $orders->count(),
            'updated' => $updated,
            'orders' => Order::with(['items', 'downloads'])->latest()->get()->map(fn (Order $o) => $o->toApiArray())->values(),
        ]);
    }

    public function refundOrder(string $orderExternalId): JsonResponse
    {
        $order = Order::with(['items', 'downloads'])->where('external_id', $orderExternalId)->first();
        if (! $order) {
            return response()->json(['error' => 'Order not found.'], 404);
        }

        $order->status = 'refunded';
        $order->save();
        ActivityLog::record('Orders', "Refunded order {$order->order_number}");

        return response()->json(['order' => $order->toApiArray()]);
    }

    public function resetOrderDownloads(string $orderExternalId): JsonResponse
    {
        $order = Order::with(['items', 'downloads'])->where('external_id', $orderExternalId)->first();
        if (! $order) {
            return response()->json(['error' => 'Order not found.'], 404);
        }

        foreach ($order->downloads as $g) {
            $g->downloads_used = 0;
            $g->expires_at = now()->addDays(30);
            $g->save();
        }
        ActivityLog::record('Orders', "Reset download counters for {$order->order_number}");

        $order->refresh()->load(['items', 'downloads']);
        return response()->json(['order' => $order->toApiArray()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $current = SiteSetting::getSettings();
        $incoming = $request->all();

        if (! empty($incoming['resetThemeToDefault'])) {
            unset($incoming['resetThemeToDefault'], $current['theme']);
            $defaults = SiteSetting::getSettings();
            $incoming['theme'] = $defaults['theme'];
        }

        $merged = array_replace_recursive($current, $incoming);
        SiteSetting::updateOrCreate(['key' => 'store_settings'], ['value' => $merged]);

        return response()->json(['settings' => SiteSetting::getSettings()]);
    }

    public function updateSeo(Request $request, string $externalId): JsonResponse
    {
        $seo = SeoEntry::where('external_id', $externalId)->first();
        if (! $seo) {
            return response()->json(['error' => 'SEO entry not found.'], 404);
        }

        $seo->fill($request->only(['meta_title', 'meta_description', 'canonical_url']));
        if ($request->has('metaTitle')) $seo->meta_title = (string) $request->input('metaTitle');
        if ($request->has('metaDescription')) $seo->meta_description = (string) $request->input('metaDescription');
        if ($request->has('canonicalUrl')) $seo->canonical_url = (string) $request->input('canonicalUrl');
        $seo->save();

        return response()->json(['seoEntry' => $seo->toApiArray()]);
    }

    public function createRedirect(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fromPath' => ['required', 'string', 'max:255'],
            'toPath' => ['required', 'string', 'max:255'],
            'statusCode' => ['nullable', 'in:301,302'],
        ]);

        $fromPath = '/' . ltrim($data['fromPath'], '/');
        $rule = RedirectRule::withTrashed()->where('from_path', $fromPath)->first();
        if ($rule) {
            if ($rule->trashed()) {
                $rule->restore();
            }
            $rule->update([
                'to_path' => $data['toPath'],
                'status_code' => (int) ($data['statusCode'] ?? 301),
            ]);
        } else {
            $rule = RedirectRule::create([
                'external_id' => 'red-' . time(),
                'from_path' => $fromPath,
                'to_path' => $data['toPath'],
                'status_code' => (int) ($data['statusCode'] ?? 301),
            ]);
        }

        return response()->json(['redirect' => $rule->toApiArray()], 201);
    }

    public function deleteRedirect(string $externalId): JsonResponse
    {
        RedirectRule::where('external_id', $externalId)->delete();
        return response()->json(['ok' => true]);
    }

    public function purgeDemo(): JsonResponse
    {
        Product::where('is_demo', true)->delete();
        ProductReview::where('is_demo', true)->delete();
        Order::where('is_demo', true)->delete();
        ActivityLog::record('Maintenance', 'Soft-deleted sample/demo records');

        return response()->json(['ok' => true]);
    }

    public function trashIndex(Request $request): JsonResponse
    {
        $type = $request->query('type', 'all');
        $items = [];

        $append = function (string $kind, $rows, callable $map) use (&$items, $type) {
            if ($type !== 'all' && $type !== $kind) {
                return;
            }
            foreach ($rows as $row) {
                $items[] = $map($row);
            }
        };

        $append('products', Product::onlyTrashed()->latest('deleted_at')->get(), fn (Product $p) => [
            'type' => 'products',
            'id' => $p->external_id,
            'title' => $p->title,
            'subtitle' => "{$p->category} · ₹{$p->price}",
            'deletedAt' => $p->deleted_at?->toIso8601String(),
        ]);
        $append('coupons', Coupon::onlyTrashed()->latest('deleted_at')->get(), fn (Coupon $c) => [
            'type' => 'coupons',
            'id' => $c->code,
            'title' => $c->code,
            'subtitle' => "{$c->discount_percent}% off · Min ₹{$c->min_order}",
            'deletedAt' => $c->deleted_at?->toIso8601String(),
        ]);
        $append('posts', JournalPost::onlyTrashed()->latest('deleted_at')->get(), fn (JournalPost $p) => [
            'type' => 'posts',
            'id' => $p->external_id,
            'title' => $p->title,
            'subtitle' => "{$p->category} · /journal/{$p->slug}",
            'deletedAt' => $p->deleted_at?->toIso8601String(),
        ]);
        $append('customers', CrmCustomer::onlyTrashed()->latest('deleted_at')->get(), fn (CrmCustomer $c) => [
            'type' => 'customers',
            'id' => $c->external_id,
            'title' => $c->name,
            'subtitle' => "{$c->email} · {$c->segment}",
            'deletedAt' => $c->deleted_at?->toIso8601String(),
        ]);
        $append('tickets', SupportTicket::onlyTrashed()->latest('deleted_at')->get(), fn (SupportTicket $t) => [
            'type' => 'tickets',
            'id' => $t->external_id,
            'title' => $t->subject,
            'subtitle' => "{$t->name} ({$t->email})",
            'deletedAt' => $t->deleted_at?->toIso8601String(),
        ]);
        $append('leads', NewsletterLead::onlyTrashed()->latest('deleted_at')->get(), fn (NewsletterLead $l) => [
            'type' => 'leads',
            'id' => $l->external_id,
            'title' => $l->name,
            'subtitle' => "{$l->email} · {$l->source}",
            'deletedAt' => $l->deleted_at?->toIso8601String(),
        ]);
        $append('redirects', RedirectRule::onlyTrashed()->latest('deleted_at')->get(), fn (RedirectRule $r) => [
            'type' => 'redirects',
            'id' => $r->external_id,
            'title' => "{$r->from_path} → {$r->to_path}",
            'subtitle' => "HTTP {$r->status_code}",
            'deletedAt' => $r->deleted_at?->toIso8601String(),
        ]);

        usort($items, static fn (array $a, array $b) => strcmp((string) ($b['deletedAt'] ?? ''), (string) ($a['deletedAt'] ?? '')));

        return response()->json(['items' => $items]);
    }

    public function restoreTrash(string $type, string $id): JsonResponse
    {
        $restored = match ($type) {
            'products' => $this->restoreRecord(Product::onlyTrashed()->where('external_id', $id)->first(), fn (Product $p) => ['product' => $p->toAdminArray()], "Restored product {$id}"),
            'coupons' => $this->restoreRecord(Coupon::onlyTrashed()->where('code', strtoupper($id))->first(), fn (Coupon $c) => ['coupon' => $c->toApiArray()], "Restored coupon {$id}"),
            'posts' => $this->restoreRecord(JournalPost::onlyTrashed()->where('external_id', $id)->first(), fn (JournalPost $p) => ['post' => $p->toApiArray()], "Restored journal post {$id}"),
            'customers' => $this->restoreRecord(CrmCustomer::onlyTrashed()->where('external_id', $id)->first(), fn (CrmCustomer $c) => ['customer' => $c->toApiArray()], "Restored customer {$id}"),
            'tickets' => $this->restoreRecord(SupportTicket::onlyTrashed()->where('external_id', $id)->first(), fn (SupportTicket $t) => ['ticket' => $t->toApiArray()], "Restored ticket {$id}"),
            'leads' => $this->restoreRecord(NewsletterLead::onlyTrashed()->where('external_id', $id)->first(), fn (NewsletterLead $l) => ['lead' => $l->toApiArray()], "Restored lead {$id}"),
            'redirects' => $this->restoreRecord(RedirectRule::onlyTrashed()->where('external_id', $id)->first(), fn (RedirectRule $r) => ['redirect' => $r->toApiArray()], "Restored redirect {$id}"),
            default => null,
        };

        if ($restored === null) {
            return response()->json(['error' => 'Trash item not found.'], 404);
        }

        return response()->json($restored);
    }

    private function restoreRecord($model, callable $payload, string $activityAction): ?array
    {
        if (! $model) {
            return null;
        }
        $model->restore();
        ActivityLog::record('Admin', $activityAction);

        return array_merge(['ok' => true], $payload($model));
    }
}
