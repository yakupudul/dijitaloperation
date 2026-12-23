<?php

namespace App\Services\SiteAnalytics;

use App\Models\DigitalAsset;
use App\Models\SiteVisit;
use App\Models\SiteVisitStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The visits side of the Analiz screen: how many came, how long they stayed, what they read, on which device, at which
 * hour and from which campaign. Everything is split by source, so the screen can show one source alone. Like the rest
 * of the report it holds no address and no click id.
 */
final class SiteTrafficReport
{
    public const array DEVICES = ['telefon', 'bilgisayar', 'tablet'];

    private const int MAX_PAGES = 40;

    private const int MAX_CAMPAIGNS = 20;

    /** A page left open on a desk is not read for hours: one visit adds at most this much to an average. */
    private const int LONGEST_SECONDS = 1800;

    /**
     * @param  list<CarbonImmutable>  $starts  start of each bar of the period
     * @param  callable(string): int  $source  number of a source on the screen
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $before  the span compared with
     * @return array<string, mixed>
     */
    public function for(DigitalAsset $site, CarbonImmutable $from, CarbonImmutable $now, array $starts, callable $source, ?array $before): array
    {
        $edges = array_map(fn (CarbonImmutable $at): int => $at->getTimestamp(), $starts);
        $offset = $now->getOffset();
        $rows = $hours = $devices = $campaigns = $again = [];
        $visits = SiteVisit::counted([$site->id])->whereBetween('started_at', [$from->utc(), $now->utc()])->orderBy('id')
            ->select(['source', 'device', 'campaign', 'page_count', 'seconds', 'contact_kind', 'is_returning', 'started_at']);
        foreach ($visits->cursor() as $visit) {
            $at = (int) strtotime($visit->started_at.' UTC');
            $s = $source((string) $visit->source);
            $seconds = min(self::LONGEST_SECONDS, (int) $visit->seconds);
            $reached = $visit->contact_kind !== null ? 1 : 0;
            $local = $at + $offset;
            self::add($rows, [self::bucket($edges, $at), $s], [1, $seconds, max(1, (int) $visit->page_count), (int) $visit->page_count <= 1 && ! $reached ? 1 : 0, $reached]);
            self::add($hours, [$s, (int) gmdate('N', $local) - 1, (int) gmdate('G', $local)], [1, $reached]);
            self::add($devices, [$s, max(0, (int) array_search($visit->device, self::DEVICES, true))], [1, $seconds, $reached]);
            if ($visit->is_returning !== null) {
                self::add($again, [$s], [1, (int) (bool) $visit->is_returning]);
            }
            if ($visit->campaign !== null && in_array($visit->source, [TrafficSource::GOOGLE_ADS, TrafficSource::META_ADS], true)) {
                $campaigns[$visit->campaign] ??= [0, $s, 0, 0, 0];
                $campaigns[$visit->campaign] = [0, $s, $campaigns[$visit->campaign][2] + 1, $campaigns[$visit->campaign][3] + $seconds, $campaigns[$visit->campaign][4] + $reached];
            }
        }

        return [
            'rows' => array_values($rows), 'hours' => array_values($hours), 'devices' => array_values($devices), 'again' => array_values($again),
            'campaigns' => $this->campaigns($site, $campaigns),
            ...$this->pages($site->id, $from, $now, $source),
            'before' => $before === null ? null : SiteVisit::counted([$site->id])->whereBetween('started_at', [$before[0]->utc(), $before[1]->utc()])
                ->groupBy('source')->selectRaw('source, count(*) as n')->get()->map(fn (object $row): array => [$source((string) $row->source), (int) $row->n])->all(),
        ];
    }

    /**
     * What was opened, by source: how often, and how long where the time is known.
     *
     * @return array{pages: list<array{0: string, 1: string}>, views: list<array{0: int, 1: int, 2: int, 3: int, 4: int}>}
     */
    private function pages(int $siteId, CarbonImmutable $from, CarbonImmutable $now, callable $source): array
    {
        $steps = fn () => SiteVisit::counted([$siteId])->join('site_visit_steps', 'site_visit_steps.site_visit_id', '=', 'site_visits.id')
            ->whereBetween('started_at', [$from->utc(), $now->utc()])->where('kind', SiteVisitStep::PAGE);
        $top = $steps()->groupBy('path')->selectRaw('path, count(*) as n, max(site_visit_steps.id) as newest')->orderByDesc('n')->orderBy('path')->limit(self::MAX_PAGES)->get();
        $titles = DB::table('site_visit_steps')->whereIn('id', $top->pluck('newest'))->pluck('title', 'path');
        $index = $top->pluck('path')->flip();
        $longest = self::LONGEST_SECONDS;

        return [
            'pages' => $top->map(fn (object $row): array => [SiteAnalyticsReport::pageName($titles[$row->path] ?? null, $row->path), $row->path])->all(),
            'views' => $steps()->whereIn('path', $top->pluck('path'))->groupBy('path', 'source')
                ->selectRaw("path, source, count(*) as n, sum(case when site_visit_steps.seconds > {$longest} then {$longest} else site_visit_steps.seconds end) as t, sum(case when site_visit_steps.seconds > 0 then 1 else 0 end) as timed")->get()
                ->map(fn (object $row): array => [(int) $index[$row->path], $source((string) $row->source), (int) $row->n, (int) $row->t, (int) $row->timed])->all(),
        ];
    }

    /**
     * @param  array<int|string, list<int>>  $rows  campaign id or name => numbers
     * @return list<array{0: string, 1: int, 2: int, 3: int, 4: int}>
     */
    private function campaigns(DigitalAsset $site, array $rows): array
    {
        uasort($rows, fn (array $a, array $b): int => $b[2] <=> $a[2]);
        $rows = array_slice($rows, 0, self::MAX_CAMPAIGNS, true);
        $ids = array_values(array_filter(array_map(strval(...), array_keys($rows)), ctype_digit(...)));
        $names = $site->brand_id !== null ? AdClickReport::campaignNames((int) $site->brand_id, $ids) : [];

        return array_map(fn (int|string $key, array $row): array => [$names[$key] ?? (ctype_digit((string) $key) ? 'Adı bilinmeyen kampanya ('.$key.')' : (string) $key), ...array_slice($row, 1)], array_keys($rows), $rows);
    }

    /**
     * @param  array<string, list<int>>  $table
     * @param  list<int>  $key
     * @param  list<int>  $values
     */
    private static function add(array &$table, array $key, array $values): void
    {
        $id = implode('.', $key);
        $table[$id] ??= [...$key, ...array_fill(0, count($values), 0)];
        foreach ($values as $i => $value) {
            $table[$id][count($key) + $i] += $value;
        }
    }

    /** @param  list<int>  $edges */
    private static function bucket(array $edges, int $at): int
    {
        for ($i = count($edges) - 1; $i > 0; $i--) {
            if ($at >= $edges[$i]) {
                return $i;
            }
        }

        return 0;
    }
}
