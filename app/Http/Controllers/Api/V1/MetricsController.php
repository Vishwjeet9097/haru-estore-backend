<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\JournalPost;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Privacy-friendly anonymous visitor & SEO performance metrics.
 * Zero IP addresses, zero cookies, zero personal data — safe for Indian & global privacy rules.
 */
class MetricsController extends Controller
{
    public function recordHit(Request $request): JsonResponse
    {
        if (! Schema::hasTable('page_views')) {
            return response()->json(['ok' => true, 'stored' => false]);
        }

        $data = $request->validate([
            'path' => ['required', 'string', 'max:255'],
            'pageType' => ['nullable', 'in:home,product,journal,shop,other'],
            'slug' => ['nullable', 'string', 'max:180'],
            'referrer' => ['nullable', 'string', 'max:500'],
            'device' => ['nullable', 'in:mobile,tablet,desktop'],
            'lcpMs' => ['nullable', 'integer', 'min:50', 'max:60000'],
        ]);

        $path = '/' . ltrim(parse_url($data['path'], PHP_URL_PATH) ?: '/', '/');
        // Never record private/admin paths
        foreach (['/admin', '/dashboard', '/login', '/register', '/account', '/checkout'] as $priv) {
            if (str_starts_with($path, $priv)) {
                return response()->json(['ok' => true, 'stored' => false]);
            }
        }

        $refHost = 'direct';
        if (! empty($data['referrer'])) {
            $parsedHost = strtolower((string) (parse_url($data['referrer'], PHP_URL_HOST) ?? ''));
            $parsedHost = preg_replace('/^www\./', '', $parsedHost) ?: '';
            if ($parsedHost !== '' && ! str_contains($parsedHost, 'vishuestore') && ! str_contains($parsedHost, 'localhost')) {
                $refHost = mb_substr($parsedHost, 0, 120);
            }
        }

        DB::table('page_views')->insert([
            'path' => mb_substr($path, 0, 255),
            'page_type' => $data['pageType'] ?? 'other',
            'slug' => ! empty($data['slug']) ? mb_substr($data['slug'], 0, 180) : null,
            'referrer_host' => $refHost,
            'device' => $data['device'] ?? 'desktop',
            'lcp_ms' => $data['lcpMs'] ?? null,
            'view_date' => now('Asia/Kolkata')->toDateString(),
            'created_at' => now(),
        ]);

        return response()->json(['ok' => true, 'stored' => true]);
    }

