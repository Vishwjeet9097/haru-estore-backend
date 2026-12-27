<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminProductController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:200'],
            'slug' => ['nullable', 'string', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'category' => ['required', 'string', 'max:80'],
            'price' => ['required', 'integer', 'min:0'],
            'compareAtPrice' => ['nullable', 'integer', 'min:0'],
            'salePrice' => ['nullable', 'integer', 'min:0'],
            'format' => ['nullable', 'string', 'max:120'],
            'fileSize' => ['nullable', 'string', 'max:40'],
            'pages' => ['nullable', 'integer', 'min:1'],
            'language' => ['nullable', 'string', 'max:80'],
            'ageGroup' => ['nullable', 'string', 'max:30'],
            'skills' => ['nullable', 'array'],
            'learningOutcomes' => ['nullable', 'array'],
            'howToUse' => ['nullable', 'string'],
            'productFaqs' => ['nullable', 'array'],
            'licence' => ['nullable', 'string', 'max:80'],
            'imageUrl' => ['nullable', 'string', 'max:500'],
            'bannerUrl' => ['nullable', 'string', 'max:500'],
            'portraitBannerUrl' => ['nullable', 'string', 'max:500'],
            'galleryUrls' => ['nullable', 'array'],
            'pdfFilename' => ['nullable', 'string', 'max:255'],
            'pdfStoragePath' => ['nullable', 'string', 'max:500'],
            'pdfSizeBytes' => ['nullable', 'integer'],
            'pdfMimeType' => ['nullable', 'string', 'max:100'],
            'hasRealPdf' => ['nullable', 'boolean'],
            'shortDescription' => ['nullable', 'string', 'max:500'],
            'metaTitle' => ['nullable', 'string', 'max:200'],
            'metaDescription' => ['nullable', 'string', 'max:500'],
            'imageAlt' => ['nullable', 'string', 'max:255'],
            'isNew' => ['nullable', 'boolean'],
            'isBestSeller' => ['nullable', 'boolean'],
            'isBundle' => ['nullable', 'boolean'],
            'isFree' => ['nullable', 'boolean'],
            'publishStatus' => ['nullable', 'string', 'in:published,draft,scheduled,archived'],
            'art' => ['nullable', 'string', 'max:60'],
            'accentBg' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
            'whatsIncluded' => ['nullable', 'array'],
            'tags' => ['nullable', 'array'],
            'active' => ['nullable', 'boolean'],
        ]);

        $publishStatus = $data['publishStatus'] ?? 'draft';
        $isFree = (bool) ($data['isFree'] ?? false);

        if ($publishStatus === 'published' && ! $isFree) {
            if ($err = $this->checkPublishGate($data['pdfFilename'] ?? null, $data['imageUrl'] ?? null, (int) $data['price'])) {
                return response()->json(['error' => $err], 422);
            }
        }

        $baseSlug = Str::slug($data['slug'] ?: $data['title']);
        $slug = $baseSlug ?: 'product-' . time();
        while (Product::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        $product = Product::create([
            'external_id' => 'prod-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'slug' => $slug,
            'title' => trim($data['title']),
            'subtitle' => trim($data['subtitle'] ?? ''),
            'category' => $data['category'],
            'price' => (int) $data['price'],
            'compare_at_price' => $data['compareAtPrice'] ?? null,
            'sale_price' => $data['salePrice'] ?? null,
            'format' => $data['format'] ?? 'PDF (A4 + US Letter)',
            'file_size' => $data['fileSize'] ?? '0 MB',
            'pages' => (int) ($data['pages'] ?? 1),
            'language' => $data['language'] ?? 'English',
            'age_group' => $data['ageGroup'] ?? null,
            'skills' => $data['skills'] ?? [],
            'learning_outcomes' => $data['learningOutcomes'] ?? [],
            'how_to_use' => $data['howToUse'] ?? null,
            'product_faqs' => $data['productFaqs'] ?? [],
            'licence' => $data['licence'] ?? 'Personal Use',
            'image_url' => $data['imageUrl'] ?? null,
            'banner_url' => $data['bannerUrl'] ?? null,
            'portrait_banner_url' => $data['portraitBannerUrl'] ?? null,
            'gallery_urls' => $data['galleryUrls'] ?? [],
            'pdf_filename' => $data['pdfFilename'] ?? null,
            'pdf_storage_path' => $data['pdfStoragePath'] ?? null,
            'pdf_size_bytes' => $data['pdfSizeBytes'] ?? null,
            'pdf_mime_type' => $data['pdfMimeType'] ?? null,
            'has_real_pdf' => ! empty($data['pdfFilename']),
            'short_description' => $data['shortDescription'] ?? null,
            'meta_title' => $data['metaTitle'] ?? null,
            'meta_description' => $data['metaDescription'] ?? null,
            'image_alt' => $data['imageAlt'] ?? null,
            'is_new' => (bool) ($data['isNew'] ?? true),
            'is_best_seller' => (bool) ($data['isBestSeller'] ?? false),
            'is_bundle' => (bool) ($data['isBundle'] ?? ($data['category'] === 'bundles')),
            'is_free' => $isFree,
            'publish_status' => $publishStatus,
            'art' => $data['art'] ?? 'planner-daily',
            'accent_bg' => $data['accentBg'] ?? 'bg-[#F3DFD6]',
            'description' => $data['description'] ?? ($data['subtitle'] ?? ''),
            'whats_included' => $data['whatsIncluded'] ?? [],
            'tags' => $data['tags'] ?? [],
            'active' => $data['active'] ?? true,
        ]);

        ActivityLog::record('Admin', "Created edition: {$product->title}");

        return response()->json(['product' => $product->toAdminArray()], 201);
    }

    public function update(Request $request, string $externalId): JsonResponse
    {
        $product = Product::where('external_id', $externalId)->first();
        if (! $product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        $input = $request->all();
        $nextStatus = $input['publishStatus'] ?? $product->publish_status;
        $nextPdf = array_key_exists('pdfFilename', $input) ? $input['pdfFilename'] : $product->pdf_filename;
        $nextImage = array_key_exists('imageUrl', $input) ? $input['imageUrl'] : $product->image_url;
        $nextPrice = array_key_exists('price', $input) ? (int) $input['price'] : (int) $product->price;
        $nextFree = array_key_exists('isFree', $input) ? (bool) $input['isFree'] : (bool) $product->is_free;

        if ($nextStatus === 'published' && ! $nextFree) {
            if ($err = $this->checkPublishGate($nextPdf, $nextImage, $nextPrice)) {
                return response()->json(['error' => $err], 422);
            }
        }

        $map = [
            'title' => 'title',
            'slug' => 'slug',
            'subtitle' => 'subtitle',
            'category' => 'category',
            'price' => 'price',
            'compareAtPrice' => 'compare_at_price',
            'salePrice' => 'sale_price',
            'format' => 'format',
            'fileSize' => 'file_size',
            'pages' => 'pages',
            'language' => 'language',
            'ageGroup' => 'age_group',
            'skills' => 'skills',
            'learningOutcomes' => 'learning_outcomes',
            'howToUse' => 'how_to_use',
            'productFaqs' => 'product_faqs',
            'licence' => 'licence',
            'imageUrl' => 'image_url',
            'bannerUrl' => 'banner_url',
            'portraitBannerUrl' => 'portrait_banner_url',
            'galleryUrls' => 'gallery_urls',
            'pdfFilename' => 'pdf_filename',
            'pdfStoragePath' => 'pdf_storage_path',
            'pdfSizeBytes' => 'pdf_size_bytes',
            'pdfMimeType' => 'pdf_mime_type',
            'hasRealPdf' => 'has_real_pdf',
            'shortDescription' => 'short_description',
            'metaTitle' => 'meta_title',
            'metaDescription' => 'meta_description',
            'imageAlt' => 'image_alt',
            'isNew' => 'is_new',
            'isBestSeller' => 'is_best_seller',
            'isBundle' => 'is_bundle',
            'isFree' => 'is_free',
            'freeStartsAt' => 'free_starts_at',
            'freeEndsAt' => 'free_ends_at',
            'freeCountries' => 'free_countries',
            'publishStatus' => 'publish_status',
            'art' => 'art',
            'accentBg' => 'accent_bg',
            'description' => 'description',
            'whatsIncluded' => 'whats_included',
            'tags' => 'tags',
            'active' => 'active',
        ];

        $oldSlug = $product->slug;
        $wasFree = (bool) $product->is_free;
        foreach ($map as $camel => $snake) {
            if (array_key_exists($camel, $input)) {
                $product->{$snake} = $input[$camel];
            }
        }
        $product->has_real_pdf = ! empty($product->pdf_filename);
        $product->save();

        if ($wasFree !== (bool) $product->is_free) {
            $actor = $request->user()?->name ?: 'Admin';
            $stateLabel = $product->is_free ? 'turned ON freebie' : 'turned OFF freebie';
            ActivityLog::record('Freebies', "{$actor} {$stateLabel} for {$product->title}");
        }

        if ($oldSlug && $product->slug && $oldSlug !== $product->slug) {
            \App\Models\RedirectRule::updateOrCreate(
                ['from_path' => "/product/{$oldSlug}"],
                [
                    'external_id' => 'red-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                    'to_path' => "/product/{$product->slug}",
                    'status_code' => 301,
                ]
            );
        }

        ActivityLog::record('Admin', "Updated edition: {$product->title}");

        return response()->json(['product' => $product->toAdminArray()]);
    }

    public function duplicate(string $externalId): JsonResponse
    {
        $source = Product::where('external_id', $externalId)->first();
        if (! $source) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        $copy = $source->replicate();
        $copy->external_id = 'prod-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        $copySlug = $source->slug . '-copy-' . substr(bin2hex(random_bytes(2)), 0, 3);
        while (Product::withTrashed()->where('slug', $copySlug)->exists()) {
            $copySlug = $source->slug . '-copy-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }
        $copy->slug = $copySlug;
        $copy->title = $source->title . ' (Copy)';
        $copy->publish_status = 'draft';
        $copy->save();

        ActivityLog::record('Admin', "Duplicated edition: {$copy->title}");

        return response()->json(['product' => $copy->toAdminArray()], 201);
    }

    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['string'],
            'action' => ['required', 'string', 'in:publish,archive,draft,delete'],
        ]);

        $affected = 0;
        $skipped = [];

        $products = Product::whereIn('external_id', $data['ids'])->get();
        foreach ($products as $p) {
            if ($data['action'] === 'delete') {
                $p->delete();
                $affected++;
                continue;
            }
            if ($data['action'] === 'publish' && ! $p->is_free) {
                if ($this->checkPublishGate($p->pdf_filename, $p->image_url, (int) $p->price)) {
                    $skipped[] = $p->external_id;
                    continue;
                }
            }
            $p->publish_status = $data['action'] === 'publish' ? 'published' : ($data['action'] === 'archive' ? 'archived' : 'draft');
            $p->save();
            $affected++;
        }

        $all = Product::with('reviews')->orderBy('id')->get()->map(fn (Product $p) => $p->toAdminArray())->values();

        return response()->json([
            'ok' => true,
            'affected' => $affected,
            'skipped' => $skipped,
            'products' => $all,
        ]);
    }

    public function destroy(string $externalId): JsonResponse
    {
        $product = Product::where('external_id', $externalId)->first();
        if (! $product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        $title = $product->title;
        $product->delete();
        ActivityLog::record('Admin', "Deleted edition: {$title}");

        return response()->json(['ok' => true]);
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'kind' => ['required', 'in:pdf,image'],
            'slot' => ['nullable', 'string', 'max:50'],
            'file' => ['required', 'file'],
        ]);

        $kind = $request->input('kind');
        $slot = $request->input('slot', 'asset');
        $file = $request->file('file');

        $bytes = $file->getSize() ?: 0;
        $maxBytes = $kind === 'pdf' ? 50 * 1024 * 1024 : 15 * 1024 * 1024;
        if ($bytes > $maxBytes) {
            return response()->json(['error' => 'File exceeds maximum allowed size.'], 422);
        }

        $head = file_get_contents($file->getRealPath(), false, null, 0, 16) ?: '';
        $ext = strtolower($file->getClientOriginalExtension());

        if ($kind === 'pdf') {
            if ($ext !== 'pdf' || ! str_starts_with($head, '%PDF-')) {
                return response()->json(['error' => 'Invalid PDF file (magic-byte check failed).'], 422);
            }
            $filename = time() . '-' . Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) . '.pdf';
            Storage::disk('local')->putFileAs('pdfs', $file, $filename);

            $pageCount = 1;
            try {
                $parser = new Parser();
                $pdf = $parser->parseFile(Storage::disk('local')->path("pdfs/{$filename}"));
                $pageCount = max(1, count($pdf->getPages()));
            } catch (\Throwable) {
                $pageCount = 1;
            }

            return response()->json([
                'file' => [
                    'kind' => 'pdf',
                    'slot' => $slot,
                    'filename' => $filename,
                    'originalName' => $file->getClientOriginalName(),
                    'url' => "/api/v1/admin/uploads/private/{$filename}",
                    'sizeBytes' => $bytes,
                    'sizeLabel' => $this->formatBytes($bytes),
                    'mimeType' => 'application/pdf',
                    'pageCount' => $pageCount,
                    'storage' => 'private',
                    'uploadedAt' => now()->toIso8601String(),
                ],
            ]);
        }

        $isPng = str_starts_with($head, "\x89PNG\r\n\x1a\n");
        $isJpeg = str_starts_with($head, "\xFF\xD8\xFF");
        $isWebp = str_starts_with($head, 'RIFF') && str_contains($head, 'WEBP');

        if (! ($isPng || $isJpeg || $isWebp)) {
            return response()->json(['error' => 'Invalid image file (PNG, JPEG, or WebP magic bytes required).'], 422);
        }

        $safeExt = $isPng ? 'png' : ($isWebp ? 'webp' : 'jpg');
        $filename = time() . '-' . Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) . '.' . $safeExt;
        Storage::disk('public')->putFileAs('products', $file, $filename);

        return response()->json([
            'file' => [
                'kind' => 'image',
                'slot' => $slot,
                'filename' => $filename,
                'originalName' => $file->getClientOriginalName(),
                'url' => "/storage/products/{$filename}",
                'sizeBytes' => $bytes,
                'sizeLabel' => $this->formatBytes($bytes),
                'mimeType' => $file->getMimeType() ?: "image/{$safeExt}",
                'storage' => 'public',
                'uploadedAt' => now()->toIso8601String(),
            ],
        ]);
    }

    public function previewPrivatePdf(string $filename): BinaryFileResponse|JsonResponse
    {
        $safe = basename($filename);
        $path = Storage::disk('local')->path("pdfs/{$safe}");
        if (! file_exists($path)) {
            return response()->json(['error' => 'PDF not found.'], 404);
        }

        return response()->file($path, ['Content-Type' => 'application/pdf']);
    }

    public function deleteUpload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:pdf,image'],
            'filename' => ['required', 'string'],
        ]);

        $safe = basename($data['filename']);
        if ($data['kind'] === 'pdf') {
            Storage::disk('local')->delete("pdfs/{$safe}");
        } else {
            Storage::disk('public')->delete("products/{$safe}");
        }

        return response()->json(['ok' => true]);
    }

    private function checkPublishGate(?string $pdfFilename, ?string $imageUrl, int $price): ?string
    {
        if (empty($pdfFilename)) {
            return 'Upload a PDF file before publishing a paid product.';
        }
        if (empty($imageUrl)) {
            return 'Upload a cover image before publishing.';
        }
        if ($price <= 0) {
            return 'Set a price greater than ₹0 before publishing.';
        }
        return null;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        return max(1, round($bytes / 1024)) . ' KB';
    }
}
