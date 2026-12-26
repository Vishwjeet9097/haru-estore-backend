<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'external_id', 'slug', 'product_key', 'title', 'subtitle', 'category',
        'price', 'compare_at_price', 'sale_price', 'format', 'file_size', 'pages',
        'language', 'age_group', 'skills', 'learning_outcomes', 'how_to_use',
        'product_faqs', 'licence', 'age_note', 'image_url', 'square_thumb_url',
        'banner_url', 'portrait_banner_url', 'social_poster_url', 'gallery_urls',
        'pdf_filename', 'pdf_storage_path', 'pdf_size_bytes', 'pdf_mime_type',
        'month_illustrations', 'has_real_pdf', 'pdf_sizes', 'preview_pages',
        'short_description', 'meta_title', 'meta_description', 'image_alt',
        'is_new', 'is_best_seller', 'is_bundle', 'is_free', 'is_demo',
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
            'is_demo' => 'boolean',
            'active' => 'boolean',
            'scheduled_at' => 'datetime',
        ];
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
