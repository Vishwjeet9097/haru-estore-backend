<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        $refreshSitemap = static function () {
            \App\Services\SitemapGenerator::regenerate();
        };

        static::saved($refreshSitemap);
        static::deleted($refreshSitemap);
        static::restored($refreshSitemap);

        // Permanently delete associated PDF & uploaded images from storage only on permanent (force) delete
        // so soft-deleted products can still be safely restored from Trash.
        static::forceDeleted(static function (Product $product) {
            self::deleteAssociatedFiles($product);
            \App\Services\SitemapGenerator::regenerate();
        });
    }

    public static function deleteAssociatedFiles(Product $product): void
    {
        // 1. Delete PDF if no other product references it
        if (! empty($product->pdf_filename)) {
            $safePdf = basename((string) $product->pdf_filename);
            $stillUsed = Product::withTrashed()
                ->where('id', '!=', $product->id)
                ->where('pdf_filename', $product->pdf_filename)
                ->exists();
            if (! $stillUsed) {
                Storage::disk('local')->delete("pdfs/{$safePdf}");
                if (! empty($product->pdf_storage_path)) {
                    Storage::disk('local')->delete((string) $product->pdf_storage_path);
                }
            }
        }

        // 2. Delete uploaded images inside /storage/uploads/ if no other product references them
        $candidates = array_filter([
            $product->image_url,
            $product->square_thumb_url,
            $product->banner_url,
            $product->portrait_banner_url,
            $product->social_poster_url,
        ]);
        if (is_array($product->gallery_urls)) {
            foreach ($product->gallery_urls as $g) {
                if (is_string($g) && $g !== '') {
                    $candidates[] = $g;
                }
            }
        }

        foreach (array_unique($candidates) as $url) {
            $path = (string) parse_url((string) $url, PHP_URL_PATH);
            if (! str_contains($path, '/storage/uploads/')) {
                continue;
            }
            $rel = ltrim(substr($path, strpos($path, '/storage/') + strlen('/storage/')), '/');
            $stillUsed = Product::withTrashed()
                ->where('id', '!=', $product->id)
                ->where(function ($q) use ($url, $rel) {
                    $q->where('image_url', $url)
                        ->orWhere('square_thumb_url', $url)
                        ->orWhere('banner_url', $url)
                        ->orWhere('portrait_banner_url', $url)
                        ->orWhere('social_poster_url', $url)
                        ->orWhere('gallery_urls', 'like', "%{$rel}%");
                })
                ->exists();
            if (! $stillUsed) {
                Storage::disk('public')->delete($rel);
            }
        }
    }
    protected $fillable = [
        'external_id', 'slug', 'product_key', 'title', 'subtitle', 'category',
        'price', 'compare_at_price', 'sale_price', 'format', 'file_size', 'pages',
        'language', 'age_group', 'skills', 'learning_outcomes', 'how_to_use',
        'product_faqs', 'licence', 'age_note', 'image_url', 'square_thumb_url',
        'banner_url', 'portrait_banner_url', 'social_poster_url', 'gallery_urls',
        'pdf_filename', 'pdf_storage_path', 'pdf_size_bytes', 'pdf_mime_type',
        'month_illustrations', 'has_real_pdf', 'pdf_sizes', 'preview_pages',
        'short_description', 'meta_title', 'meta_description', 'image_alt',
        'is_new', 'is_best_seller', 'is_bundle', 'is_free', 'free_starts_at',
        'free_ends_at', 'free_countries', 'free_claims_count', 'is_demo',
        'publish_status', 'scheduled_at', 'art', 'accent_bg', 'description',
        'whats_included', 'tags', 'active',
    ];

    protected function casts(): array
    {
        return [
            'skills' => 'array',
            'learning_outcomes' => 'array',
            'product_faqs' => 'array',
            'gallery_urls' => 'array',
            'month_illustrations' => 'array',
            'pdf_sizes' => 'array',
            'preview_pages' => 'array',
            'whats_included' => 'array',
            'tags' => 'array',
            'has_real_pdf' => 'boolean',
            'is_new' => 'boolean',
            'is_best_seller' => 'boolean',
            'is_bundle' => 'boolean',
            'is_free' => 'boolean',
            'free_starts_at' => 'datetime',
            'free_ends_at' => 'datetime',
            'free_countries' => 'array',
            'free_claims_count' => 'integer',
            'is_demo' => 'boolean',
            'active' => 'boolean',
            'scheduled_at' => 'datetime',
        ];
    }

    public function isFreeRightNow(?string $country = null): bool
    {
        if (! $this->is_free) {
            return false;
        }
        $flag = SiteSetting::where('key', 'freebies_enabled')->value('value');
        if ($flag !== null && in_array(strtolower((string) $flag), ['0', 'false', 'off', 'no'], true)) {
            return false;
        }
        $now = now();
        if ($this->free_starts_at && $now->lt($this->free_starts_at)) {
            return false;
        }
        if ($this->free_ends_at && $now->gt($this->free_ends_at)) {
            return false;
        }
        $allowed = is_array($this->free_countries)
            ? array_values(array_filter(array_map('strtoupper', array_map('trim', $this->free_countries))))
            : [];
        if (! empty($allowed) && $country !== null && trim($country) !== '') {
            if (! in_array(strtoupper(trim($country)), $allowed, true)) {
                return false;
            }
        }

        return true;
    }

    public function effectivePrice(?string $country = null): int
    {
        if ($this->isFreeRightNow($country)) {
            return 0;
        }

        return $this->sale_price !== null ? (int) $this->sale_price : (int) $this->price;
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class)->latest();
    }

    public function toPublicArray(): array
    {
        $approvedReviews = $this->relationLoaded('reviews')
            ? $this->reviews->where('approved', true)->values()
            : $this->reviews()->where('approved', true)->get();

        return [
            'id' => $this->external_id,
            'slug' => $this->slug,
            'productKey' => $this->product_key,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'category' => $this->category,
            'price' => (int) $this->price,
            'compareAtPrice' => $this->compare_at_price ? (int) $this->compare_at_price : null,
            'salePrice' => $this->sale_price ? (int) $this->sale_price : null,
            'format' => $this->format,
            'fileSize' => $this->file_size,
            'pages' => (int) $this->pages,
            'language' => $this->language,
            'ageGroup' => $this->age_group,
            'skills' => $this->skills ?? [],
            'learningOutcomes' => $this->learning_outcomes ?? [],
            'howToUse' => $this->how_to_use,
            'productFaqs' => $this->product_faqs ?? [],
            'licence' => $this->licence,
            'ageNote' => $this->age_note,
            'imageUrl' => $this->image_url,
            'squareThumbUrl' => $this->square_thumb_url,
            'bannerUrl' => $this->banner_url,
            'portraitBannerUrl' => $this->portrait_banner_url,
            'socialPosterUrl' => $this->social_poster_url,
            'galleryUrls' => $this->gallery_urls ?? [],
            'hasRealPdf' => (bool) $this->has_real_pdf,
            'pdfSizes' => $this->pdf_sizes ?? [],
            'previewPages' => $this->preview_pages ?? [],
            'shortDescription' => $this->short_description,
            'metaTitle' => $this->meta_title,
            'metaDescription' => $this->meta_description,
            'imageAlt' => $this->image_alt,
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'isNew' => (bool) $this->is_new,
            'isBestSeller' => (bool) $this->is_best_seller,
            'isBundle' => (bool) $this->is_bundle,
            'isFree' => (bool) $this->is_free,
            'isFreeNow' => $this->isFreeRightNow(),
            'effectivePrice' => $this->effectivePrice(),
            'freeStartsAt' => $this->free_starts_at?->toIso8601String(),
            'freeEndsAt' => $this->free_ends_at?->toIso8601String(),
            'freeCountries' => is_array($this->free_countries) ? array_values($this->free_countries) : [],
            'freeClaimsCount' => (int) ($this->free_claims_count ?? 0),
            'isDemo' => (bool) $this->is_demo,
            'publishStatus' => $this->publish_status,
            'art' => $this->art,
            'accentBg' => $this->accent_bg,
            'description' => $this->description,
            'whatsIncluded' => $this->whats_included ?? [],
            'tags' => $this->tags ?? [],
            'reviews' => $approvedReviews->map(fn (ProductReview $r) => $r->toApiArray())->values()->all(),
            'active' => (bool) $this->active,
        ];
    }

    public function toAdminArray(): array
    {
        $base = $this->toPublicArray();
        $allReviews = $this->relationLoaded('reviews')
            ? $this->reviews
            : $this->reviews()->get();

        return array_merge($base, [
            'pdfFilename' => $this->pdf_filename,
            'pdfStoragePath' => $this->pdf_storage_path,
            'pdfSizeBytes' => $this->pdf_size_bytes,
            'pdfMimeType' => $this->pdf_mime_type,
            'monthIllustrations' => $this->month_illustrations,
            'scheduledAt' => $this->scheduled_at?->toIso8601String(),
            'reviews' => $allReviews->map(fn (ProductReview $r) => $r->toApiArray())->values()->all(),
        ]);
    }
}
