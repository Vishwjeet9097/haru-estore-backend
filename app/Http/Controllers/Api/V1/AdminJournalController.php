<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\JournalPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminJournalController extends Controller
{
    public function publicIndex(): JsonResponse
    {
        JournalPost::publishDueScheduledPosts();
        $posts = JournalPost::where('published', true)
            ->orderByDesc('featured')
            ->orderByDesc('id')
            ->get()
            ->map(fn (JournalPost $p) => $p->toApiArray())
            ->values();

        return response()->json(['posts' => $posts]);
    }

    public function publicShow(string $slug): JsonResponse
    {
        JournalPost::publishDueScheduledPosts();
        $post = JournalPost::where('slug', $slug)
            ->where('published', true)
            ->first();

        if (! $post) {
            return response()->json(['error' => 'Journal post not found.'], 404);
        }

        return response()->json(['post' => $post->toApiArray()]);
    }

    public function recordEvent(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'event' => ['required', 'in:view,read_complete,ad_click'],
        ]);
        $post = JournalPost::where('slug', $slug)->where('published', true)->first();
        if (! $post) {
            return response()->json(['ok' => false], 404);
        }
        $col = match ($data['event']) {
            'view' => 'views_count',
            'read_complete' => 'reads_completed_count',
            'ad_click' => 'ad_clicks_count',
        };
        $post->increment($col);

        return response()->json(['ok' => true]);
    }

    public function listVersions(string $externalId): JsonResponse
    {
        $post = JournalPost::withTrashed()->where('external_id', $externalId)->first();
        if (! $post) {
            return response()->json(['error' => 'Post not found.'], 404);
        }
        $versions = \Illuminate\Support\Facades\DB::table('journal_post_versions')
            ->where('journal_post_id', $post->id)
            ->latest('id')
            ->limit(20)
            ->get(['id', 'note', 'created_at', 'snapshot'])
            ->map(fn ($v) => [
                'id' => $v->id,
                'note' => $v->note,
                'createdAt' => $v->created_at,
                'snapshot' => json_decode((string) $v->snapshot, true),
            ]);

        return response()->json(['versions' => $versions]);
    }

    public function restoreVersion(string $externalId, int $versionId): JsonResponse
    {
        $post = JournalPost::where('external_id', $externalId)->first();
        if (! $post) {
            return response()->json(['error' => 'Post not found.'], 404);
        }
        $ver = \Illuminate\Support\Facades\DB::table('journal_post_versions')
            ->where('journal_post_id', $post->id)
            ->where('id', $versionId)
            ->first();
        if (! $ver) {
            return response()->json(['error' => 'Version not found.'], 404);
        }
        $snap = json_decode((string) $ver->snapshot, true);
        if (is_array($snap)) {
            $post->update([
                'title' => (string) ($snap['title'] ?? $post->title),
                'excerpt' => (string) ($snap['excerpt'] ?? $post->excerpt),
                'body' => is_array($snap['body'] ?? null) ? $snap['body'] : $post->body,
                'read_time' => (string) ($snap['readTime'] ?? $post->read_time),
                'meta_title' => (string) ($snap['metaTitle'] ?? $post->meta_title),
                'meta_description' => (string) ($snap['metaDescription'] ?? $post->meta_description),
                'faqs' => is_array($snap['faqs'] ?? null) ? $snap['faqs'] : $post->faqs,
                'linked_product_ids' => is_array($snap['linkedProductIds'] ?? null) ? $snap['linkedProductIds'] : $post->linked_product_ids,
            ]);
            $post->saveVersion("Restored from version #{$versionId}");
        }

        return response()->json(['post' => $post->fresh()->toApiArray()]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = $request->boolean('trashed')
            ? JournalPost::onlyTrashed()
            : ($request->boolean('withTrashed') ? JournalPost::withTrashed() : JournalPost::query());

        $posts = $query
            ->orderByDesc('featured')
            ->orderByDesc('id')
            ->get()
            ->map(fn (JournalPost $p) => $p->toApiArray())
            ->values();

        return response()->json(['posts' => $posts]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:200'],
            'slug' => ['nullable', 'string', 'max:160'],
            'excerpt' => ['required', 'string', 'min:4', 'max:500'],
            'category' => ['required', 'string', 'max:80'],
            'readTime' => ['nullable', 'string', 'max:40'],
            'publishedAt' => ['nullable', 'string', 'max:40'],
            'author' => ['nullable', 'string', 'max:120'],
            'art' => ['nullable', 'string', 'max:60'],
            'imageUrl' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'array', 'min:1'],
            'body.*' => ['string'],
            'metaTitle' => ['nullable', 'string', 'max:200'],
            'metaDescription' => ['nullable', 'string', 'max:500'],
            'published' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'boolean'],
        ]);

        $paragraphs = array_values(array_filter(
            array_map(static fn ($line) => trim((string) $line), $data['body']),
            static fn (string $line) => $line !== ''
        ));

        if (count($paragraphs) === 0) {
            return response()->json(['error' => 'Add at least one paragraph in the article body.'], 422);
        }

        $joined = implode("\n", [
            (string) $data['title'],
            (string) $data['excerpt'],
            implode("\n", $paragraphs),
            (string) ($data['metaTitle'] ?? ''),
            (string) ($data['metaDescription'] ?? ''),
        ]);
        if (JournalPost::containsDebugText($joined)) {
            return response()->json([
                'error' => 'Public article fields cannot contain internal API URLs, CORS errors, or debug text. Please remove them and try again.',
            ], 422);
        }

        $baseSlug = Str::slug($data['slug'] ?? $data['title']) ?: 'journal-note-' . time();
        $slug = $baseSlug;
        while (JournalPost::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        $wordCount = str_word_count(strip_tags(implode(' ', $paragraphs)));
        $estimatedMinutes = max(1, (int) ceil($wordCount / 180));
        $isFeatured = (bool) ($data['featured'] ?? false);

        if ($isFeatured) {
            JournalPost::where('featured', true)->update(['featured' => false]);
        }

        $post = JournalPost::create([
            'external_id' => 'post-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
            'slug' => $slug,
            'title' => trim($data['title']),
            'excerpt' => trim($data['excerpt']),
            'category' => trim($data['category']),
            'read_time' => JournalPost::formatReadTime($data['readTime'] ?? null, $paragraphs),
            'published_at_label' => trim($data['publishedAt'] ?? '') ?: now('Asia/Kolkata')->format('d M Y'),
            'author' => trim($data['author'] ?? '') ?: 'Vishu eStore Studio',
            'art' => trim($data['art'] ?? '') ?: 'planner-weekly',
            'image_url' => ! empty($data['imageUrl']) ? trim((string) $data['imageUrl']) : null,
            'cover_suggestion' => $request->input('coverSuggestion'),
            'image_alt' => $request->input('imageAlt'),
            'body' => $paragraphs,
            'linked_product_ids' => is_array($request->input('linkedProductIds')) ? array_slice(array_values(array_filter($request->input('linkedProductIds'))), 0, 3) : null,
            'meta_title' => ! empty($data['metaTitle']) ? trim((string) $data['metaTitle']) : trim($data['title']) . ' | Vishu eStore Journal',
            'meta_description' => ! empty($data['metaDescription']) ? trim((string) $data['metaDescription']) : trim($data['excerpt']),
            'keywords_used' => is_array($request->input('keywordsUsed')) ? $request->input('keywordsUsed') : null,
            'faqs' => is_array($request->input('faqs')) ? $request->input('faqs') : null,
            'internal_links' => is_array($request->input('internalLinks')) ? $request->input('internalLinks') : null,
            'target_country' => trim((string) ($request->input('targetCountry') ?: 'WORLDWIDE')),
            'published' => array_key_exists('published', $data) ? (bool) $data['published'] : true,
            'status' => $request->input('status') ?: ((array_key_exists('published', $data) && ! $data['published']) ? 'draft' : 'published'),
            'scheduled_at' => $request->input('scheduledAt') ?: null,
            'featured' => $isFeatured,
        ]);

        $post->saveVersion('Initial save', $request->user()?->id);

        ActivityLog::record('Admin', "Created journal post: {$post->title}");

        return response()->json(['post' => $post->toApiArray()], 201);
    }

    public function update(Request $request, string $externalId): JsonResponse
    {
        $post = JournalPost::where('external_id', $externalId)->first();
        if (! $post) {
            return response()->json(['error' => 'Journal post not found.'], 404);
        }

        $data = $request->validate([
            'title' => ['nullable', 'string', 'min:2', 'max:200'],
            'slug' => ['nullable', 'string', 'max:160'],
            'excerpt' => ['nullable', 'string', 'min:4', 'max:500'],
            'category' => ['nullable', 'string', 'max:80'],
            'readTime' => ['nullable', 'string', 'max:40'],
            'publishedAt' => ['nullable', 'string', 'max:40'],
            'author' => ['nullable', 'string', 'max:120'],
            'art' => ['nullable', 'string', 'max:60'],
            'imageUrl' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'array'],
            'body.*' => ['string'],
            'metaTitle' => ['nullable', 'string', 'max:200'],
            'metaDescription' => ['nullable', 'string', 'max:500'],
            'published' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'boolean'],
        ]);

        if (isset($data['slug']) && trim($data['slug']) !== '') {
            $nextSlug = Str::slug($data['slug']) ?: $post->slug;
            $conflict = JournalPost::withTrashed()
                ->where('slug', $nextSlug)
                ->where('id', '!=', $post->id)
                ->exists();
            if ($conflict) {
                return response()->json(['error' => "Slug \"{$nextSlug}\" is already in use."], 422);
            }
            $post->slug = $nextSlug;
        }

        if (array_key_exists('title', $data)) $post->title = trim((string) $data['title']);
        if (array_key_exists('excerpt', $data)) $post->excerpt = trim((string) $data['excerpt']);
        if (array_key_exists('category', $data)) $post->category = trim((string) $data['category']);
        if (array_key_exists('readTime', $data)) $post->read_time = JournalPost::formatReadTime($data['readTime'], is_array($post->body) ? $post->body : []);
        if (array_key_exists('publishedAt', $data)) $post->published_at_label = trim((string) $data['publishedAt']);
        if (array_key_exists('author', $data)) $post->author = trim((string) $data['author']);
        if (array_key_exists('art', $data)) $post->art = trim((string) $data['art']);
        if (array_key_exists('imageUrl', $data)) {
            $post->image_url = ! empty($data['imageUrl']) ? trim((string) $data['imageUrl']) : null;
        }
        if ($request->has('coverSuggestion')) $post->cover_suggestion = $request->input('coverSuggestion');
        if ($request->has('imageAlt')) $post->image_alt = $request->input('imageAlt');
        if ($request->has('linkedProductIds') && is_array($request->input('linkedProductIds'))) {
            $post->linked_product_ids = array_slice(array_values(array_filter($request->input('linkedProductIds'))), 0, 3);
        }
        if ($request->has('keywordsUsed')) $post->keywords_used = is_array($request->input('keywordsUsed')) ? $request->input('keywordsUsed') : null;
        if ($request->has('faqs')) $post->faqs = is_array($request->input('faqs')) ? $request->input('faqs') : null;
        if ($request->has('internalLinks')) $post->internal_links = is_array($request->input('internalLinks')) ? $request->input('internalLinks') : null;
        if ($request->has('targetCountry')) $post->target_country = trim((string) $request->input('targetCountry')) ?: 'WORLDWIDE';
        if ($request->has('status')) $post->status = trim((string) $request->input('status'));
        if ($request->has('scheduledAt')) $post->scheduled_at = $request->input('scheduledAt') ?: null;

        if (array_key_exists('body', $data) && is_array($data['body'])) {
            $paragraphs = array_values(array_filter(
                array_map(static fn ($line) => trim((string) $line), $data['body']),
                static fn (string $line) => $line !== ''
            ));
            if (count($paragraphs) === 0) {
                return response()->json(['error' => 'Article body must contain at least one paragraph.'], 422);
            }
            $post->body = $paragraphs;
        }
        if (array_key_exists('metaTitle', $data)) $post->meta_title = $data['metaTitle'] ? trim((string) $data['metaTitle']) : null;
        if (array_key_exists('metaDescription', $data)) $post->meta_description = $data['metaDescription'] ? trim((string) $data['metaDescription']) : null;

        // Block internal API URLs, CORS messages, or stack traces from public fields
        $joined = implode("\n", [
            (string) $post->title,
            (string) $post->excerpt,
            implode("\n", is_array($post->body) ? $post->body : []),
            (string) ($post->meta_title ?? ''),
            (string) ($post->meta_description ?? ''),
        ]);
        if (JournalPost::containsDebugText($joined)) {
            return response()->json([
                'error' => 'Public article fields cannot contain internal API URLs, CORS errors, or debug text.',
            ], 422);
        }

        if (array_key_exists('published', $data)) {
            $post->published = (bool) $data['published'];
            if (! $request->has('status')) {
                $post->status = $post->published ? 'published' : 'draft';
            }
        }
        if (array_key_exists('featured', $data)) {
            $isFeatured = (bool) $data['featured'];
            if ($isFeatured) {
                JournalPost::where('id', '!=', $post->id)->where('featured', true)->update(['featured' => false]);
            }
            $post->featured = $isFeatured;
        }

        $post->save();
        $post->saveVersion('Updated post', $request->user()?->id);
        ActivityLog::record('Admin', "Updated journal post: {$post->title}");

        return response()->json(['post' => $post->toApiArray()]);
    }

    public function destroy(string $externalId): JsonResponse
    {
        $post = JournalPost::where('external_id', $externalId)->first();
        if (! $post) {
            return response()->json(['error' => 'Journal post not found.'], 404);
        }

        $title = $post->title;
        $post->delete();
        ActivityLog::record('Admin', "Soft-deleted journal post: {$title}");

        return response()->json(['ok' => true]);
    }

    public function restore(string $externalId): JsonResponse
    {
        $post = JournalPost::onlyTrashed()->where('external_id', $externalId)->first();
        if (! $post) {
            return response()->json(['error' => 'Deleted journal post not found.'], 404);
        }

        $post->restore();
        ActivityLog::record('Admin', "Restored journal post: {$post->title}");

        return response()->json(['post' => $post->toApiArray()]);
    }
}
