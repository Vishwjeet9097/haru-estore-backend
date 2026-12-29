<?php

namespace App\Services;

use App\Models\JournalPost;
use App\Models\Product;
use App\Models\SeoEntry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class SitemapGenerator
{
    public static function buildXml(): string
    {
        $baseUrl = rtrim((string) config('haru.storefront_url', config('app.url', url('/'))), '/');
        $today = now()->toDateString();

        $staticPaths = [
            '/', '/shop', '/kids-learning', '/freebies', '/journal',
            '/category/planners', '/category/calendars-2027', '/category/kids-learning', '/category/ebooks',
            '/faq', '/about', '/contact', '/terms', '/privacy',
            '/digital-delivery', '/refund', '/licence',
        ];
        $noindexSlugs = SeoEntry::where('noindex', true)->pluck('slug')->all();

        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\" xmlns:image=\"http://www.google.com/schemas/sitemap-image/1.1\">\n";
        foreach ($staticPaths as $u) {
            if (in_array($u, $noindexSlugs, true)) {
                continue;
            }
            $xml .= "  <url><loc>" . e($baseUrl . $u) . "</loc><lastmod>{$today}</lastmod></url>\n";
        }
        foreach (Product::where('active', true)->where('publish_status', 'published')->get(['slug', 'title', 'image_url', 'gallery_urls', 'updated_at']) as $p) {
            $mod = $p->updated_at ? $p->updated_at->toDateString() : $today;
            $xml .= "  <url>\n    <loc>" . e($baseUrl . "/product/{$p->slug}") . "</loc>\n    <lastmod>{$mod}</lastmod>\n";
            $imgs = array_filter(array_unique(array_merge([$p->image_url], is_array($p->gallery_urls) ? $p->gallery_urls : [])));
            foreach ($imgs as $rawImg) {
                $abs = str_starts_with((string) $rawImg, 'http')
                    ? (string) $rawImg
                    : $baseUrl . '/' . ltrim((string) $rawImg, '/');
                $xml .= "    <image:image><image:loc>" . e($abs) . "</image:loc><image:title>" . e($p->title) . "</image:title></image:image>\n";
            }
            $xml .= "  </url>\n";
        }
        foreach (JournalPost::where('published', true)->get(['slug', 'title', 'image_url', 'updated_at']) as $post) {
            $mod = $post->updated_at ? $post->updated_at->toDateString() : $today;
            $xml .= "  <url>\n    <loc>" . e($baseUrl . "/journal/{$post->slug}") . "</loc>\n    <lastmod>{$mod}</lastmod>\n";
            if (! empty($post->image_url)) {
                $abs = str_starts_with((string) $post->image_url, 'http')
                    ? (string) $post->image_url
                    : $baseUrl . '/' . ltrim((string) $post->image_url, '/');
                $xml .= "    <image:image><image:loc>" . e($abs) . "</image:loc><image:title>" . e($post->title) . "</image:title></image:image>\n";
            }
            $xml .= "  </url>\n";
        }
        $xml .= "</urlset>\n";

        return $xml;
    }

    public static function regenerate(): void
    {
        try {
            $xml = self::buildXml();

            // 1. Always write backend public/sitemap.xml
            File::put(public_path('sitemap.xml'), $xml);

            // 2. Also sync to sibling frontend public/sitemap.xml when present
            $frontendPublic = env('FRONTEND_PUBLIC_PATH') ?: base_path('../haru-estore/public');
            if (is_dir($frontendPublic)) {
                File::put(rtrim($frontendPublic, '/') . '/sitemap.xml', $xml);
            }
        } catch (\Throwable $e) {
            Log::warning('Sitemap auto-regeneration failed', ['message' => $e->getMessage()]);
        }
    }
}
