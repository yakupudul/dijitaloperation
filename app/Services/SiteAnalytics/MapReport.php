<?php

namespace App\Services\SiteAnalytics;

use App\Models\DigitalAsset;
use App\Services\Gbp\Desk\GbpDesk;
use App\Services\Gbp\GbpDailyWorkspace;
use App\Services\Gbp\GbpScreen;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Google Harita side of the Analiz screen (yakup 2026-12-24: "Buraya google haritanın verilerini de çekelim mi"):
 * calls, directions, website clicks and views of the brand's Business Profiles, read from the collected gbp_* tables.
 * The site's own measurement cannot see these. Google needs about three days to finish a day, so the days end where every
 * profile has finished numbers and are compared with as many days before. No provider calls.
 */
final class MapReport
{
    /** The order the screen draws them in; the columns of every row. */
    public const array COLUMNS = ['calls', 'directions', 'website_clicks', 'views'];

    /** Google answers up to yesterday, but the newest days are zeros or a part of the day; they would look like a fall. */
    private const int UNFINISHED_DAYS = 3;

    /** A profile this many days behind the newest one no longer reports; it does not hold the others back. */
    private const int STALE_DAYS = 4;

    private const int WORDS = 30;

    private const int WORDS_PER_PLACE = 12;

    public function __construct(private readonly GbpDesk $desk, private readonly GbpDailyWorkspace $daily) {}

    /** @return array<string, mixed>|null */
    public function for(DigitalAsset $site, string $period, CarbonImmutable $now): ?array
    {
        if ($site->brand_id === null) {
            return null;
        }
        $locations = $this->desk->locations((int) $site->brand_id);
        $resources = $this->daily->resourceIds($locations->modelKeys());
        $spans = $this->spans(array_values($resources));
        $locations = $locations->filter(fn (DigitalAsset $l): bool => isset($resources[$l->id], $spans[$resources[$l->id]]))->values();
        if ($locations->isEmpty()) {
            return null;
        }
        $snapshots = $this->desk->snapshots($locations->modelKeys());
        $newest = max(array_column($spans, 1));
        $reporting = array_filter($spans, fn (array $s): bool => $s[1] >= CarbonImmutable::parse($newest)->subDays(self::STALE_DAYS)->toDateString());
        $last = CarbonImmutable::parse($this->lastWithNumbers(array_keys($reporting), min(array_column($reporting, 1))), SiteAnalyticsReport::TZ);
        $first = CarbonImmutable::parse(min(array_column($spans, 0)), SiteAnalyticsReport::TZ);
        $asked = AnalyticsPeriod::for($period, $now, $first);
        $span = $asked->until($last, CarbonImmutable::parse(max(array_column($reporting, 0)), SiteAnalyticsReport::TZ));
        $place = $locations->mapWithKeys(fn (DigitalAsset $l, int $i): array => [$resources[$l->id] => $i])->all();
        $reviews = $this->reviews(array_keys($place), $asked->from, $asked->to);
        $names = self::names(
            $locations->map(fn (DigitalAsset $l): string => GbpDesk::shortName((string) $l->name))->all(),
            $locations->map(fn (DigitalAsset $l): string => $snapshots[$l->id]['area'] ?? '')->all(),
            $locations->map(fn (DigitalAsset $l): string => GbpDesk::shortName($snapshots[$l->id]['title'] ?? ''))->all(),
        );

        $out = [
            'first' => $first->toDateString(),
            'last' => $last->toDateString(),
            'last_label' => AnalyticsPeriod::day($last, $now),
            'places' => $locations->map(function (DigitalAsset $l, int $i) use ($names, $resources, $snapshots, $spans, $reporting, $reviews, $now): array {
                $id = $resources[$l->id];

                return [
                    'name' => $names[$i],
                    'ended' => isset($reporting[$id]) ? null : AnalyticsPeriod::day(CarbonImmutable::parse($spans[$id][1], SiteAnalyticsReport::TZ), $now),
                    'rating' => $snapshots[$l->id]['rating'] ?? null, 'reviews' => $snapshots[$l->id]['reviews'] ?? null,
                    'new' => (int) ($reviews[$id]->fresh ?? 0), 'open' => (int) ($reviews[$id]->unanswered ?? 0),
                ];
            })->all(),
            'words' => $this->words($place, $asked->to),
            // Null until Google gives a first number of the asked days.
            'rows' => null,
        ];
        if ($span === null) {
            return $out;
        }

        $buckets = $span->buckets(false);
        $edges = array_map(fn (array $b): string => $b[0]->toDateString(), $buckets);
        $rows = $week = [];
        foreach ($this->days(array_keys($place), $span->from, $span->to)->addSelect('reporting_date')->groupBy('reporting_date')->get() as $day) {
            $date = substr((string) $day->reporting_date, 0, 10);
            $at = count($edges) - 1;
            while ($at > 0 && $edges[$at] > $date) {
                $at--;
            }
            $i = $place[(int) $day->external_resource_id];
            $values = self::values($day);
            self::add($rows, [$at, $i], $values);
            self::add($week, [$i, CarbonImmutable::parse($date)->dayOfWeekIso - 1], $values);
        }
        $weekdays = array_fill(0, 7, 0);
        for ($day = $span->from; $day->lte($span->to); $day = $day->addDay()) {
            $weekdays[$day->dayOfWeekIso - 1]++;
        }

        return [
            'from' => $span->from->toDateString(),
            'to' => $span->to->toDateString(),
            'compared' => $span->before !== null ? [$span->before[0]->toDateString(), $span->before[1]->toDateString()] : null,
            'label' => $span->label(),
            'before_label' => $span->beforeLabel,
            'buckets' => array_map(fn (array $b): array => [$b[1], $b[2]], $buckets),
            'rows' => array_values($rows),
            'before' => $span->before !== null ? $this->days(array_keys($place), ...$span->before)->get()
                ->map(fn (object $row): array => [$place[(int) $row->external_resource_id], ...self::values($row)])->all() : null,
            'week' => array_values($week),
            // How many of each weekday the days hold, for an average.
            'weekdays' => $weekdays,
        ] + $out;
    }

