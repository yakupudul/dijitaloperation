<?php

namespace App\Services\GoogleAds;

use App\Models\DigitalAsset;
use App\Services\Queries\QueryNormalizer;
use App\Services\Site\SiteScope;
use App\Support\SchemaState;
use Illuminate\Support\Facades\DB;

/**
 * Reklam ile organik çakışması: search terms that were paid for while the brand's own site already stood in the
 * first three organic results for the same words. Said in money, so the operator can decide per term (a brand name
 * is often paid for on purpose). Read only; nothing is changed in the ad account.
 */
final class PaidOrganicOverlap
{
    public const int DAYS = 28;

    /** An organic place counts when it was seen at least this often in the window. */
    public const int MIN_IMPRESSIONS = 20;

    public const float TOP = 3.0;

    public function __construct(private readonly GoogleAdsScreen $screen) {}

    /**
     * @return array{cost: float, terms: int, rows: list<array{term: string, cost: float, clicks: int, position: float, organic_clicks: int}>}|null
     */
    public function of(DigitalAsset $ads): ?array
    {
        if ($ads->brand === null || ! SchemaState::hasTable('gsc_query_page_daily')) {
            return null;
        }
        $resources = SiteScope::resourceIds($ads->brand, 'search_console');
        $paid = [];
        foreach ($this->screen->searchTerms($ads, self::DAYS, 2000) as $term) {
            if ($term['cost'] > 0) {
                $paid[QueryNormalizer::lower($term['term'])] = $term;
            }
        }
        if ($resources === [] || $paid === []) {
            return null;
        }
        // Search Console gives its queries in lower case, as the paid terms are compared here.
        $organic = [];
        foreach (array_chunk(array_keys($paid), 500) as $chunk) {
            DB::table('gsc_query_page_daily')->whereIn('external_resource_id', $resources)->where('search_type', 'web')->where('reporting_date', '>=', now()->subDays(self::DAYS)->toDateString())
                ->whereIn('query', $chunk)->orderBy('id')->get(['query', 'clicks', 'impressions', 'metadata'])
                ->each(function (object $row) use (&$organic): void {
                    $position = (float) (json_decode((string) $row->metadata, true)['provider_average_position'] ?? 0);
                    if ($position <= 0 || (int) $row->impressions <= 0) {
                        return;
                    }
                    $key = QueryNormalizer::lower((string) $row->query);
                    $organic[$key] ??= ['weighted' => 0.0, 'impressions' => 0, 'clicks' => 0];
                    $organic[$key]['weighted'] += $position * (int) $row->impressions;
                    $organic[$key]['impressions'] += (int) $row->impressions;
                    $organic[$key]['clicks'] += (int) $row->clicks;
                });
        }
        $rows = [];
        foreach ($organic as $key => $o) {
            $position = $o['weighted'] / $o['impressions'];
            if (! isset($paid[$key]) || $o['impressions'] < self::MIN_IMPRESSIONS || $position > self::TOP) {
                continue;
            }
            $rows[] = ['term' => (string) $paid[$key]['term'], 'cost' => round((float) $paid[$key]['cost'], 2), 'clicks' => (int) $paid[$key]['clicks'],
                'position' => round($position, 1), 'organic_clicks' => $o['clicks']];
        }
        if ($rows === []) {
            return null;
        }
        usort($rows, fn (array $a, array $b): int => $b['cost'] <=> $a['cost']);

        return ['cost' => round(array_sum(array_column($rows, 'cost')), 2), 'terms' => count($rows), 'rows' => array_slice($rows, 0, 8)];
    }
}
