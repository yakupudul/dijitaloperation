<?php

namespace App\Services\SiteAnalytics;

use App\Models\AdClickAddress;
use App\Models\Brand;
use App\Models\DigitalAsset;
use App\Models\SiteVisit;
use App\Services\Brand\BrandRowScope;
use App\Support\SchemaState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Clicks on the brand's Google ads as its own sites saw them, grouped by the address they came from. An address that
 * clicks again and again and never reaches the business is suspicious. A mobile line is shared by many people, so it is
 * shown but never proposed for blocking. Only for the operator; nothing here is written to Google Ads.
 */
final class AdClickReport
{
    /**
     * @return array{visits: int, suspicious: int, cost: ?float, currency: string, since: ?CarbonImmutable,
     *     rows: list<array{ip: string, clicks: int, first: CarbonImmutable, last: CarbonImmutable, seconds: int, reason: string, propose: bool, decision: ?string}>}
     */
    public function for(Brand $brand, CarbonImmutable $from): array
    {
        $visits = $this->visits($brand, $from);
        $decisions = AdClickAddress::query()->where('brand_id', $brand->id)->pluck('decision', 'ip');
        $rows = $visits->whereNotNull('ip')->groupBy('ip')->map(fn (Collection $clicks, string $ip): ?array => $this->address($ip, $clicks, $decisions[$ip] ?? null))
            ->filter()->sortByDesc('clicks')->sortByDesc('propose')->values();
        $suspicious = (int) $rows->where('propose', true)->sum('clicks');
        [$cost, $currency] = $this->clickPrice($brand, $from);

        return [
            'visits' => $this->clicks($visits->where('is_automated', false)),
            'suspicious' => $suspicious,
            'cost' => $cost !== null ? round($cost * $suspicious, 2) : null,
            'currency' => $currency,
            'since' => $visits->isNotEmpty() ? CarbonImmutable::instance($visits->min('started_at')) : null,
            'rows' => $rows->take(100)->all(),
        ];
    }

    /**
     * Every click of the given addresses, one line each, as Google's click quality form asks for them.
     *
     * @param  list<string>  $ips
     * @return list<list<string>>
     */
    public function evidence(Brand $brand, array $ips): array
    {
        $from = CarbonImmutable::now()->subDays((int) config('moxdop-site-analytics.ad_click_days', 60));
        $visits = $this->visits($brand, $from)->whereIn('ip', $ips)->sortBy('started_at');
        $names = $this->campaigns($brand, $visits);
        $reasons = $visits->groupBy('ip')->map(fn (Collection $clicks, string $ip): string => $this->address($ip, $clicks, AdClickAddress::BLOCK)['reason'] ?? '');

        return [
            ['Tarih', 'Saat (Türkiye)', 'IP adresi', 'Tıklama numarası', 'Kampanya', 'Açılan sayfa', 'Sitede kalma (saniye)', 'Sayfada hareket', 'Cihaz', 'Neden'],
            ...$visits->map(function (SiteVisit $visit) use ($names, $reasons): array {
                $at = CarbonImmutable::instance($visit->started_at)->setTimezone(SiteAnalyticsReport::TZ);

                return [$at->format('d.m.Y'), $at->format('H:i:s'), (string) $visit->ip, (string) $visit->click_id, $names[$visit->campaign] ?? (string) $visit->campaign,
                    $visit->entry_path, (string) $visit->seconds, $visit->is_human ? 'var' : 'yok', (string) $visit->device, $reasons[$visit->ip] ?? ''];
            })->values()->all(),
        ];
    }

    /** @return Collection<int, SiteVisit> */
    private function visits(Brand $brand, CarbonImmutable $from): Collection
    {
        $sites = DigitalAsset::query()->where('brand_id', $brand->id)->where('type', 'website')->pluck('id');

        return SiteVisit::query()->whereIn('digital_asset_id', $sites)->where('ad_network', 'google')->where('started_at', '>=', $from->utc())
            ->orderBy('started_at')->get(['id', 'ip', 'click_id', 'device_key', 'device', 'is_cellular', 'is_human', 'is_automated', 'seconds', 'contact_kind', 'campaign', 'entry_path', 'started_at']);
    }

    /** A page opened again from the same click is one click. */
    private function clicks(Collection $visits): int
    {
        return $visits->map(fn (SiteVisit $visit): string => $visit->click_id ?? 'v'.$visit->id)->unique()->count();
    }