    /**
     * Names that tell the branches apart: the words every profile starts or ends with are left out, so that "Avrupadent
     * Çiğli Diş Kliniği" is "Çiğli" beside the others. A name that has nothing left is called by its place, and two
     * profiles of one place ("Diş Hekimi" and "Diş hekimi") by the name Google shows.
     *
     * @param  list<string>  $names
     * @param  list<string>  $areas
     * @param  list<string>  $titles
     * @return list<string>
     */
    public static function names(array $names, array $areas, array $titles = []): array
    {
        if (count($names) < 2) {
            return $names;
        }
        $words = array_map(fn (string $name): array => preg_split('/\s+/u', trim($name)) ?: [], $names);
        foreach (['array_shift', 'array_pop'] as $take) {
            while (count(array_unique(array_map(fn (array $w): string => $w === [] ? '' : mb_strtolower($take === 'array_shift' ? $w[0] : $w[count($w) - 1]), $words))) === 1 && $words[0] !== []) {
                foreach ($words as &$list) {
                    $take($list);
                }
                unset($list);
            }
        }
        $short = array_map(fn (array $w): string => trim(implode(' ', $w), " \t·:-–—,|"), $words);
        $alone = function (array $list, int $i): bool {
            $same = array_filter($list, fn (string $other): bool => mb_strtolower($other) === mb_strtolower($list[$i] ?? ''));

            return ($list[$i] ?? '') !== '' && count($same) === 1;
        };

        return array_map(fn (string $name, int $i): string => match (true) {
            $alone($short, $i) => $name,
            $alone($areas, $i) => $areas[$i],
            $alone($titles, $i) => $titles[$i],
            default => $names[$i],
        }, $short, array_keys($short));
    }

