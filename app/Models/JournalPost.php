<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class JournalPost extends Model
{
    use SoftDeletes;

    private const DEBUG_PATTERNS = [
        '/https?:\/\/127\.0\.0\.1/i',
        '/https?:\/\/localhost:\d+\/api\//i',
        '/\/api\/v1\/admin\//i',
        '/CORS Method Not Found/i',
        '/Response body is not available to scripts/i',
        '/Stack trace:/i',
        '/SQLSTATE\[/i',
    ];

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
        'published_at_label', 'author', 'art', 'image_url', 'cover_suggestion',
        'image_alt', 'body', 'linked_product_ids', 'meta_title', 'meta_description',
        'keywords_used', 'faqs', 'internal_links', 'target_country',
        'published', 'status', 'scheduled_at', 'featured',
        'views_count', 'reads_completed_count', 'ad_clicks_count',
    ];

    protected function casts(): array
    {
        return [
            'body' => 'array',
            'linked_product_ids' => 'array',
            'keywords_used' => 'array',
            'faqs' => 'array',
            'internal_links' => 'array',
            'published' => 'boolean',
            'featured' => 'boolean',
            'scheduled_at' => 'datetime',
            'views_count' => 'integer',
            'reads_completed_count' => 'integer',
            'ad_clicks_count' => 'integer',
        ];
    }

    public static function formatReadTime(?string $raw, array $body = []): string
    {
        $clean = trim((string) $raw);
        if ($clean !== '') {
            if (preg_match('/^(\d+)$/', $clean, $m)) {
                return "{$m[1]} min read";
            }
            if (str_contains(strtolower($clean), 'min')) {
                return $clean;
            }
        }
        $words = str_word_count(implode(' ', array_map(fn ($x) => is_string($x) ? strip_tags($x) : '', $body)));
        $mins = max(1, (int) ceil($words / 220));

        return "{$mins} min read";
    }

    public static function containsDebugText(string $text): bool
    {
        foreach (self::DEBUG_PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function publishDueScheduledPosts(): void
    {
        static::where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->get()
            ->each(function (JournalPost $post) {
                $post->status = 'published';
                $post->published = true;
                $post->published_at_label = now('Asia/Kolkata')->format('d M Y');
                $post->save();
            });
    }

    public function saveVersion(string $note = 'Saved draft', ?int $userId = null): void
    {
        DB::table('journal_post_versions')->insert([
            'journal_post_id' => $this->id,
            'note' => mb_substr($note, 0, 160),
            'snapshot' => json_encode($this->toApiArray()),
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function toApiArray(): array
    {
        $body = is_array($this->body) ? $this->body : [];

        return [
            'id' => $this->external_id,
            'slug' => $this->slug,
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'category' => $this->category,
            'readTime' => self::formatReadTime($this->read_time, $body),
            'publishedAt' => $this->published_at_label,
            'author' => $this->author ?: 'Vishu eStore Studio',
            'art' => $this->art,
            'imageUrl' => $this->image_url,
            'coverSuggestion' => $this->cover_suggestion,
            'imageAlt' => $this->image_alt,
            'body' => $body,
            'linkedProductIds' => is_array($this->linked_product_ids) ? array_values($this->linked_product_ids) : [],
            'metaTitle' => $this->meta_title,
            'metaDescription' => $this->meta_description,
            'keywordsUsed' => is_array($this->keywords_used) ? array_values($this->keywords_used) : [],
            'faqs' => is_array($this->faqs) ? array_values($this->faqs) : [],
            'internalLinks' => is_array($this->internal_links) ? array_values($this->internal_links) : [],
            'targetCountry' => $this->target_country ?: 'WORLDWIDE',
            'published' => (bool) $this->published,
            'status' => $this->status ?: ($this->published ? 'published' : 'draft'),
            'scheduledAt' => $this->scheduled_at?->toIso8601String(),
            'featured' => (bool) $this->featured,
            'viewsCount' => (int) ($this->views_count ?? 0),
            'readsCompletedCount' => (int) ($this->reads_completed_count ?? 0),
            'adClicksCount' => (int) ($this->ad_clicks_count ?? 0),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'deletedAt' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
