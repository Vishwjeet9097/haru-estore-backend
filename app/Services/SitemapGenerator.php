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
            '/faq', '/about', '/contact', '/terms', '/privacy',
            '/digital-delivery', '/refund',
        ];
        $noindexSlugs = SeoEntry::where('noindex', true)->pluck('slug')->all();

        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($staticPaths as $u) {
            if (in_array($u, $noindexSlugs, true)) {
                continue;
            }
            $xml .= "  <url><loc>" . e($baseUrl . $u) . "</loc><lastmod>{$today}</lastmod></url>\n";
        }
        foreach (Product::where('active', true)->where('publish_status', 'published')->get(['slug', 'updated_at']) as $p) {
            $mod = $p->updated_at ? $p->updated_at->toDateString() : $today;
            $xml .= "  <url><loc>" . e($baseUrl . "/product/{$p->slug}") . "</loc><lastmod>{$mod}</lastmod></url>\n";
        }
        foreach (JournalPost::where('published', true)->get(['slug', 'updated_at']) as $post) {
            $mod = $post->updated_at ? $post->updated_at->toDateString() : $today;
            $xml .= "  <url><loc>" . e($baseUrl . "/journal/{$post->slug}") . "</loc><lastmod>{$mod}</lastmod></url>\n";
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
