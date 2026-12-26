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
        $post = JournalPost::where('slug', $slug)
            ->where('published', true)
            ->first();

        if (! $post) {
            return response()->json(['error' => 'Journal post not found.'], 404);
        }

        return response()->json(['post' => $post->toApiArray()]);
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
            'read_time' => trim($data['readTime'] ?? '') ?: "{$estimatedMinutes} min read",
            'published_at_label' => trim($data['publishedAt'] ?? '') ?: now('Asia/Kolkata')->format('d M Y'),
            'author' => trim($data['author'] ?? '') ?: 'Haru Studio',
            'art' => trim($data['art'] ?? '') ?: 'planner-weekly',
            'image_url' => ! empty($data['imageUrl']) ? trim((string) $data['imageUrl']) : null,
            'body' => $paragraphs,
            'meta_title' => ! empty($data['metaTitle']) ? trim((string) $data['metaTitle']) : trim($data['title']) . ' | Haru Journal',
            'meta_description' => ! empty($data['metaDescription']) ? trim((string) $data['metaDescription']) : trim($data['excerpt']),
            'published' => array_key_exists('published', $data) ? (bool) $data['published'] : true,
            'featured' => $isFeatured,
        ]);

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
        if (array_key_exists('readTime', $data)) $post->read_time = trim((string) $data['readTime']);
        if (array_key_exists('publishedAt', $data)) $post->published_at_label = trim((string) $data['publishedAt']);
        if (array_key_exists('author', $data)) $post->author = trim((string) $data['author']);
        if (array_key_exists('art', $data)) $post->art = trim((string) $data['art']);
        if (array_key_exists('imageUrl', $data)) {
            $post->image_url = ! empty($data['imageUrl']) ? trim((string) $data['imageUrl']) : null;
        }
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
        if (array_key_exists('published', $data)) $post->published = (bool) $data['published'];
        if (array_key_exists('featured', $data)) {
            $isFeatured = (bool) $data['featured'];
            if ($isFeatured) {
                JournalPost::where('id', '!=', $post->id)->where('featured', true)->update(['featured' => false]);
            }
            $post->featured = $isFeatured;
        }

        $post->save();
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