    /** @return array{ip: string, clicks: int, first: CarbonImmutable, last: CarbonImmutable, seconds: int, reason: string, propose: bool, decision: ?string}|null */
    private function address(string $ip, Collection $visits, ?string $decision): ?array
    {
        $local = fn (SiteVisit $visit): CarbonImmutable => CarbonImmutable::instance($visit->started_at)->setTimezone(SiteAnalyticsReport::TZ);
        $clicks = $this->clicks($visits);
        $busiest = (int) $visits->groupBy(fn (SiteVisit $visit): string => $local($visit)->toDateString())->map(fn (Collection $day): int => $this->clicks($day))->max();
        $automated = $visits->contains('is_automated', true);
        $repeats = $busiest >= (int) config('moxdop-site-analytics.repeat_in_day', 3) || $clicks >= (int) config('moxdop-site-analytics.repeat_in_period', 5);
        if ($decision === null && ! $automated && ! $repeats) {
            return null;
        }
        $reached = $visits->contains(fn (SiteVisit $visit): bool => $visit->contact_kind !== null);
        $devices = $visits->pluck('device_key')->filter()->unique()->count();
        $shared = $visits->contains('is_cellular', true) || $devices >= 3;
        $still = $visits->every(fn (SiteVisit $visit): bool => ! $visit->is_human);
        $night = $visits->every(fn (SiteVisit $visit): bool => $local($visit)->hour < 6);
        $reason = match (true) {
            $reached => 'İçlerinden biri siteden ulaştı',
            $automated => 'Otomatik tarayıcı',
            $shared => 'Mobil hat, birden çok kişi olabilir',
            default => implode(', ', array_filter([
                $busiest >= (int) config('moxdop-site-analytics.repeat_in_day', 3) ? 'Bir günde '.$busiest.' tıklama' : $clicks.' tıklama',
                $devices === 1 ? 'aynı cihaz' : null, $still ? 'sayfada hareket yok' : null, $night ? 'hep gece' : null,
            ])),
        };

        return ['ip' => $ip, 'clicks' => $clicks, 'first' => $local($visits->first()), 'last' => $local($visits->last()), 'seconds' => (int) round((float) $visits->avg('seconds')),
            'reason' => $reason, 'propose' => $automated ? ! $reached : ! $reached && ! $shared, 'decision' => $decision];
    }

    /** @return array{0: ?float, 1: string} what one click cost on average in the period */
    private function clickPrice(Brand $brand, CarbonImmutable $from): array
    {
        $table = 'google_ads_campaign_daily';
        if (! SchemaState::hasTable($table)) {
            return [null, ''];
        }
        $cost = SchemaState::hasColumn($table, 'cost_amount') ? 'sum(coalesce(cost_amount, cost_micros / 1000000.0))' : 'sum(cost_micros) / 1000000.0';
        $currency = SchemaState::hasColumn($table, 'currency') ? ', max(currency) as currency' : '';
        $day = $from->setTimezone(SiteAnalyticsReport::TZ)->toDateString();
        $row = BrandRowScope::table((int) $brand->id, 'google_ads', $table, 'reporting_date', $day)->where('reporting_date', '>=', $day)->selectRaw($cost.' as cost, sum(clicks) as clicks'.$currency)->first();

        return $row !== null && (int) $row->clicks > 0 ? [(float) $row->cost / (int) $row->clicks, (string) ($row->currency ?? 'TRY') ?: 'TRY'] : [null, ''];
    }

    /** @return array<string, string> */
    private function campaigns(Brand $brand, Collection $visits): array
    {
        $ids = $visits->pluck('campaign')->filter(fn (?string $c): bool => $c !== null && ctype_digit($c))->unique()->values()->all();

        return self::campaignNames((int) $brand->id, $ids);
    }

    /**
     * Google Ads sends the campaign's number with the click; its name is read from the brand's own account.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public static function campaignNames(int $brandId, array $ids): array
    {
        if ($ids === [] || ! SchemaState::hasTable('google_ads_campaign_snapshot')) {
            return [];
        }

        return rescue(fn (): array => BrandRowScope::table($brandId, 'google_ads', 'google_ads_campaign_snapshot')->whereIn('campaign_id', $ids)->get(['campaign_id', 'metadata'])
            ->mapWithKeys(fn (object $row): array => [(string) $row->campaign_id => trim((string) data_get(is_string($row->metadata) ? json_decode($row->metadata, true) : $row->metadata, 'name', ''))])
            ->filter()->all(), [], false);
    }
}
