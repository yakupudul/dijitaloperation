<?php

namespace App\Http\Controllers\Integrations;

use App\Models\DigitalAsset;
use App\Services\Integrations\WordPress\WordPressConnectorSignedCall;
use App\Services\SiteAnalytics\AnalyticsPeriod;
use App\Services\SiteAnalytics\SiteAnalyticsReport;
use App\Services\SiteAnalytics\SiteMeters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Connector 1.39.0: the Analiz screen in the site's own admin asks for its numbers here. */
final class WordPressConnectorAnalyticsController
{
    public const string PATH = '/api/connectors/wordpress/analytics';

    public function __invoke(Request $request, WordPressConnectorSignedCall $call, SiteAnalyticsReport $report, SiteMeters $meters): JsonResponse
    {
        ['connection' => $connection, 'secret' => $secret, 'nonce' => $nonce] = $call->accept($request, self::PATH);
        $period = (string) $request->json('period', AnalyticsPeriod::DEFAULT);
        abort_unless(AnalyticsPeriod::known($period), 422);
        $site = DigitalAsset::query()->findOrFail((int) $connection->digital_asset_id);

        return $call->answer(['measurement' => $meters->settings($connection), 'report' => Cache::remember('site-analytics.'.$site->id.'.'.$period, 60, fn (): array => $report->for($site, $period))], $secret, $nonce);
    }
}