    public function summary(Request $request): JsonResponse
    {
        $days = max(7, min(90, (int) $request->query('days', 30)));
        $since = now('Asia/Kolkata')->subDays($days - 1)->toDateString();

        // Live SEO health audit across all published products
        $products = Product::where('active', true)
            ->where('publish_status', 'published')
            ->get(['id', 'external_id', 'title', 'slug', 'subtitle', 'description', 'meta_title', 'meta_description', 'image_url', 'image_alt', 'gallery_urls']);

        $posts = JournalPost::where('published', true)
            ->get(['slug', 'title', 'excerpt', 'meta_title', 'meta_description', 'image_url', 'image_alt', 'views_count']);

        $seoAudit = [
            'totalProducts' => $products->count(),
            'withMetaTitle' => 0,
            'withMetaDesc' => 0,
            'withCoverImage' => 0,
            'withGallery' => 0,
            'withAltText' => 0,
            'totalPosts' => $posts->count(),
        ];
        $postSeoScores = [];
        foreach ($posts as $post) {
            $hasTitle = ! empty(trim((string) ($post->meta_title ?: $post->title)));
            $hasDesc = ! empty(trim((string) ($post->meta_description ?: $post->excerpt)));
            $hasImg = ! empty(trim((string) $post->image_url));
            $hasAlt = ! empty(trim((string) ($post->image_alt ?: $post->title)));
            $score = ($hasTitle ? 25 : 0) + ($hasDesc ? 25 : 0) + ($hasImg ? 30 : 0) + ($hasAlt ? 20 : 0);
            $postSeoScores[] = [
                'slug' => $post->slug,
                'title' => $post->title,
                'views' => (int) ($post->views_count ?? 0),
                'seoScore' => $score,
                'missing' => array_values(array_filter([
                    ! $hasTitle ? 'Title' : null,
                    ! $hasDesc ? 'Description' : null,
                    ! $hasImg ? 'Banner image' : null,
                    ! $hasAlt ? 'Alt text' : null,
                ])),
            ];
        }
        $productSeoScores = [];

        foreach ($products as $p) {
            $hasTitle = ! empty(trim((string) ($p->meta_title ?: $p->title)));
            $hasDesc = ! empty(trim((string) ($p->meta_description ?: $p->subtitle ?: $p->description)));
            $hasCover = ! empty(trim((string) $p->image_url));
            $galleryCount = is_array($p->gallery_urls) ? count(array_filter($p->gallery_urls)) : 0;
            $hasAlt = ! empty(trim((string) ($p->image_alt ?: $p->title)));

            if ($hasTitle) $seoAudit['withMetaTitle']++;
            if ($hasDesc) $seoAudit['withMetaDesc']++;
            if ($hasCover) $seoAudit['withCoverImage']++;
            if ($galleryCount > 0) $seoAudit['withGallery']++;
            if ($hasAlt) $seoAudit['withAltText']++;

            $score = ($hasTitle ? 20 : 0) + ($hasDesc ? 20 : 0) + ($hasCover ? 25 : 0) + ($galleryCount > 0 ? 20 : 0) + ($hasAlt ? 15 : 0);
            $productSeoScores[] = [
                'slug' => $p->slug,
                'title' => $p->title,
                'seoScore' => $score,
                'galleryCount' => $galleryCount,
                'missing' => array_values(array_filter([
                    ! $hasTitle ? 'Title' : null,
                    ! $hasDesc ? 'Description' : null,
                    ! $hasCover ? 'Cover image' : null,
                    $galleryCount === 0 ? 'Gallery images' : null,
                    ! $hasAlt ? 'Alt text' : null,
                ])),
            ];
        }

        if (! Schema::hasTable('page_views')) {
            return response()->json([
                'tableReady' => false,
                'days' => $days,
                'totalViews' => 0,
                'todayViews' => 0,
                'productViews' => 0,
                'avgLcpMs' => null,
                'devices' => ['mobile' => 0, 'tablet' => 0, 'desktop' => 0],
                'dailyTrend' => [],
                'topProducts' => collect($productSeoScores)->take(5)->values()->all(),
                'topPosts' => collect($postSeoScores)->sortByDesc('views')->take(5)->values()->all(),
                'topReferrers' => [],
                'seoAudit' => $seoAudit,
                'productSeoScores' => $productSeoScores,
            ]);
        }

        $today = now('Asia/Kolkata')->toDateString();
        $base = DB::table('page_views')->where('view_date', '>=', $since);

        $totalViews = (clone $base)->count();
        $todayViews = DB::table('page_views')->where('view_date', $today)->count();
        $productViews = (clone $base)->where('page_type', 'product')->count();
        $avgLcp = (clone $base)->whereNotNull('lcp_ms')->avg('lcp_ms');

        $deviceRows = (clone $base)
            ->select('device', DB::raw('COUNT(*) as cnt'))
            ->groupBy('device')
            ->pluck('cnt', 'device');

        $dailyTrend = (clone $base)
            ->select('view_date as date', DB::raw('COUNT(*) as views'))
            ->groupBy('view_date')
            ->orderBy('view_date')
            ->get();

        $viewCountsBySlug = (clone $base)
            ->where('page_type', 'product')
            ->whereNotNull('slug')
            ->select('slug', DB::raw('COUNT(*) as views'))
            ->groupBy('slug')
            ->pluck('views', 'slug');

        $topProducts = collect($productSeoScores)
            ->map(fn ($item) => array_merge($item, [
                'views' => (int) ($viewCountsBySlug[$item['slug']] ?? 0),
            ]))
            ->sortByDesc('views')
            ->values()
            ->take(5)
            ->all();

        $journalViewsBySlug = (clone $base)
            ->where('page_type', 'journal')
            ->whereNotNull('slug')
            ->select('slug', DB::raw('COUNT(*) as views'))
            ->groupBy('slug')
            ->pluck('views', 'slug');

        $topPosts = collect($postSeoScores)
            ->map(fn ($item) => array_merge($item, [
                'views' => max((int) $item['views'], (int) ($journalViewsBySlug[$item['slug']] ?? 0)),
            ]))
            ->sortByDesc('views')
            ->values()
            ->take(5)
            ->all();

        $topReferrers = (clone $base)
            ->select('referrer_host as source', DB::raw('COUNT(*) as views'))
            ->groupBy('referrer_host')
            ->orderByDesc('views')
            ->limit(8)
            ->get();

        return response()->json([
            'tableReady' => true,
            'days' => $days,
            'totalViews' => $totalViews,
            'todayViews' => $todayViews,
            'productViews' => $productViews,
            'avgLcpMs' => $avgLcp ? (int) round((float) $avgLcp) : null,
            'devices' => [
                'mobile' => (int) ($deviceRows['mobile'] ?? 0),
                'tablet' => (int) ($deviceRows['tablet'] ?? 0),
                'desktop' => (int) ($deviceRows['desktop'] ?? 0),
            ],
            'dailyTrend' => $dailyTrend,
            'topProducts' => $topProducts,
            'topPosts' => $topPosts,
            'topReferrers' => $topReferrers,
            'seoAudit' => $seoAudit,
            'productSeoScores' => $productSeoScores,
        ]);
    }
}