    /**
     * @param  list<int>  $resourceIds
     * @return array<int, array{0: string, 1: string}> first and last finished day of each profile that has numbers
     */
    private function spans(array $resourceIds): array
    {
        return DB::table('gbp_performance_daily')->whereIn('external_resource_id', $resourceIds)->groupBy('external_resource_id')
            ->selectRaw('external_resource_id, min(reporting_date) as first_day, max(reporting_date) as last_day')->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->external_resource_id => [
                substr((string) $row->first_day, 0, 10), CarbonImmutable::parse((string) $row->last_day)->subDays(self::UNFINISHED_DAYS)->toDateString(),
            ]])->filter(fn (array $span): bool => $span[0] <= $span[1])->all();
    }

    /**
     * Some weeks Google is later than that: the days before $last that hold nothing but zeros are not given yet either.
     *
     * @param  list<int>  $resourceIds
     */
    private function lastWithNumbers(array $resourceIds, string $last): string
    {
        $day = DB::table('gbp_performance_daily')->whereIn('external_resource_id', $resourceIds)->whereIn('metric', array_keys(GbpScreen::DAILY_METRICS))->where('value', '>', 0)
            ->whereBetween('reporting_date', [CarbonImmutable::parse($last)->subWeek()->toDateString(), $last.' 23:59:59'])->max('reporting_date');

        return $day !== null ? substr((string) $day, 0, 10) : $last;
    }

    /** @param  list<int>  $resourceIds */
    private function days(array $resourceIds, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $query = DB::table('gbp_performance_daily')->whereIn('external_resource_id', $resourceIds)->whereIn('metric', array_keys(GbpScreen::DAILY_METRICS))
            ->whereBetween('reporting_date', [$from->toDateString(), $to->toDateString().' 23:59:59'])->groupBy('external_resource_id')->select('external_resource_id');
        foreach (self::COLUMNS as $column) {
            $metrics = array_keys(array_filter(GbpScreen::DAILY_METRICS, fn (string $name): bool => $name === $column || ($column === 'views' && str_ends_with($name, '_views'))));
            $query->selectRaw('sum(case when metric in ('.implode(', ', array_fill(0, count($metrics), '?')).') then value else 0 end) as '.$column, $metrics);
        }

        return $query;
    }

    /** @return list<int> */
    private static function values(object $row): array
    {
        return array_map(fn (string $column): int => (int) $row->{$column}, self::COLUMNS);
    }

    /**
     * @param  array<string, list<int>>  $rows
     * @param  list<int>  $key
     * @param  list<int>  $values
     */
    private static function add(array &$rows, array $key, array $values): void
    {
        $at = implode('.', $key);
        $rows[$at] ??= [...$key, ...array_fill(0, count($values), 0)];
        foreach ($values as $i => $value) {
            $rows[$at][count($key) + $i] += $value;
        }
    }

    /**
     * @param  list<int>  $resourceIds
     * @return Collection<int, object{fresh: int, unanswered: int}> by profile
     */
    private function reviews(array $resourceIds, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('gbp_reviews')->whereIn('external_resource_id', $resourceIds)->groupBy('external_resource_id')->select('external_resource_id')
            ->selectRaw('sum(case when create_time between ? and ? then 1 else 0 end) as fresh', [$from->utc()->toDateTimeString(), $to->utc()->toDateTimeString()])
            ->selectRaw('sum(case when review_reply is null then 1 else 0 end) as unanswered')->get()->keyBy(fn (object $row): int => (int) $row->external_resource_id);
    }

    /**
     * What people searched when Google showed the profiles. Google gives it by the month, a few days into the next one,
     * and names no number for a rare search; those are left out.
     *
     * @param  array<int, int>  $place  profile => its number on the screen
     * @return array{month: string, list: list<string>, rows: list<array{0: int, 1: int, 2: int}>}|null
     */
    private function words(array $place, CarbonImmutable $to): ?array
    {
        $table = fn (): Builder => DB::table('gbp_search_keywords_monthly')->whereIn('external_resource_id', array_keys($place))->whereNotNull('impressions');
        $month = $table()->where('month_start', '<=', $to->toDateString())->max('month_start');
        if ($month === null) {
            return null;
        }
        $found = [];
        foreach ($table()->where('month_start', $month)->orderByDesc('impressions')->limit(5000)->get(['external_resource_id', 'search_keyword', 'impressions']) as $row) {
            $word = mb_strtolower(trim((string) $row->search_keyword));
            $i = $place[(int) $row->external_resource_id];
            $found[$word][$i] = ($found[$word][$i] ?? 0) + (int) $row->impressions;
        }
        unset($found['']);
        $sums = array_map(array_sum(...), $found);
        arsort($sums);
        $kept = array_slice(array_keys($sums), 0, self::WORDS);
        foreach ($place as $i) {
            $own = array_filter(array_map(fn (array $by): int => $by[$i] ?? 0, $found));
            arsort($own);
            array_push($kept, ...array_slice(array_keys($own), 0, self::WORDS_PER_PLACE));
        }
        $kept = array_values(array_unique(array_map(strval(...), $kept)));
        $rows = [];
        foreach ($kept as $w => $word) {
            foreach ($found[$word] as $i => $n) {
                $rows[] = [$w, $i, $n];
            }
        }

        return $kept === [] ? null : ['month' => AnalyticsPeriod::month(CarbonImmutable::parse(substr((string) $month, 0, 10))), 'list' => $kept, 'rows' => $rows];
    }
}
