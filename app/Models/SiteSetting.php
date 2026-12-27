<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SiteSetting extends Model
{
    use SoftDeletes;

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    public static function getSettings(): array
    {
        $row = self::where('key', 'store_settings')->first();
        $defaults = [
            'brandName' => 'Vishu',
            'koreanName' => 'Vishu eStore',
            'tagline' => 'Little things for lovely days.',
            'logoMode' => 'horizontal',
            'demoMode' => config('haru.demo_mode', true),
            'showAdminFooterLink' => true,
            'announcementEnabled' => true,
            'announcementText' => '2027 calendars, planners & kids’ learning printables are live · Instant PDF delivery',
            'heroTitle' => 'Little paper joys for calmer, lovelier days.',
            'heroSubtitle' => 'Original 2027 calendars, bilingual kids’ learning books, gentle daily planners, and pastel printables crafted for Indian homes and tablets.',
            'supportEmail' => 'support@vishuestore.com',
            'grievanceEmail' => 'support@vishuestore.com',
            'whatsappNumber' => '919800012345',
            'studioCity' => 'Bengaluru, India',
            'businessLegalName' => 'Vishu eStore',
            'gstNumber' => '29AABCH1234F1Z5',
            'activeThemePreset' => 'haru-default',
            'theme' => [
                'cream' => '#FAF5F1',
                'card' => '#FFFDFB',
                'rose' => '#D58873',
                'terracotta' => '#A9543F',
                'blush' => '#F3DFD6',
                'sage' => '#D9D6C8',
                'olive' => '#5F5C3F',
                'ink' => '#3D3028',
                'muted' => '#6F625A',
            ],
        ];

        return array_replace_recursive($defaults, $row?->value ?? []);
    }

    public static function defaultUiConfig(): array
    {
        return [
            'featuredRelease' => [
                'enabled' => true,
                'productSlug' => '2027-pastel-friends-calendar',
                'eyebrow' => 'Featured release',
                'formatLabel' => 'A4 + US Letter',
                'headlineTop' => '2027',
                'headlineMain' => 'Pastel Friends Calendar',
                'highlights' => [
                    '14 print-ready pages — Cover, Year at a Glance & 12 months',
                    'Notes & Goals room on every monthly spread',
                    'Exact calculated 2027 dates with embedded Hangul font',
                ],
                'ctaLabel' => 'View Calendar & PDF',
                'footnote' => 'Print at 100% actual size · Sunday start',
                'customBannerUrl' => '',
                'leftPreviewUrl' => '/api/v1/previews/2027-pastel-friends-calendar/2',
                'rightPreviewUrl' => '/api/v1/previews/2027-pastel-friends-calendar/3',
            ],
            'sections' => [
                'showHeroBanner' => true,
                'showFavourites' => true,
                'showCategories' => true,
                'showOfferBanner' => true,
                'showFeaturedRelease' => true,
                'showHowItWorks' => true,
                'showNewArrivals' => true,
                'showJournal' => true,
            ],
            'headings' => [
                'favouritesEyebrow' => 'Reader picks',
                'favouritesTitle' => 'Favourites',
                'categoriesEyebrow' => 'Browse the paper shelves',
                'categoriesTitle' => 'Shop by category',
                'newArrivalsEyebrow' => 'Fresh off the studio desk',
                'newArrivalsTitle' => 'New arrivals',
                'journalEyebrow' => 'From the Vishu eStore journal',
                'journalTitle' => 'Parent & planning tips',
            ],
        ];
    }

    public static function getUiConfig(): array
    {
        $row = self::where('key', 'ui_config')->first();
        $defaults = self::defaultUiConfig();
        $stored = is_array($row?->value) ? $row->value : [];

        return [
            'featuredRelease' => array_merge(
                $defaults['featuredRelease'],
                is_array($stored['featuredRelease'] ?? null) ? $stored['featuredRelease'] : []
            ),
            'sections' => array_merge(
                $defaults['sections'],
                is_array($stored['sections'] ?? null) ? $stored['sections'] : []
            ),
            'headings' => array_merge(
                $defaults['headings'],
                is_array($stored['headings'] ?? null) ? $stored['headings'] : []
            ),
        ];
    }

    public static function saveUiConfig(array $incoming): array
    {
        $current = self::getUiConfig();
        $next = [
            'featuredRelease' => array_merge(
                $current['featuredRelease'],
                is_array($incoming['featuredRelease'] ?? null) ? $incoming['featuredRelease'] : []
            ),
            'sections' => array_merge(
                $current['sections'],
                is_array($incoming['sections'] ?? null) ? $incoming['sections'] : []
            ),
            'headings' => array_merge(
                $current['headings'],
                is_array($incoming['headings'] ?? null) ? $incoming['headings'] : []
            ),
        ];

        // Replace highlights array cleanly so deleted/reordered bullets persist accurately
        if (isset($incoming['featuredRelease']['highlights']) && is_array($incoming['featuredRelease']['highlights'])) {
            $next['featuredRelease']['highlights'] = array_values(array_filter(
                array_map(static fn ($item) => trim((string) $item), $incoming['featuredRelease']['highlights']),
                static fn (string $v) => $v !== ''
            ));
        }

        $record = self::withTrashed()->where('key', 'ui_config')->first();
        if ($record) {
            if ($record->trashed()) {
                $record->restore();
            }
            $record->value = $next;
            $record->save();
        } else {
            self::create(['key' => 'ui_config', 'value' => $next]);
        }

        return self::getUiConfig();
    }

    public static function defaultMenus(): array
    {
        return [
            'header' => [
                ['id' => 'nav-shop', 'label' => 'Shop', 'view' => 'shop', 'category' => 'all', 'enabled' => true, 'sortOrder' => 1],
                ['id' => 'nav-kids', 'label' => 'Kids Learning', 'view' => 'kids-learning', 'enabled' => true, 'sortOrder' => 2],
                ['id' => 'nav-calendars', 'label' => 'Calendars', 'view' => 'shop', 'category' => 'calendars-2027', 'enabled' => true, 'sortOrder' => 3],
                ['id' => 'nav-planners', 'label' => 'Planners', 'view' => 'shop', 'category' => 'planners', 'enabled' => true, 'sortOrder' => 4],
                ['id' => 'nav-ebooks', 'label' => 'E-books', 'view' => 'shop', 'category' => 'ebooks', 'enabled' => true, 'sortOrder' => 5],
                ['id' => 'nav-freebies', 'label' => 'Freebies', 'view' => 'freebies', 'enabled' => true, 'sortOrder' => 6],
                ['id' => 'nav-blog', 'label' => 'Blog', 'view' => 'journal', 'enabled' => true, 'sortOrder' => 7],
            ],
            'footerShop' => [
                ['id' => 'fshop-all', 'label' => 'All Downloads', 'view' => 'shop', 'category' => 'all', 'enabled' => true, 'sortOrder' => 1],
                ['id' => 'fshop-kids', 'label' => 'Kids Learning', 'view' => 'kids-learning', 'enabled' => true, 'sortOrder' => 2],
                ['id' => 'fshop-cal', 'label' => '2027 Calendars', 'view' => 'shop', 'category' => 'calendars-2027', 'enabled' => true, 'sortOrder' => 3],
                ['id' => 'fshop-plan', 'label' => 'Planners', 'view' => 'shop', 'category' => 'planners', 'enabled' => true, 'sortOrder' => 4],
                ['id' => 'fshop-ebook', 'label' => 'E-books', 'view' => 'shop', 'category' => 'ebooks', 'enabled' => true, 'sortOrder' => 5],
                ['id' => 'fshop-free', 'label' => 'Freebies', 'view' => 'freebies', 'enabled' => true, 'sortOrder' => 6],
            ],
            'footerHelpful' => [
                ['id' => 'fhelp-about', 'label' => 'About Vishu eStore', 'view' => 'about', 'enabled' => true, 'sortOrder' => 1],
                ['id' => 'fhelp-blog', 'label' => 'Blog', 'view' => 'journal', 'enabled' => true, 'sortOrder' => 2],
                ['id' => 'fhelp-faq', 'label' => 'FAQ', 'view' => 'faq', 'enabled' => true, 'sortOrder' => 3],
                ['id' => 'fhelp-contact', 'label' => 'Contact', 'view' => 'contact', 'enabled' => true, 'sortOrder' => 4],
            ],
        ];
    }

    public static function getMenus(): array
    {
        $row = self::where('key', 'navigation_menu')->first();
        $defaults = self::defaultMenus();
        $stored = is_array($row?->value) ? $row->value : [];

        return [
            'header' => is_array($stored['header'] ?? null) ? $stored['header'] : $defaults['header'],
            'footerShop' => is_array($stored['footerShop'] ?? null) ? $stored['footerShop'] : $defaults['footerShop'],
            'footerHelpful' => is_array($stored['footerHelpful'] ?? null) ? $stored['footerHelpful'] : $defaults['footerHelpful'],
        ];
    }

    public static function saveMenus(array $incoming): array
    {
        $current = self::getMenus();
        $normalizeList = static function (array $items): array {
            return collect($items)
                ->filter(static fn ($item) => is_array($item) && ! empty(trim((string) ($item['label'] ?? ''))))
                ->values()
                ->map(static function (array $item, int $idx): array {
                    return array_filter([
                        'id' => ! empty($item['id']) ? (string) $item['id'] : 'menu-' . ($idx + 1) . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                        'label' => trim((string) $item['label']),
                        'view' => ! empty($item['view']) ? (string) $item['view'] : 'shop',
                        'category' => isset($item['category']) && trim((string) $item['category']) !== '' ? trim((string) $item['category']) : null,
                        'productSlug' => isset($item['productSlug']) && trim((string) $item['productSlug']) !== '' ? trim((string) $item['productSlug']) : null,
                        'postSlug' => isset($item['postSlug']) && trim((string) $item['postSlug']) !== '' ? trim((string) $item['postSlug']) : null,
                        'externalUrl' => isset($item['externalUrl']) && trim((string) $item['externalUrl']) !== '' ? trim((string) $item['externalUrl']) : null,
                        'enabled' => array_key_exists('enabled', $item) ? (bool) $item['enabled'] : true,
                        'sortOrder' => $idx + 1,
                    ], static fn ($v) => $v !== null);
                })
                ->all();
        };

        $next = [
            'header' => is_array($incoming['header'] ?? null) ? $normalizeList($incoming['header']) : $current['header'],
            'footerShop' => is_array($incoming['footerShop'] ?? null) ? $normalizeList($incoming['footerShop']) : $current['footerShop'],
            'footerHelpful' => is_array($incoming['footerHelpful'] ?? null) ? $normalizeList($incoming['footerHelpful']) : $current['footerHelpful'],
        ];

        $record = self::withTrashed()->where('key', 'navigation_menu')->first();
        if ($record) {
            if ($record->trashed()) {
                $record->restore();
            }
            $record->value = $next;
            $record->save();
        } else {
            self::create(['key' => 'navigation_menu', 'value' => $next]);
        }

        return self::getMenus();
    }
}
