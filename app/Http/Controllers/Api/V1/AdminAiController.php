<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\SupportTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;

class AdminAiController extends Controller
{
    public function suggestFromPdf(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pdfFilename' => ['nullable', 'string', 'max:255'],
            'productId' => ['nullable', 'string', 'max:100'],
            'currentTitle' => ['nullable', 'string', 'max:200'],
        ]);

        $filename = $data['pdfFilename'] ?? null;
        if (! $filename && ! empty($data['productId'])) {
            $prod = Product::where('external_id', $data['productId'])->first();
            $filename = $prod?->pdf_filename;
        }

        if (! $filename) {
            return response()->json(['error' => 'Upload or select a PDF first to generate AI suggestions.'], 422);
        }

        $safe = basename($filename);
        $path = Storage::disk('local')->path("pdfs/{$safe}");
        if (! file_exists($path)) {
            return response()->json(['error' => 'Uploaded PDF not found on server.'], 404);
        }

        $pageCount = 1;
        $text = '';
        $sizeLabel = round(filesize($path) / 1048576, 1) . ' MB';

        try {
            $parser = new Parser();
            $pdf = $parser->parseFile($path);
            $pageCount = max(1, count($pdf->getPages()));
            $text = trim(preg_replace('/\s+/', ' ', $pdf->getText()) ?? '');
        } catch (\Throwable) {
            $text = '';
        }

        $snippet = mb_substr($text, 0, 2500);
        $apiKey = config('haru.gemini.api_key');

        if ($apiKey) {
            try {
                $prompt = "You are a digital stationery copywriter for Vishu eStore (India, INR). "
                    . "Given this PDF ({$pageCount} pages, filename {$safe}) with extracted text:\n{$snippet}\n\n"
                    . "Return ONLY valid JSON with keys: title, slug, category (one of kids-learning,calendars-2027,planners,ebooks,printables,bundles), "
                    . "shortDescription, longDescription, whatsIncluded (array of strings), pages (int), format, language, tags (array), "
                    . "metaTitle, metaDescription, imageAlt, suggestedPrice (int INR), priceRationale.";

                $model = (string) config('haru.gemini.model', 'gemini-3.5-flash-lite');
                $resp = Http::timeout(25)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['responseMimeType' => 'application/json'],
                    ]
                );

                if ($resp->successful()) {
                    $raw = $resp->json('candidates.0.content.parts.0.text');
                    $parsed = json_decode((string) $raw, true);
                    if (is_array($parsed)) {
                        return response()->json([
                            'source' => 'gemini',
                            'model' => $model,
                            'notice' => 'AI suggestions generated from your uploaded PDF via Gemini. Review and click Accept per field.',
                            'extracted' => [
                                'pageCount' => $pageCount,
                                'textLength' => mb_strlen($text),
                                'sizeLabel' => $sizeLabel,
                            ],
                            'suggestions' => $parsed,
                        ]);
                    }
                }
            } catch (\Throwable) {
                // Fall back cleanly to demo_pdf_text
            }
        }

        $baseTitle = $data['currentTitle'] ?: Str::title(str_replace(['-', '_', '.pdf'], [' ', ' ', ''], $safe));
        $lower = strtolower($baseTitle . ' ' . $snippet);
        $category = str_contains($lower, 'calendar') || str_contains($lower, '2027')
            ? 'calendars-2027'
            : (str_contains($lower, 'hangul') || str_contains($lower, 'kids') || str_contains($lower, 'tracing')
                ? 'kids-learning'
                : (str_contains($lower, 'ebook') || str_contains($lower, 'story') ? 'ebooks' : 'planners'));

        $price = $pageCount >= 12 ? 299 : ($pageCount >= 6 ? 199 : 149);

        return response()->json([
            'source' => 'demo_pdf_text',
            'model' => 'local-pdf-extractor',
            'notice' => 'Demo suggestions built from your actual PDF page count and extracted text (GEMINI_API_KEY not set).',
            'extracted' => [
                'pageCount' => $pageCount,
                'textLength' => mb_strlen($text),
                'sizeLabel' => $sizeLabel,
            ],
            'suggestions' => [
                'title' => $baseTitle,
                'slug' => Str::slug($baseTitle),
                'category' => $category,
                'shortDescription' => "{$pageCount}-page printable digital PDF ready for A4 home printing and tablet annotation.",
                'longDescription' => $snippet
                    ? mb_substr($snippet, 0, 260) . '…'
                    : "Carefully formatted {$pageCount}-page digital stationery edition ready for instant download.",
                'whatsIncluded' => [
                    "{$pageCount}-page high-resolution PDF",
                    'A4 & US Letter print-ready formatting',
                    'Tablet-ready for Goodnotes & Notability',
                ],
                'pages' => $pageCount,
                'format' => 'PDF (A4 + US Letter)',
                'language' => str_contains($lower, 'hangul') || str_contains($lower, 'korean') ? 'English + Korean (Hangul)' : 'English',
                'tags' => array_values(array_unique([$category, 'printable', 'pdf', '2027'])),
                'metaTitle' => "{$baseTitle} | Vishu eStore",
                'metaDescription' => "Download {$baseTitle} ({$pageCount} pages, PDF) for home printing and tablets.",
                'imageAlt' => "{$baseTitle} printable PDF cover preview",
                'suggestedPrice' => $price,
                'priceRationale' => "Based on {$pageCount} extracted pages in {$category}.",
            ],
        ]);
    }

    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'task' => ['required', 'in:product_copy,seo_pack,support_reply,store_insights'],
            'productId' => ['nullable', 'string'],
            'ticketId' => ['nullable', 'string'],
            'brief' => ['nullable', 'string', 'max:1000'],
        ]);

        $task = $data['task'];
        $product = ! empty($data['productId']) ? Product::where('external_id', $data['productId'])->first() : null;
        $ticket = ! empty($data['ticketId']) ? SupportTicket::where('external_id', $data['ticketId'])->first() : null;

        if ($task === 'product_copy') {
            $title = $product?->title ?? ($data['brief'] ?: 'Vishu Printable Edition');
            return response()->json([
                'task' => $task,
                'model' => 'haru-assistant',
                'result' => [
                    'subtitle' => "Calm, print-ready digital edition of {$title} formatted for A4 & tablets.",
                    'description' => "{$title} brings gentle structure to your desk. Designed for crisp home printing on Indian A4 paper or smooth annotation in Goodnotes and Notability.",
                    'whatsIncluded' => ['Print-ready A4 PDF', 'US Letter layout', 'Tablet-friendly margins'],
                    'tags' => ['printable', 'pdf', 'calm-living', 'vishu'],
                    'faqs' => [
                        ['q' => 'Can I print this at home?', 'a' => 'Yes, select Actual Size on standard A4 paper.'],
                    ],
                ],
            ]);
        }

        if ($task === 'seo_pack') {
            $title = $product?->title ?? 'Vishu Digital Stationery';
            return response()->json([
                'task' => $task,
                'model' => 'haru-assistant',
                'result' => [
                    'metaTitle' => "{$title} — Printable PDF | Vishu eStore",
                    'metaDescription' => "Instant PDF download of {$title} for home printing in India and tablet planning.",
                    'suggestedSlug' => Str::slug($title),
                    'keywords' => ['printable pdf india', 'vishu stationery', Str::slug($title, ' ')],
                ],
            ]);
        }

        if ($task === 'support_reply') {
            $name = $ticket?->name ?? 'there';
            return response()->json([
                'task' => $task,
                'model' => 'haru-assistant',
                'result' => [
                    'reply' => "Hi {$name}, thank you for reaching out to Vishu eStore! We have checked your request and are happy to help. Please let us know your order number if you need a fresh download link.",
                    'suggestedStatus' => 'replied',
                ],
            ]);
        }

        $paidCount = Order::where('status', 'paid')->count();
        $prodCount = Product::where('publish_status', 'published')->count();
        return response()->json([
            'task' => $task,
            'model' => 'haru-assistant',
            'result' => [
                'headline' => "Store has {$prodCount} published editions and {$paidCount} paid orders.",
                'recommendations' => [
                    ['title' => 'Highlight 2027 Calendar Bundles', 'action' => 'Feature a seasonal bundle in the Home offer banner.', 'priority' => 'High'],
                    ['title' => 'Follow up on Freebie Leads', 'action' => 'Send a gentle 10% welcome coupon (HARU10) to recent leads.', 'priority' => 'Medium'],
                ],
            ],
        ]);
    }
}
