<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUiController extends Controller
{
    public function publicUiConfig(): JsonResponse
    {
        return response()->json([
            'uiConfig' => SiteSetting::getUiConfig(),
        ]);
    }

    public function publicMenus(): JsonResponse
    {
        return response()->json([
            'menus' => SiteSetting::getMenus(),
        ]);
    }

    public function showUiConfig(): JsonResponse
    {
        return response()->json([
            'uiConfig' => SiteSetting::getUiConfig(),
        ]);
    }

    public function updateUiConfig(Request $request): JsonResponse
    {
        $data = $request->validate([
            'featuredRelease' => ['nullable', 'array'],
            'featuredRelease.enabled' => ['nullable', 'boolean'],
            'featuredRelease.productSlug' => ['nullable', 'string', 'max:160'],
            'featuredRelease.eyebrow' => ['nullable', 'string', 'max:120'],
            'featuredRelease.formatLabel' => ['nullable', 'string', 'max:120'],
            'featuredRelease.headlineTop' => ['nullable', 'string', 'max:80'],
            'featuredRelease.headlineMain' => ['nullable', 'string', 'max:160'],
            'featuredRelease.highlights' => ['nullable', 'array', 'max:8'],
            'featuredRelease.highlights.*' => ['string', 'max:240'],
            'featuredRelease.ctaLabel' => ['nullable', 'string', 'max:80'],
            'featuredRelease.footnote' => ['nullable', 'string', 'max:200'],
            'featuredRelease.customBannerUrl' => ['nullable', 'string', 'max:500'],
            'featuredRelease.leftPreviewUrl' => ['nullable', 'string', 'max:500'],
            'featuredRelease.rightPreviewUrl' => ['nullable', 'string', 'max:500'],
            'sections' => ['nullable', 'array'],
            'headings' => ['nullable', 'array'],
            'resetToDefault' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['resetToDefault'])) {
            $uiConfig = SiteSetting::saveUiConfig(SiteSetting::defaultUiConfig());
            ActivityLog::record('Admin', 'Reset storefront UI config to defaults');

            return response()->json(['uiConfig' => $uiConfig]);
        }

        unset($data['resetToDefault']);
        $uiConfig = SiteSetting::saveUiConfig($data);
        ActivityLog::record('Admin', 'Updated storefront UI config');

        return response()->json(['uiConfig' => $uiConfig]);
    }

    public function showMenus(): JsonResponse
    {
        return response()->json([
            'menus' => SiteSetting::getMenus(),
        ]);
    }

    public function updateMenus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'header' => ['nullable', 'array', 'max:20'],
            'header.*.id' => ['nullable', 'string', 'max:80'],
            'header.*.label' => ['required', 'string', 'max:80'],
            'header.*.view' => ['required', 'string', 'max:60'],
            'header.*.category' => ['nullable', 'string', 'max:80'],
            'header.*.productSlug' => ['nullable', 'string', 'max:160'],
            'header.*.postSlug' => ['nullable', 'string', 'max:160'],
            'header.*.externalUrl' => ['nullable', 'string', 'max:500'],
            'header.*.enabled' => ['nullable', 'boolean'],
            'footerShop' => ['nullable', 'array', 'max:20'],
            'footerShop.*.id' => ['nullable', 'string', 'max:80'],
            'footerShop.*.label' => ['required', 'string', 'max:80'],
            'footerShop.*.view' => ['required', 'string', 'max:60'],
            'footerShop.*.category' => ['nullable', 'string', 'max:80'],
            'footerShop.*.productSlug' => ['nullable', 'string', 'max:160'],
            'footerShop.*.postSlug' => ['nullable', 'string', 'max:160'],
            'footerShop.*.externalUrl' => ['nullable', 'string', 'max:500'],
            'footerShop.*.enabled' => ['nullable', 'boolean'],
            'footerHelpful' => ['nullable', 'array', 'max:20'],
            'footerHelpful.*.id' => ['nullable', 'string', 'max:80'],
            'footerHelpful.*.label' => ['required', 'string', 'max:80'],
            'footerHelpful.*.view' => ['required', 'string', 'max:60'],
            'footerHelpful.*.category' => ['nullable', 'string', 'max:80'],
            'footerHelpful.*.productSlug' => ['nullable', 'string', 'max:160'],
            'footerHelpful.*.postSlug' => ['nullable', 'string', 'max:160'],
            'footerHelpful.*.externalUrl' => ['nullable', 'string', 'max:500'],
            'footerHelpful.*.enabled' => ['nullable', 'boolean'],
            'resetToDefault' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['resetToDefault'])) {
            $menus = SiteSetting::saveMenus(SiteSetting::defaultMenus());
            ActivityLog::record('Admin', 'Reset navigation menus to defaults');

            return response()->json(['menus' => $menus]);
        }

        unset($data['resetToDefault']);
        $menus = SiteSetting::saveMenus($data);
        ActivityLog::record('Admin', 'Updated storefront navigation menus');

        return response()->json(['menus' => $menus]);
    }
}
