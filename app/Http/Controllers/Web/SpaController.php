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
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SpaController extends Controller
{
    public function redirectToStorefront(): Response
    {
        $targetUrl = rtrim((string) config('haru.storefront_url', 'https://vishuestore.com'), '/');

        return response()
            ->view('backend-redirect', ['targetUrl' => $targetUrl], 200)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function publicStorage(string $path): BinaryFileResponse
    {
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        if ($normalized === '' || str_contains($normalized, "\0")) {
            abort(404);
        }

        $segments = array_values(array_filter(explode('/', $normalized), static fn (string $s) => $s !== ''));
        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                abort(404);
            }
        }

        $cleanPath = implode('/', $segments);
        $disk = Storage::disk('public');
        if (! $disk->exists($cleanPath)) {
            abort(404);
        }

        $fullPath = $disk->path($cleanPath);
        if (! is_file($fullPath)) {
            abort(404);
        }

        return response()->file($fullPath, [
            'Cache-Control' => 'public, max-age=31536000',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        $path = '/' . ltrim($request->path(), '/');
        if ($path === '//') {
            $path = '/';
        }

        if ($path !== '/') {
            $redirect = RedirectRule::where('from_path', $path)->first();
            if ($redirect) {
                return redirect($redirect->to_path, $redirect->status_code ?: 301);
            }
        }

        $settings = SiteSetting::getSettings();
        $brand = (string) ($settings['brandName'] ?? 'Vishu');
        $siteName = "{$brand} eStore";
        $baseUrl = rtrim((string) config('haru.storefront_url', config('app.url', url('/'))), '/');
        $defaultOg = $baseUrl . '/vishu-share-1200x630.jpg';
        $defaultOgAlt = "{$siteName} — " . ($settings['tagline'] ?? 'Little things for lovely days.');
        $httpStatus = 200;

        $isNoIndex = $request->filled('q');
        $privatePrefixes = [
            '/admin', '/dashboard', '/login', '/register',
            '/cart', '/checkout', '/account', '/downloads',
            '/order-success', '/order-failed',
        ];
        foreach ($privatePrefixes as $priv) {
            if (str_starts_with($path, $priv)) {
                $isNoIndex = true;
                break;
            }
        }

        $meta = [
            'title' => "{$siteName} | Digital Planners, 2027 Calendars & Printables",
            'description' => "Shop cute digital planners, 2027 calendars, kids' printables and e-books from {$siteName}. Instant PDF downloads for home and tablet.",
            'canonical' => $baseUrl . ($path === '/' ? '/' : $path),
            'ogImage' => $defaultOg,
            'ogImageAlt' => $defaultOgAlt,
            'ogType' => 'website',
            'robots' => $isNoIndex ? 'noindex, nofollow' : 'index, follow, max-image-preview:large',
            'schemas' => [],
        ];

        if ($path === '/') {
            $meta['schemas'][] = [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $siteName,
                'url' => $baseUrl . '/',
                'logo' => $baseUrl . '/icon-512.png',
                'email' => (string) ($settings['supportEmail'] ?? 'support@vishuestore.com'),
            ];
            $meta['schemas'][] = [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => $siteName,
                'alternateName' => 'VishuEStore',
                'url' => $baseUrl . '/',
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => $baseUrl . '/shop?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ];
        } elseif (preg_match('#^/product/([^/]+)$#', $path, $m)) {
            $product = Product::with(['reviews' => fn ($q) => $q->where('approved', true)])
                ->where('slug', $m[1])
                ->where('publish_status', 'published')
                ->first();

            if ($product) {
                $meta['title'] = $product->meta_title ?: "{$product->title} | {$siteName}";
                $meta['description'] = $product->meta_description ?: ($product->subtitle ?: $product->description);
                $meta['ogType'] = 'product';
                if ($product->image_url) {
                    $meta['ogImage'] = str_starts_with($product->image_url, 'http')
                        ? $product->image_url
                        : $baseUrl . '/' . ltrim($product->image_url, '/');
                    $meta['ogImageAlt'] = "{$product->title} — {$siteName}";
                }

                $price = $product->effectivePrice();
                $galleryUrls = is_array($product->gallery_urls) ? $product->gallery_urls : [];
                $imageObjects = [];
                $seenImgs = [];
                foreach (array_filter(array_merge([$product->image_url], $galleryUrls)) as $idx => $rawImg) {
                    $abs = str_starts_with((string) $rawImg, 'http')
                        ? (string) $rawImg
                        : $baseUrl . '/' . ltrim((string) $rawImg, '/');
                    if (isset($seenImgs[$abs])) {
                        continue;
                    }
                    $seenImgs[$abs] = true;
                    $imageObjects[] = [
                        '@type' => 'ImageObject',
                        'contentURL' => $abs,
                        'thumbnail' => $abs,
                        'author' => $siteName,
                        'description' => $idx === 0
                            ? $meta['ogImageAlt']
                            : "{$product->title} — inside preview page {$idx} | {$siteName}",
                    ];
                }
                if (empty($imageObjects)) {
                    $imageObjects[] = [
                        '@type' => 'ImageObject',
                        'contentURL' => $meta['ogImage'],
                        'thumbnail' => $meta['ogImage'],
                        'author' => $siteName,
                        'description' => $meta['ogImageAlt'],
                    ];
                }

                $productSchema = [
                    '@context' => 'https://schema.org',
                    '@type' => 'Product',
                    'name' => $product->title,
                    'description' => mb_substr(strip_tags((string) $meta['description']), 0, 300),
                    'image' => $imageObjects,
                    'sku' => $product->external_id,
                    'brand' => [
                        '@type' => 'Brand',
                        'name' => $siteName,
                        'logo' => $baseUrl . '/icon-512.png',
                    ],
                    'category' => $product->category,
                    'url' => $meta['canonical'],
                    'offers' => [
                        '@type' => 'Offer',
                        'url' => $meta['canonical'],
                        'priceCurrency' => 'INR',
                        'price' => (string) $price,
                        'availability' => 'https://schema.org/InStock',
                        'shippingDetails' => [
                            '@type' => 'OfferShippingDetails',
                            'shippingRate' => [
                                '@type' => 'MonetaryAmount',
                                'value' => 0,
                                'currency' => 'INR',
                            ],
                        ],
                        'hasMerchantReturnPolicy' => [
                            '@type' => 'MerchantReturnPolicy',
                            'applicableCountry' => ['IN', 'US', 'CA', 'DE'],
                            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                            'merchantReturnDays' => 7,
                            'returnMethod' => 'https://schema.org/ReturnByMail',
                            'returnFees' => 'https://schema.org/FreeReturn',
                        ],
                    ],
                ];

                // Ratings & individual reviews strictly from real approved reviews only
                $approvedCount = $product->reviews->count();
                if ($approvedCount > 0) {
                    $avg = round((float) $product->reviews->avg('rating'), 2);
                    $productSchema['aggregateRating'] = [
                        '@type' => 'AggregateRating',
                        'ratingValue' => (string) $avg,
                        'reviewCount' => (string) $approvedCount,
                    ];
                    $productSchema['review'] = $product->reviews->take(10)->map(static fn ($r) => [
                        '@type' => 'Review',
                        'reviewRating' => [
                            '@type' => 'Rating',
                            'ratingValue' => (string) $r->rating,
                            'bestRating' => '5',
                        ],
                        'author' => [
                            '@type' => 'Person',
                            'name' => (string) ($r->author ?: 'Verified Buyer'),
                        ],
                        'reviewBody' => mb_substr(strip_tags((string) $r->comment), 0, 500),
                    ])->values()->all();
                }

                $meta['schemas'][] = $productSchema;
                $meta['schemas'][] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $baseUrl . '/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Shop', 'item' => $baseUrl . '/shop'],
                        ['@type' => 'ListItem', 'position' => 3, 'name' => $product->title, 'item' => $meta['canonical']],
                    ],
                ];
                $meta['schemas'][] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'FAQPage',
                    'mainEntity' => [
                        [
                            '@type' => 'Question',
                            'name' => "How do I receive {$product->title}?",
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text' => 'This is a 100% digital download. Immediately after payment confirmation, your signed PDF download links appear on the confirmation screen, in Account > Downloads, and in your order email with zero shipping charges.',
                            ],
                        ],
                        [
                            '@type' => 'Question',
                            'name' => 'Can I print or use this on a tablet?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text' => 'Yes. All Vishu eStore PDFs are designed for easy home printing and digital annotation on tablets (iPad/GoodNotes, Android, and PDF readers).',
                            ],
                        ],
                        [
                            '@type' => 'Question',
                            'name' => 'Can I resell or share the files I purchase?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text' => 'No. Digital files from Vishu eStore are for personal, family, or single-classroom use only and may not be resold, redistributed, or uploaded publicly.',
                            ],
                        ],
                    ],
                ];
            } else {
                $httpStatus = 404;
                $isNoIndex = true;
                $meta['robots'] = 'noindex, nofollow';
                $meta['title'] = "Product Not Found | {$siteName}";
                $meta['description'] = "This product is no longer available on {$siteName}.";
            }
        } elseif (preg_match('#^/journal/([^/]+)$#', $path, $m)) {
            $post = JournalPost::where('slug', $m[1])->where('published', true)->first();
            if ($post) {
                $meta['title'] = $post->meta_title ?: "{$post->title} | {$brand} Journal";
                $meta['description'] = $post->meta_description ?: $post->excerpt;
                $meta['ogType'] = 'article';
                if ($post->banner_image) {
                    $meta['ogImage'] = str_starts_with($post->banner_image, 'http')
                        ? $post->banner_image
                        : $baseUrl . '/' . ltrim($post->banner_image, '/');
                    $meta['ogImageAlt'] = $post->banner_alt ?: $post->title;
                }
                $meta['schemas'][] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'Article',
                    'headline' => $post->title,
                    'description' => mb_substr(strip_tags((string) $meta['description']), 0, 300),
                    'image' => [$meta['ogImage']],
                    'author' => ['@type' => 'Organization', 'name' => $post->author ?: $siteName],
                    'publisher' => ['@type' => 'Organization', 'name' => $siteName, 'logo' => ['@type' => 'ImageObject', 'url' => $baseUrl . '/icon-512.png']],
                ];
                $meta['schemas'][] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $baseUrl . '/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Journal', 'item' => $baseUrl . '/journal'],
                        ['@type' => 'ListItem', 'position' => 3, 'name' => $post->title, 'item' => $meta['canonical']],
                    ],
                ];
            } else {
                $httpStatus = 404;
                $isNoIndex = true;
                $meta['robots'] = 'noindex, nofollow';
                $meta['title'] = "Article Not Found | {$siteName}";
                $meta['description'] = "This article is no longer available on {$siteName}.";
            }
        } else {
            $seo = SeoEntry::where('slug', $path)->first();
            if ($seo) {
                $meta['title'] = $seo->meta_title;
                $meta['description'] = $seo->meta_description;
                if ($seo->og_image) {
                    $meta['ogImage'] = str_starts_with($seo->og_image, 'http') ? $seo->og_image : $baseUrl . '/' . ltrim($seo->og_image, '/');
                }
                if ($seo->noindex) {
                    $meta['robots'] = 'noindex, nofollow';
                    $isNoIndex = true;
                }
            }
            if (! $isNoIndex) {
                $label = ucwords(str_replace(['-', '/'], [' ', ' '], trim($path, '/')));
                $meta['schemas'][] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $baseUrl . '/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => $label, 'item' => $meta['canonical']],
                    ],
                ];
            }
        }

        $distHtml = public_path('app.html');
        if (! File::exists($distHtml)) {
            $distHtml = public_path('index.html');
        }
        $html = File::exists($distHtml)
            ? File::get($distHtml)
            : '<!doctype html><html lang="en"><head><meta charset="UTF-8" /><meta name="viewport" content="width=device-width, initial-scale=1.0" /><title>Vishu eStore</title></head><body><div id="root">Build frontend with npm run build.</div></body></html>';

        $t = e($meta['title']);
        $d = e(mb_substr(strip_tags($meta['description']), 0, 160));
        $c = e($meta['canonical']);
        $img = e($meta['ogImage']);
        $imgAlt = e($meta['ogImageAlt']);
        $r = e($meta['robots']);
        $ot = e($meta['ogType']);
        $sn = e($siteName);
        $sizeTags = $meta['ogImage'] === $defaultOg
            ? "    <meta property=\"og:image:type\" content=\"image/jpeg\" />\n    <meta property=\"og:image:width\" content=\"1200\" />\n    <meta property=\"og:image:height\" content=\"630\" />\n"
            : '';

        $headTags = "\n    <title>{$t}</title>\n"
            . "    <meta name=\"description\" content=\"{$d}\" />\n"
            . "    <meta name=\"robots\" content=\"{$r}\" />\n"
            . "    <meta name=\"theme-color\" content=\"#A9543F\" />\n"
            . "    <link rel=\"canonical\" href=\"{$c}\" />\n"
            . "    <link rel=\"alternate\" hreflang=\"en\" href=\"{$c}\" />\n"
            . "    <link rel=\"alternate\" hreflang=\"x-default\" href=\"{$c}\" />\n"
            . "    <meta property=\"og:site_name\" content=\"{$sn}\" />\n"
            . "    <meta property=\"og:locale\" content=\"en_IN\" />\n"
            . "    <meta property=\"og:type\" content=\"{$ot}\" />\n"
            . "    <meta property=\"og:title\" content=\"{$t}\" />\n"
            . "    <meta property=\"og:description\" content=\"{$d}\" />\n"
            . "    <meta property=\"og:image\" content=\"{$img}\" />\n"
            . "    <meta property=\"og:image:secure_url\" content=\"{$img}\" />\n"
            . $sizeTags
            . "    <meta property=\"og:image:alt\" content=\"{$imgAlt}\" />\n"
            . "    <meta property=\"og:url\" content=\"{$c}\" />\n"
            . "    <meta name=\"twitter:card\" content=\"summary_large_image\" />\n"
            . "    <meta name=\"twitter:title\" content=\"{$t}\" />\n"
            . "    <meta name=\"twitter:description\" content=\"{$d}\" />\n"
            . "    <meta name=\"twitter:image\" content=\"{$img}\" />\n"
            . "    <meta name=\"twitter:image:alt\" content=\"{$imgAlt}\" />\n";

        foreach ($meta['schemas'] as $schema) {
            $json = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headTags .= "    <script type=\"application/ld+json\">{$json}</script>\n";
        }

        $html = preg_replace('/<title>.*?<\/title>/is', '', $html) ?? $html;
        $html = str_replace('</head>', $headTags . '  </head>', $html);

        $response = response($html, $httpStatus)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');

        if ($isNoIndex) {
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    public function sitemap(): Response
    {
        return response(\App\Services\SitemapGenerator::buildXml(), 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $baseUrl = rtrim((string) config('haru.storefront_url', config('app.url', url('/'))), '/');
        // Never block noindex pages in robots.txt so crawlers can read the noindex directive.
        $lines = "User-agent: *\nAllow: /\nSitemap: {$baseUrl}/sitemap.xml\n";

        return response($lines, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
