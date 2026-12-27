<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CrmCustomer;
use App\Models\EmailLog;
use App\Models\Faq;
use App\Models\JournalPost;
use App\Models\LegalPage;
use App\Models\NewsletterLead;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\SiteSetting;
use App\Models\SupportTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CatalogController extends Controller
{
    public function index(): JsonResponse
    {
        $products = Product::with('reviews')
            ->where('active', true)
            ->where('publish_status', 'published')
            ->orderByDesc('is_best_seller')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $p) => $p->toPublicArray())
            ->values();

        $categories = Category::orderBy('sort_order')
            ->get()
            ->map(fn (Category $c) => $c->toApiArray())
            ->values();

        $posts = JournalPost::where('published', true)
            ->orderByDesc('featured')
            ->orderByDesc('id')
            ->get()
            ->map(fn (JournalPost $post) => $post->toApiArray())
            ->values();

        $faqs = Faq::orderBy('sort_order')
            ->get()
            ->map(fn (Faq $faq) => $faq->toApiArray())
            ->values();

        $legalPages = LegalPage::all()
            ->mapWithKeys(fn (LegalPage $page) => [$page->slug => $page->toApiArray()])
            ->all();

        $coupons = Coupon::where('active', true)
            ->get()
            ->map(fn (Coupon $c) => $c->toApiArray())
            ->values();

        $settings = SiteSetting::getSettings();
        $settings['demoMode'] = (bool) config('haru.demo_mode');

        return response()->json([
            'products' => $products,
            'categories' => $categories,
            'posts' => $posts,
            'faqs' => $faqs,
            'legalPages' => $legalPages,
            'coupons' => $coupons,
            'settings' => $settings,
            'uiConfig' => SiteSetting::getUiConfig(),
            'menus' => SiteSetting::getMenus(),
        ]);
    }

    public function showProduct(string $slug): JsonResponse
    {
        $product = Product::with('reviews')
            ->where('slug', $slug)
            ->where('active', true)
            ->where('publish_status', 'published')
            ->first();

        if (! $product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        return response()->json(['product' => $product->toPublicArray()]);
    }

    public function submitReview(Request $request, string $productExternalId): JsonResponse
    {
        $product = Product::where('external_id', $productExternalId)->first();
        if (! $product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        $data = $request->validate([
            'author' => ['required', 'string', 'min:2', 'max:120'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:4', 'max:1500'],
        ]);

        $user = $request->user('sanctum') ?? $request->user();
        $verified = false;
        if ($user) {
            $verified = Order::where('status', 'paid')
                ->where('customer_email', $user->email)
                ->whereHas('items', fn ($q) => $q->where('product_external_id', $product->external_id))
                ->exists();
        }

        $review = ProductReview::create([
            'external_id' => 'rev-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'product_id' => $product->id,
            'user_id' => $user?->id,
            'author' => strip_tags(trim($data['author'])),
            'author_email' => $user?->email,
            'rating' => (int) $data['rating'],
            'date_label' => now('Asia/Kolkata')->format('d M Y'),
            'comment' => strip_tags(trim($data['comment'])),
            'verified_buyer' => $verified,
            'approved' => false,
            'is_demo' => (bool) config('haru.demo_mode'),
        ]);

        ActivityLog::record('Reviews', "Review submitted for moderation by {$review->author}");

        return response()->json(['review' => $review->toApiArray()], 201);
    }

    public function reportReview(string $productExternalId, string $reviewExternalId): JsonResponse
    {
        $product = Product::where('external_id', $productExternalId)->first();
        if (! $product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        $review = ProductReview::where('product_id', $product->id)
            ->where('external_id', $reviewExternalId)
            ->first();

        if (! $review) {
            return response()->json(['error' => 'Review not found.'], 404);
        }

        $review->reported = true;
        $review->save();

        ActivityLog::record('Reviews', "Review {$reviewExternalId} flagged by visitor");

        return response()->json(['ok' => true]);
    }

    public function submitLead(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:160'],
            'source' => ['nullable', 'string', 'in:Footer Newsletter,Free Download Unlock'],
            'consent18Plus' => ['accepted'],
            'unlockedProduct' => ['nullable', 'string', 'max:200'],
        ]);

        $email = strtolower(trim($data['email']));
        $name = strip_tags(trim($data['name'] ?? '')) ?: 'Reader';
        $source = $data['source'] ?? 'Footer Newsletter';

        $lead = NewsletterLead::create([
            'external_id' => 'lead-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'name' => $name,
            'email' => $email,
            'source' => $source,
            'consent_18_plus' => true,
            'marketing_consent' => true,
            'unlocked_product' => $data['unlockedProduct'] ?? null,
            'date_label' => now('Asia/Kolkata')->format('d M Y'),
        ]);

        CrmCustomer::firstOrCreate(
            ['email' => $email],
            [
                'external_id' => 'cust-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                'name' => $name,
                'segment' => 'Freebie Lead',
                'tags' => [$source],
                'notes' => 'Captured via ' . $source,
                'orders_count' => 0,
                'lifetime_spend' => 0,
                'last_active' => now('Asia/Kolkata')->format('d M Y'),
                'newsletter_consent' => true,
            ]
        );

        ActivityLog::record('Storefront', "New 18+ lead ({$source}): {$email}");

        return response()->json(['lead' => $lead->toApiArray()], 201);
    }

    public function submitTicket(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'subject' => ['required', 'string', 'min:2', 'max:200'],
            'message' => ['required', 'string', 'min:4', 'max:3000'],
            'orderRef' => ['nullable', 'string', 'max:80'],
        ]);

        $ticket = SupportTicket::create([
            'external_id' => 'tkt-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'name' => strip_tags(trim($data['name'])),
            'email' => strtolower(trim($data['email'])),
            'subject' => strip_tags(trim($data['subject'])),
            'message' => strip_tags(trim($data['message'])),
            'order_ref' => ! empty($data['orderRef']) ? strip_tags(trim($data['orderRef'])) : null,
            'status' => 'open',
            'date_label' => now('Asia/Kolkata')->format('d M Y'),
        ]);

        $supportInbox = 'support@vishuestore.com';
        $adminNotifyEmail = trim((string) config('haru.admin_email', 'info.vishwjeetkumar@gmail.com')) ?: 'info.vishwjeetkumar@gmail.com';
        $recipients = array_values(array_unique(array_filter([
            strtolower($supportInbox),
            strtolower($adminNotifyEmail),
        ])));

        foreach ($recipients as $recipient) {
            EmailLog::create([
                'external_id' => 'eml-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                'to' => $recipient,
                'subject' => "[Contact] {$ticket->subject} (from {$ticket->email})",
                'category' => 'Support Inbound',
                'body_preview' => mb_substr("{$ticket->name} <{$ticket->email}>: {$ticket->message}", 0, 180),
                'sent_at_label' => now('Asia/Kolkata')->format('d M, H:i'),
            ]);
        }

        EmailLog::create([
            'external_id' => 'eml-' . time() . '-ack-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'to' => $ticket->email,
            'subject' => "Support ticket received: {$ticket->subject}",
            'category' => 'Support',
            'body_preview' => mb_substr($ticket->message, 0, 140),
            'sent_at_label' => now('Asia/Kolkata')->format('d M, H:i'),
        ]);

        // Send actual email notification to BOTH support@vishuestore.com and info.vishwjeetkumar@gmail.com
        $ticketId = $ticket->id;
        dispatch(static function () use ($ticketId, $recipients) {
            $fresh = SupportTicket::find($ticketId);
            if (! $fresh) {
                return;
            }
            $orderLine = $fresh->order_ref ? "\nOrder Ref: {$fresh->order_ref}" : '';
            $body = "New Contact Us message on Vishu eStore\n"
                . "----------------------------------------\n"
                . "Name: {$fresh->name}\n"
                . "Email: {$fresh->email}{$orderLine}\n"
                . "Subject: {$fresh->subject}\n"
                . "Date: {$fresh->date_label}\n\n"
                . "Message:\n{$fresh->message}\n";

            try {
                \Illuminate\Support\Facades\Mail::send(
                    'emails.contact-alert',
                    [
                        'ticketSubject' => $fresh->subject,
                        'senderName' => $fresh->name,
                        'senderEmail' => $fresh->email,
                        'orderRef' => $fresh->order_ref,
                        'dateLabel' => $fresh->date_label,
                        'messageBody' => $fresh->message,
                    ],
                    static function ($mail) use ($fresh, $recipients) {
                        $mail->to($recipients)
                            ->replyTo($fresh->email, $fresh->name)
                            ->subject("[Vishu eStore Contact] {$fresh->subject}");
                    }
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Contact form notification email failed', [
                    'ticket_id' => $fresh->id,
                    'error' => $e->getMessage(),
                ]);
            }
        })->afterResponse();

        ActivityLog::record('Support', "New ticket from {$ticket->email}: {$ticket->subject}");

        return response()->json(['ticket' => $ticket->toApiArray()], 201);
    }

    public function unlockFreebie(Request $request, string $slug): JsonResponse
    {
        $product = Product::where('slug', $slug)
            ->where('is_free', true)
            ->where('active', true)
            ->where('publish_status', 'published')
            ->first();

        if (! $product) {
            return response()->json(['error' => 'Free sampler not found.'], 404);
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:160'],
            'consent18Plus' => ['accepted'],
        ]);

        $email = strtolower(trim($data['email']));
        $name = strip_tags(trim($data['name'] ?? '')) ?: 'Reader';

        $lead = NewsletterLead::create([
            'external_id' => 'lead-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'name' => $name,
            'email' => $email,
            'source' => 'Free Download Unlock',
            'consent_18_plus' => true,
            'marketing_consent' => true,
            'unlocked_product' => $product->title,
            'date_label' => now('Asia/Kolkata')->format('d M Y'),
        ]);

        $signedUrl = URL::temporarySignedRoute(
            'api.v1.freebies.download',
            now()->addHours(24),
            ['slug' => $product->slug]
        );

        return response()->json([
            'lead' => $lead->toApiArray(),
            'downloadUrl' => $signedUrl,
        ]);
    }

    public function downloadFreebie(Request $request, string $slug): BinaryFileResponse|JsonResponse
    {
        if (! $request->hasValidSignature()) {
            return response()->json(['error' => 'Freebie download link expired or invalid. Please unlock again.'], 403);
        }

        $product = Product::where('slug', $slug)->where('is_free', true)->first();
        if (! $product) {
            return response()->json(['error' => 'Free sampler not found.'], 404);
        }

        $filename = basename($product->pdf_filename ?: "{$slug}.pdf");
        $path = Storage::disk('local')->path("pdfs/{$filename}");
        if (! file_exists($path)) {
            return response()->json(['error' => 'PDF file not found on server.'], 404);
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function preview(string $slug, string $page): BinaryFileResponse|JsonResponse
    {
        $safeSlug = preg_replace('/[^a-z0-9\-]/i', '', $slug);
        $safePage = preg_replace('/[^a-z0-9\-]/i', '', $page);
        $path = Storage::disk('local')->path("previews/{$safeSlug}/{$safePage}.jpg");

        if (! file_exists($path)) {
            return response()->json(['error' => 'Preview page not found.'], 404);
        }

        return response()->file($path, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
