<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CrmCustomer;
use App\Models\DeletionRequest;
use App\Models\EmailLog;
use App\Models\Faq;
use App\Models\JournalPost;
use App\Models\LegalPage;
use App\Models\NewsletterLead;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\SeoEntry;
use App\Models\SiteSetting;
use App\Models\SupportTicket;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedCategories();
        $this->seedFromStoreJson();
        $this->seedJournalPosts();
        $this->seedFaqs();
        $this->seedLegalPages();
        $this->seedSeoEntries();
    }

    private function seedCategories(): void
    {
        $categories = [
            [
                'slug' => 'kids-learning',
                'name' => 'Kids Learning',
                'korean' => '어린이 학습',
                'description' => 'Bilingual Hangul colouring, reading & habit sheets chosen by parents.',
                'bg_class' => 'bg-[#F8E7E4]',
                'art' => 'ebook-stories',
                'image_url' => '/src/assets/images/haru_korean_coloring_cover_1798214030602.jpg',
                'sort_order' => 1,
            ],
            [
                'slug' => 'calendars-2027',
                'name' => '2027 Calendars',
                'korean' => '달력',
                'description' => 'Pastel bunny & cozy animal calendars ready for A4, A3 or US Letter.',
                'bg_class' => 'bg-[#F3DFD6]/80',
                'art' => 'calendar-desk',
                'image_url' => '/src/assets/images/haru_2027_animal_calendar_1798214032812.jpg',
                'sort_order' => 2,
            ],
            [
                'slug' => 'planners',
                'name' => 'Planners',
                'korean' => '플래너',
                'description' => 'Daily time-blocks, gentle weekly spreads, and monthly reset sheets.',
                'bg_class' => 'bg-[#E9E6DA]',
                'art' => 'planner-daily',
                'image_url' => '/src/assets/images/haru_slow_paper_journal_banner_1798214033789.jpg',
                'sort_order' => 3,
            ],
            [
                'slug' => 'ebooks',
                'name' => 'E-books',
                'korean' => '전자책',
                'description' => 'Illustrated bedtime stories, recipes & calm living booklets.',
                'bg_class' => 'bg-[#F4EAE2]',
                'art' => 'ebook-stories',
                'image_url' => null,
                'sort_order' => 4,
            ],
            [
                'slug' => 'printables',
                'name' => 'Printables',
                'korean' => '프린터블',
                'description' => 'Colouring spreads, habit sheets, reading logs & gratitude pads.',
                'bg_class' => 'bg-[#EAE2EE]',
                'art' => 'printable-habits',
                'image_url' => '/src/assets/images/haru_kawaii_colouring_flatlay_1798214030473.jpg',
                'sort_order' => 5,
            ],
            [
                'slug' => 'bundles',
                'name' => 'Bundles',
                'korean' => '세트',
                'description' => 'Curated seasonal collections grouped together at a softer price.',
                'bg_class' => 'bg-[#E5E3D6]',
                'art' => 'bundle-2027',
                'image_url' => '/src/assets/images/haru_2027_bunny_desk_calendar_1798214032661.jpg',
                'sort_order' => 6,
            ],
        ];

        foreach ($categories as $cat) {
            Category::updateOrCreate(['slug' => $cat['slug']], $cat);
        }
    }

    private function seedFromStoreJson(): void
    {
        $jsonPath = base_path('../server/private/data/store.json');
        if (! File::exists($jsonPath)) {
            return;
        }

        $data = json_decode(File::get($jsonPath), true);
        if (! is_array($data)) {
            return;
        }

        if (! empty($data['settings']) && is_array($data['settings'])) {
            SiteSetting::updateOrCreate(
                ['key' => 'store_settings'],
                ['value' => $data['settings']]
            );
        }

        foreach ($data['products'] ?? [] as $p) {
            $rewriteUrl = static function (?string $u): ?string {
                if (! $u) {
                    return $u;
                }
                return str_starts_with($u, '/api/previews/')
                    ? '/api/v1/previews/' . substr($u, strlen('/api/previews/'))
                    : $u;
            };

            $previewPages = array_map(function ($pg) use ($rewriteUrl) {
                if (is_array($pg) && ! empty($pg['imageUrl'])) {
                    $pg['imageUrl'] = $rewriteUrl($pg['imageUrl']);
                }
                return $pg;
            }, $p['previewPages'] ?? []);

            $galleryUrls = array_map($rewriteUrl, $p['galleryUrls'] ?? []);
            $pdfFilename = $p['pdfFilename'] ?? ($p['slug'] . '.pdf');
            if ($pdfFilename === '2027-pastel-friends-calendar.pdf') {
                $pdfFilename = '2027-pastel-friends-calendar-a4.pdf';
            }

            $product = Product::updateOrCreate(
                ['external_id' => $p['id']],
                [
                    'slug' => $p['slug'],
                    'product_key' => $p['productKey'] ?? null,
                    'title' => $p['title'],
                    'subtitle' => $p['subtitle'] ?? '',
                    'category' => $p['category'] ?? 'printables',
                    'price' => (int) ($p['price'] ?? 0),
                    'compare_at_price' => $p['compareAtPrice'] ?? null,
                    'sale_price' => $p['salePrice'] ?? null,
                    'format' => $p['format'] ?? 'PDF (A4 + US Letter)',
                    'file_size' => $p['fileSize'] ?? '0 MB',
                    'pages' => (int) ($p['pages'] ?? 1),
                    'language' => $p['language'] ?? 'English',
                    'age_group' => $p['ageGroup'] ?? null,
                    'skills' => $p['skills'] ?? [],
                    'learning_outcomes' => $p['learningOutcomes'] ?? [],
                    'how_to_use' => $p['howToUse'] ?? null,
                    'product_faqs' => $p['productFaqs'] ?? [],
                    'licence' => $p['licence'] ?? 'Personal Use',
                    'age_note' => $p['ageNote'] ?? 'Buyers 18+',
                    'image_url' => $rewriteUrl($p['imageUrl'] ?? null),
                    'square_thumb_url' => $rewriteUrl($p['squareThumbUrl'] ?? null),
                    'banner_url' => $rewriteUrl($p['bannerUrl'] ?? null),
                    'portrait_banner_url' => $rewriteUrl($p['portraitBannerUrl'] ?? null),
                    'social_poster_url' => $rewriteUrl($p['socialPosterUrl'] ?? null),
                    'gallery_urls' => $galleryUrls,
                    'pdf_filename' => $pdfFilename,
                    'pdf_storage_path' => $p['pdfStoragePath'] ?? null,
                    'pdf_size_bytes' => $p['pdfSizeBytes'] ?? null,
                    'pdf_mime_type' => $p['pdfMimeType'] ?? 'application/pdf',
                    'month_illustrations' => $p['monthIllustrations'] ?? null,
                    'has_real_pdf' => (bool) ($p['hasRealPdf'] ?? false),
                    'pdf_sizes' => $p['pdfSizes'] ?? [],
                    'preview_pages' => $previewPages,
                    'short_description' => $p['shortDescription'] ?? null,
                    'meta_title' => $p['metaTitle'] ?? null,
                    'meta_description' => $p['metaDescription'] ?? null,
                    'image_alt' => $p['imageAlt'] ?? null,
                    'is_new' => (bool) ($p['isNew'] ?? false),
                    'is_best_seller' => (bool) ($p['isBestSeller'] ?? false),
                    'is_bundle' => (bool) ($p['isBundle'] ?? false),
                    'is_free' => (bool) ($p['isFree'] ?? false),
                    'is_demo' => (bool) ($p['isDemo'] ?? false),
                    'publish_status' => $p['publishStatus'] ?? 'published',
                    'art' => $p['art'] ?? 'planner-daily',
                    'accent_bg' => $p['accentBg'] ?? 'bg-[#F3DFD6]',
                    'description' => $p['description'] ?? '',
                    'whats_included' => $p['whatsIncluded'] ?? [],
                    'tags' => $p['tags'] ?? [],
                    'active' => (bool) ($p['active'] ?? true),
                ]
            );

            foreach ($p['reviews'] ?? [] as $rev) {
                ProductReview::updateOrCreate(
                    ['external_id' => $rev['id']],
                    [
                        'product_id' => $product->id,
                        'author' => $rev['author'],
                        'author_email' => $rev['authorEmail'] ?? null,
                        'rating' => (int) ($rev['rating'] ?? 5),
                        'date_label' => $rev['date'] ?? date('d M Y'),
                        'comment' => $rev['comment'],
                        'verified_buyer' => (bool) ($rev['verifiedBuyer'] ?? false),
                        'approved' => (bool) ($rev['approved'] ?? false),
                        'reported' => (bool) ($rev['reported'] ?? false),
                        'report_reason' => $rev['reportReason'] ?? null,
                        'is_demo' => (bool) ($rev['isDemo'] ?? false),
                    ]
                );
            }
        }

        foreach ($data['coupons'] ?? [] as $c) {
            Coupon::updateOrCreate(
                ['code' => strtoupper($c['code'])],
                [
                    'discount_percent' => (int) ($c['discountPercent'] ?? 10),
                    'min_order' => (int) ($c['minOrder'] ?? 0),
                    'description' => $c['description'] ?? '',
                    'active' => (bool) ($c['active'] ?? true),
                ]
            );
        }

        foreach ($data['crmCustomers'] ?? [] as $c) {
            CrmCustomer::updateOrCreate(
                ['email' => strtolower($c['email'])],
                [
                    'external_id' => $c['id'],
                    'name' => $c['name'],
                    'segment' => $c['segment'] ?? 'New Customer',
                    'tags' => $c['tags'] ?? [],
                    'notes' => $c['notes'] ?? '',
                    'orders_count' => (int) ($c['ordersCount'] ?? 0),
                    'lifetime_spend' => (int) ($c['lifetimeSpend'] ?? 0),
                    'last_active' => $c['lastActive'] ?? '',
                    'newsletter_consent' => (bool) ($c['newsletterConsent'] ?? false),
                ]
            );
        }

        foreach ($data['leads'] ?? [] as $l) {
            NewsletterLead::updateOrCreate(
                ['external_id' => $l['id']],
                [
                    'name' => $l['name'] ?? 'Reader',
                    'email' => strtolower($l['email']),
                    'source' => $l['source'] ?? 'Footer Newsletter',
                    'consent_18_plus' => (bool) ($l['consent18Plus'] ?? true),
                    'marketing_consent' => (bool) ($l['marketingConsent'] ?? true),
                    'unlocked_product' => $l['unlockedProduct'] ?? null,
                    'date_label' => $l['createdAt'] ?? date('d M Y'),
                ]
            );
        }

        foreach ($data['tickets'] ?? [] as $t) {
            SupportTicket::updateOrCreate(
                ['external_id' => $t['id']],
                [
                    'subject' => $t['subject'],
                    'name' => $t['name'],
                    'email' => strtolower($t['email']),
                    'order_ref' => $t['orderRef'] ?? null,
                    'message' => $t['message'],
                    'status' => $t['status'] ?? 'open',
                    'reply' => $t['reply'] ?? null,
                    'follow_up_date' => $t['followUpDate'] ?? null,
                    'date_label' => $t['createdAt'] ?? date('d M Y'),
                ]
            );
        }

        foreach ($data['emailLogs'] ?? [] as $e) {
            EmailLog::updateOrCreate(
                ['external_id' => $e['id']],
                [
                    'to' => $e['to'],
                    'subject' => $e['subject'],
                    'category' => $e['category'] ?? 'Support',
                    'body_preview' => $e['bodyPreview'] ?? '',
                    'sent_at_label' => $e['sentAt'] ?? date('d M, H:i'),
                ]
            );
        }

        foreach ($data['deletionRequests'] ?? [] as $d) {
            DeletionRequest::updateOrCreate(
                ['external_id' => $d['id']],
                [
                    'name' => $d['name'],
                    'email' => $d['email'],
                    'reason' => $d['reason'],
                    'status' => $d['status'] ?? 'pending',
                    'requested_at_label' => $d['requestedAt'] ?? date('d M, H:i'),
                ]
            );
        }

        foreach ($data['activityLog'] ?? [] as $a) {
            ActivityLog::updateOrCreate(
                ['external_id' => $a['id']],
                [
                    'actor' => $a['actor'] ?? 'System',
                    'action' => $a['action'] ?? '',
                    'timestamp_label' => $a['timestamp'] ?? date('d M, H:i'),
                ]
            );
        }
    }

    private function seedJournalPosts(): void
    {
        $posts = [
            [
                'external_id' => 'post-slow-paper-living',
                'slug' => 'notes-on-slow-paper-living',
                'title' => 'Notes on slow paper living: Sunday planning rituals',
                'excerpt' => 'Quiet Sunday planning rituals, home printing tips for Indian A4 paper, and screen-free moments for families.',
                'category' => 'Planning Rituals',
                'read_time' => '4 min read',
                'published_at_label' => '18 Dec 2026',
                'author' => 'Haru Studio',
                'art' => 'planner-weekly',
                'image_url' => '/src/assets/images/haru_slow_paper_journal_banner_1798214033789.jpg',
                'body' => [
                    'A calm week rarely starts on Monday morning. Taking fifteen quiet minutes on Sunday evening with a cup of tea and a single printed sheet helps clear mental clutter before the week begins.',
                    'When printing Haru planners at home in India, choose standard 100 GSM A4 paper and select "Actual Size" in your PDF viewer so margins and pastel borders stay crisp.',
                    'For tablet users on Goodnotes or Notability, import the PDF as a new notebook and keep one dedicated folder per season.',
                ],
                'meta_title' => 'Notes on Slow Paper Living | Haru Journal',
                'meta_description' => 'Quiet Sunday planning rituals and home printing tips for Indian A4 paper.',
            ],
            [
                'external_id' => 'post-bilingual-hangul-kids',
                'slug' => 'gentle-bilingual-hangul-for-kids',
                'title' => 'Introducing gentle bilingual Hangul & English play at home',
                'excerpt' => 'How 10 minutes of screen-free colouring and tracing builds joyful curiosity without pressure.',
                'category' => 'Kids Learning',
                'read_time' => '5 min read',
                'published_at_label' => '10 Dec 2026',
                'author' => 'Haru Studio',
                'art' => 'ebook-stories',
                'image_url' => '/src/assets/images/haru_korean_coloring_cover_1798214030602.jpg',
                'body' => [
                    'Children remember sounds and shapes best when their hands are busy colouring or tracing alongside a parent.',
                    'Start with just one word or character per afternoon—say the sound aloud together, colour the illustration, and tape the finished sheet onto a study wall.',
                ],
                'meta_title' => 'Gentle Bilingual Hangul Play at Home | Haru Journal',
                'meta_description' => 'Screen-free colouring and tracing ideas for bilingual learning at home.',
            ],
            [
                'external_id' => 'post-2027-calendar-setup',
                'slug' => 'setting-up-your-2027-desk-calendar',
                'title' => 'How to print & bind your 2027 pastel desk calendar at home',
                'excerpt' => 'Paper weight, borderless printing, and wooden stand ideas for your 2027 monthly calendar.',
                'category' => 'Print Guide',
                'read_time' => '3 min read',
                'published_at_label' => '02 Dec 2026',
                'author' => 'Haru Studio',
                'art' => 'calendar-desk',
                'image_url' => '/src/assets/images/haru_2027_bunny_desk_calendar_1798214032661.jpg',
                'body' => [
                    'Print the 14-page 2027 Pastel Friends Calendar on 160–200 GSM matte cardstock for a sturdy desk feel.',
                    'Every Haru 2027 calendar includes both A4 and US Letter layouts so you can print cleanly at home or at a local print shop.',
                ],
                'meta_title' => 'Print & Bind Your 2027 Desk Calendar | Haru Journal',
                'meta_description' => 'Simple cardstock and printing guide for 2027 printable calendars.',
            ],
        ];

        foreach ($posts as $post) {
            JournalPost::updateOrCreate(['slug' => $post['slug']], $post);
        }
    }

    private function seedFaqs(): void
    {
        $faqs = [
            [
                'external_id' => 'faq-1',
                'category' => 'Downloads',
                'question' => 'How do I receive my files after paying?',
                'answer' => 'Your private PDF download links unlock immediately inside your Account after checkout and stay active for 30 days (up to 5 downloads per file).',
                'sort_order' => 1,
            ],
            [
                'external_id' => 'faq-2',
                'category' => 'Payments & GST',
                'question' => 'Can I get a GST tax invoice for my school or studio?',
                'answer' => 'Yes! Toggle "Optional GST invoice details" at checkout to enter your business or school name, GSTIN, and billing state.',
                'sort_order' => 2,
            ],
            [
                'external_id' => 'faq-3',
                'category' => '2027 Editions',
                'question' => 'What paper sizes are included in 2027 calendars?',
                'answer' => 'Every 2027 calendar and planner is formatted for A4 (standard in India) and US Letter, and works cleanly on iPad/Android tablets in Goodnotes or Notability.',
                'sort_order' => 3,
            ],
            [
                'external_id' => 'faq-4',
                'category' => 'Kids Learning',
                'question' => 'Are Kids Learning packs safe and ad-free?',
                'answer' => 'Yes. Accounts and purchases are strictly for adults 18+. Kids use the printed sheets or offline PDFs with zero ads, zero logins, and zero tracking.',
                'sort_order' => 4,
            ],
            [
                'external_id' => 'faq-5',
                'category' => 'Licences & Safety',
                'question' => 'What is covered under Personal Use vs Family & Classroom Print?',
                'answer' => 'Personal Use covers printing for yourself and your immediate household. Family & Classroom Print allows up to 30 printed copies for one household or single classroom.',
                'sort_order' => 5,
            ],
        ];

        foreach ($faqs as $faq) {
            Faq::updateOrCreate(['external_id' => $faq['external_id']], $faq);
        }
    }

    private function seedLegalPages(): void
    {
        $docs = [
            'terms' => [
                'title' => 'Terms of Service',
                'sections' => [
                    ['18+ Eligibility', 'Buyers and account holders must be 18 years or older. Minors may view family-friendly previews only with parent or guardian supervision.'],
                    ['Digital Purchases', 'Prices shown in INR are authoritative from the store database at checkout. Payment triggers signed expiring downloads.'],
                ],
            ],
            'privacy' => [
                'title' => 'Privacy Policy',
                'sections' => [
                    ['Data We Collect', 'Name, email, order records, optional GST details, and explicit 18+ newsletter consent. We do not sell personal data.'],
                    ['Security', 'Files sit outside the public directory. Access is gated by expiring signed tokens and download limits.'],
                ],
            ],
            'refund' => [
                'title' => 'Refund and Cancellation Policy',
                'sections' => [
                    ['Instant Digital Products', 'Completed digital downloads are normally non-refundable.'],
                    ['Eligible Refunds', 'Corrupted files, duplicate charges, or undownloaded orders qualify for a refund request within 7 days via hello@harupaper.in.'],
                ],
            ],
            'digital-delivery' => [
                'title' => 'Digital Delivery Policy',
                'sections' => [
                    ['Signed Expiring Links', 'Every paid order generates signed links valid for 30 days with up to 5 downloads per file.'],
                    ['Link Extensions', 'Lost a file after changing laptops? Contact support with your order number for a fresh link.'],
                ],
            ],
            'licence' => [
                'title' => 'Licence and Usage Policy',
                'sections' => [
                    ['Personal Use', 'Print at home or annotate on your personal tablet. No sharing, reselling, or uploading source PDFs/PNGs.'],
                    ['Family & Classroom Print', 'Up to 30 printed copies inside one household or single school classroom.'],
                ],
            ],
            'cookies' => [
                'title' => 'Cookie Policy',
                'sections' => [
                    ['Essential Only', 'We use essential session/local storage for your cart, wishlist, and account login—zero third-party advertising trackers.'],
                ],
            ],
            'disclaimer' => [
                'title' => 'Disclaimer',
                'sections' => [
                    ['Educational & Stationery Content', 'Kids’ learning sheets and planners are supportive creative resources and do not replace formal educational, medical, or psychological advice.'],
                ],
            ],
            'copyright' => [
                'title' => 'Copyright Complaints',
                'sections' => [
                    ['Original Artwork Notice', 'All Haru designs and layouts are protected copyright works. To report suspected infringement, email grievance@harupaper.in with URLs and ownership details.'],
                ],
            ],
            'grievance' => [
                'title' => 'Grievance Contact (India)',
                'sections' => [
                    ['Grievance Officer', 'Haru Digital Stationery Studio · grievance@harupaper.in · Response acknowledgement within 48 hours and resolution target within 15 days.'],
                ],
            ],
            'childrens-privacy' => [
                'title' => 'Children’s Privacy Statement',
                'sections' => [
                    ['Zero Child Accounts & Tracking', 'Haru never creates accounts for children under 18, never collects personal details from minors, and runs no behavioural profiling on visitors.'],
                ],
            ],
        ];

        foreach ($docs as $slug => $doc) {
            LegalPage::updateOrCreate(
                ['slug' => $slug],
                ['title' => $doc['title'], 'sections' => $doc['sections']]
            );
        }
    }

    private function seedSeoEntries(): void
    {
        $entries = [
            [
                'external_id' => 'seo-home',
                'page_key' => 'Home',
                'slug' => '/',
                'meta_title' => 'Haru eStore — Printable 2027 Calendars, Planners & Kids Learning PDFs',
                'meta_description' => 'Original 2027 calendars, bilingual kids learning books, gentle daily planners, and pastel printables crafted for Indian homes and tablets.',
                'canonical_url' => '/',
                'og_image' => '/assets/brand/haru-logo-horizontal.png',
                'schema_type' => 'Organization',
                'noindex' => false,
            ],
            [
                'external_id' => 'seo-shop',
                'page_key' => 'Shop',
                'slug' => '/shop',
                'meta_title' => 'Shop Digital Stationery | Haru eStore',
                'meta_description' => 'Browse all printable 2027 calendars, planners, e-books, and bundles with instant PDF delivery in INR.',
                'canonical_url' => '/shop',
                'og_image' => '/assets/brand/haru-logo-horizontal.png',
                'schema_type' => 'BreadcrumbList',
                'noindex' => false,
            ],
            [
                'external_id' => 'seo-kids',
                'page_key' => 'Kids Learning',
                'slug' => '/kids-learning',
                'meta_title' => 'Kids Learning Printables (for Parents & Educators) | Haru eStore',
                'meta_description' => 'Screen-free bilingual Hangul colouring, tracing, and habit sheets for children.',
                'canonical_url' => '/kids-learning',
                'og_image' => '/src/assets/images/haru_korean_coloring_cover_1798214030602.jpg',
                'schema_type' => 'BreadcrumbList',
                'noindex' => false,
            ],
            [
                'external_id' => 'seo-freebies',
                'page_key' => 'Freebies',
                'slug' => '/freebies',
                'meta_title' => 'Free Printable Samplers | Haru eStore',
                'meta_description' => 'Try Haru print quality free before you buy.',
                'canonical_url' => '/freebies',
                'og_image' => '/assets/brand/haru-logo-horizontal.png',
                'schema_type' => 'BreadcrumbList',
                'noindex' => false,
            ],
            [
                'external_id' => 'seo-journal',
                'page_key' => 'Journal',
                'slug' => '/journal',
                'meta_title' => 'Haru Journal — Slow Paper Living & Planning Tips',
                'meta_description' => 'Sunday planning rituals, home printing tips for Indian A4 paper, and bilingual learning ideas.',
                'canonical_url' => '/journal',
                'og_image' => '/src/assets/images/haru_slow_paper_journal_banner_1798214033789.jpg',
                'schema_type' => 'Article',
                'noindex' => false,
            ],
            [
                'external_id' => 'seo-faq',
                'page_key' => 'FAQ',
                'slug' => '/faq',
                'meta_title' => 'Frequently Asked Questions | Haru eStore',
                'meta_description' => 'Answers on instant PDF downloads, GST invoices, printing sizes, and licences.',
                'canonical_url' => '/faq',
                'og_image' => '/assets/brand/haru-logo-horizontal.png',
                'schema_type' => 'FAQPage',
                'noindex' => false,
            ],
        ];

        foreach ($entries as $entry) {
            SeoEntry::updateOrCreate(['external_id' => $entry['external_id']], $entry);
        }
    }
}
