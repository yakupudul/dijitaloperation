<?php

namespace App\Http\Controllers\Operator;

use App\Models\DigitalAsset;
use App\Services\SiteAnalytics\AnalyticsPeriod;
use App\Services\SiteAnalytics\SiteAnalyticsReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The numbers of the brand page's Analiz tab, one site and one period per ask. */
final class BrandAnalyticsController
{
    public function __invoke(Request $request, string $brand, string $site, SiteAnalyticsReport $report): JsonResponse
    {
        $period = (string) $request->query('donem', AnalyticsPeriod::DEFAULT);
        abort_unless(AnalyticsPeriod::known($period), 404);
        $asset = DigitalAsset::query()->where('brand_id', (int) $brand)->where('type', 'website')->findOrFail((int) $site);

        return response()->json(Cache::remember('site-analytics.'.$asset->id.'.'.$period, 60, fn (): array => $report->for($asset, $period)));
    }
}
