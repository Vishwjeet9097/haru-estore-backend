<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteSetting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    public static function getSettings(): array
    {
        $row = self::where('key', 'store_settings')->first();
        $defaults = [
            'brandName' => 'Haru',
            'koreanName' => '하루',
            'tagline' => 'Little things for lovely days.',
            'logoMode' => 'horizontal',
            'demoMode' => config('haru.demo_mode', true),
            'showAdminFooterLink' => true,
            'announcementEnabled' => true,
            'announcementText' => '2027 calendars, planners & kids’ learning printables are live · Instant PDF delivery',
            'heroTitle' => 'Little paper joys for calmer, lovelier days.',
            'heroSubtitle' => 'Original 2027 calendars, bilingual kids’ learning books, gentle daily planners, and pastel printables crafted for Indian homes and tablets.',
            'supportEmail' => 'hello@harupaper.in',
            'grievanceEmail' => 'grievance@harupaper.in',
            'whatsappNumber' => '919800012345',
            'studioCity' => 'Bengaluru, India',
            'businessLegalName' => 'Haru Digital Stationery Studio',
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
}
