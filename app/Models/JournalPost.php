<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class JournalPost extends Model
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
    }

    protected $fillable = [
        'external_id', 'slug', 'title', 'excerpt', 'category', 'read_time',
        'published_at_label', 'author', 'art', 'image_url', 'body',
        'meta_title', 'meta_description', 'published', 'featured',
    ];

    protected function casts(): array
    {
        return [
            'body' => 'array',
            'published' => 'boolean',
            'featured' => 'boolean',
        ];
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'slug' => $this->slug,
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'category' => $this->category,
            'readTime' => $this->read_time,
            'publishedAt' => $this->published_at_label,
            'author' => $this->author,
            'art' => $this->art,
            'imageUrl' => $this->image_url,
            'body' => $this->body ?? [],
            'metaTitle' => $this->meta_title,
            'metaDescription' => $this->meta_description,
            'published' => (bool) $this->published,
            'featured' => (bool) $this->featured,
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'deletedAt' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
