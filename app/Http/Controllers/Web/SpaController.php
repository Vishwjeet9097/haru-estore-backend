<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\JournalPost;
use App\Models\Product;
use App\Models\RedirectRule;
use App\Models\SeoEntry;
use App\Models\SiteSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

class SpaController extends Controller
{
    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        $path = '/' . ltrim($request->path(), '/');
        if ($path !== '/') {
            $redirect = RedirectRule::where('from_path', $path)->first();
            if ($redirect) {
                return redirect($redirect->to_path, $redirect->status_code ?: 301);
            }
        }

        $settings = SiteSetting::getSettings();
        $brand = $settings['brandName'] ?? 'Haru';
        $baseUrl = rtrim(config('app.url', url('/')), '/');

        $meta = [
            'title' => "{$brand} — " . ($settings['tagline'] ?? 'Little things for lovely days.'),
            'description' => $settings['heroSubtitle'] ?? 'Digital stationery store.',
            'canonical' => $baseUrl . ($path === '/' ? '/' : $path),
            'ogImage' => $baseUrl . '/assets/brand/haru-logo-horizontal.png',
            'robots' => ($settings['demoMode'] ?? true) ? 'noindex, nofollow' : 'index, follow',
            'jsonLd' => null,
        ];

        $privatePaths = ['/checkout', '/account', '/admin', '/order-success', '/order-failed'];
        foreach ($privatePaths as $priv) {
            if (str_starts_with($path, $priv)) {
                $meta['robots'] = 'noindex, nofollow';
                break;
            }
        }

        if (preg_match('#^/product/([^/]+)$#', $path, $m)) {
            $product = Product::where('slug', $m[1])->where('publish_status', 'published')->first();
            if ($product) {
                $meta['title'] = $product->meta_title ?: "{$product->title} | {$brand}";
                $meta['description'] = $product->meta_description ?: $product->subtitle;
                if ($product->image_url) {
                    $meta['ogImage'] = str_starts_with($product->image_url, 'http')
                        ? $product->image_url
                        : $baseUrl . $product->image_url;
                }
                $meta['jsonLd'] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'Product',
                    'name' => $product->title,
                    'description' => $meta['description'],
                    'image' => $meta['ogImage'],
                    'offers' => [
                        '@type' => 'Offer',
                        'priceCurrency' => 'INR',
                        'price' => (string) $product->price,
                        'availability' => 'https://schema.org/InStock',
                    ],
                ];
            }
        } elseif (preg_match('#^/journal/([^/]+)$#', $path, $m)) {
            $post = JournalPost::where('slug', $m[1])->where('published', true)->first();
            if ($post) {
                $meta['title'] = $post->meta_title ?: "{$post->title} | {$brand} Journal";
                $meta['description'] = $post->meta_description ?: $post->excerpt;
                $meta['jsonLd'] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'Article',
                    'headline' => $post->title,
                    'description' => $meta['description'],
                    'author' => ['@type' => 'Organization', 'name' => $post->author],
                ];
            }
        } else {
            $seo = SeoEntry::where('slug', $path)->first();
            if ($seo) {
                $meta['title'] = $seo->meta_title;
                $meta['description'] = $seo->meta_description;
                if ($seo->og_image) {
                    $meta['ogImage'] = str_starts_with($seo->og_image, 'http') ? $seo->og_image : $baseUrl . $seo->og_image;
                }
                if ($seo->noindex) {
                    $meta['robots'] = 'noindex, nofollow';
                }
            }
        }

        $distHtml = public_path('app.html');
        if (! File::exists($distHtml)) {
            $distHtml = public_path('index.html');
        }
        $html = File::exists($distHtml)
            ? File::get($distHtml)
            : '<!doctype html><html><head><title>Haru eStore</title></head><body><div id="root">Build frontend with npm run build.</div></body></html>';

        $escapedTitle = e($meta['title']);
        $escapedDesc = e($meta['description']);
        $escapedCanonical = e($meta['canonical']);
        $escapedOgImage = e($meta['ogImage']);
        $escapedRobots = e($meta['robots']);

        $headTags = "\n    <title>{$escapedTitle}</title>\n"
            . "    <meta name=\"description\" content=\"{$escapedDesc}\" />\n"
            . "    <meta name=\"robots\" content=\"{$escapedRobots}\" />\n"
            . "    <link rel=\"canonical\" href=\"{$escapedCanonical}\" />\n"
            . "    <meta property=\"og:title\" content=\"{$escapedTitle}\" />\n"
            . "    <meta property=\"og:description\" content=\"{$escapedDesc}\" />\n"
            . "    <meta property=\"og:image\" content=\"{$escapedOgImage}\" />\n"
            . "    <meta property=\"og:url\" content=\"{$escapedCanonical}\" />\n";

        if ($meta['jsonLd']) {
            $json = json_encode($meta['jsonLd'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headTags .= "    <script type=\"application/ld+json\">{$json}</script>\n";
        }

        $html = preg_replace('/<title>.*?<\/title>/is', '', $html) ?? $html;
        $html = str_replace('</head>', $headTags . '  </head>', $html);

        return response($html, 200)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function sitemap(): Response
    {
        $baseUrl = rtrim(config('app.url', url('/')), '/');
        $urls = ['/', '/shop', '/kids-learning', '/freebies', '/journal', '/faq', '/about', '/contact'];

        foreach (Product::where('active', true)->where('publish_status', 'published')->pluck('slug') as $slug) {
            $urls[] = "/product/{$slug}";
        }
        foreach (JournalPost::where('published', true)->pluck('slug') as $slug) {
            $urls[] = "/journal/{$slug}";
        }

        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($urls as $u) {
            $xml .= "  <url><loc>" . e($baseUrl . $u) . "</loc></url>\n";
        }
        $xml .= "</urlset>\n";

        return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $baseUrl = rtrim(config('app.url', url('/')), '/');
        $demo = (bool) config('haru.demo_mode');
        $lines = $demo
            ? "User-agent: *\nDisallow: /\n"
            : "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /checkout\nDisallow: /account\nSitemap: {$baseUrl}/sitemap.xml\n";

        return response($lines, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
