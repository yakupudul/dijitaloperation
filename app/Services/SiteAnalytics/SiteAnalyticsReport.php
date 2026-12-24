<?php

namespace App\Services\SiteAnalytics;

use App\Models\DigitalAsset;
use App\Models\SiteVisit;
use App\Models\SiteVisitStep;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Analiz screen of one website, for the panel and for the site's own admin alike: who reached the business in a
 * period, where they came from, which page they opened first and how they reached. The screen filters by itself, so the
 * counts travel as small groups (source, first page, kind, day) instead of one answer per filter. It holds no address,
 * no click id and nothing about ad clicks, because the site's owner sees it too.
 */
final class SiteAnalyticsReport
{
    public const string TZ = 'Europe/Istanbul';

    /** The order the screen draws them in. */
    public const array KINDS = [VisitRecorder::WHATSAPP, VisitRecorder::PHONE, VisitRecorder::FORM];

    /** First pages named one by one; the rest are counted together. */
    private const int MAX_PAGES = 40;

    private const int MAX_RECENT = 60;

    public function __construct(private readonly SiteMeters $meters, private readonly ContactMatcher $matcher, private readonly SiteTrafficReport $traffic, private readonly MapReport $map) {}

    /** @return array<string, mixed> */
    public function for(DigitalAsset $site, string $period, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::TZ);
        if ($site->brand_id !== null) {
            rescue(fn (): int => $this->matcher->run((int) $site->brand_id));
        }
        $meter = $this->meters->for($site);
        $first = $meter->first_visit_at !== null ? CarbonImmutable::instance($meter->first_visit_at)->setTimezone(self::TZ) : null;
        $span = AnalyticsPeriod::for($period, $now, $first);
        [$from, $to] = [$span->from, $span->to];
        $buckets = $span->buckets();

        $sources = $pages = [];
        $contacts = $this->contacts($site->id, $from, $to);
        $visits = $this->visits($site->id, $from, $to);
        $titles = $this->titles($site->id, $from);
        $top = $visits->groupBy('entry_path')->map(fn (Collection $rows): int => (int) $rows->sum('n'));
        // A page that brought a contact is always named, however few visits it had.
        $weights = $contacts->countBy('entry_path')->map(fn (int $n): int => $n * 1000);
        $named = $top->map(fn (int $n, string $path): int => $n + ($weights[$path] ?? 0))->sortDesc()->keys()->take(self::MAX_PAGES)->flip();
        $source = function (string $key) use (&$sources): int {
            return $sources[$key] ??= count($sources);
        };
        // Pages the period does not name (and those only the span before it had) are counted together.
        $page = function (string $path) use (&$pages, $named): int {
            $path = isset($named[$path]) ? $path : '';

            return $pages[$path] ??= count($pages);
        };

        $people = $this->grouped($contacts, fn (object $row): array => [
            $this->bucket($buckets, $row->at), $source($row->source), $page($row->entry_path), (int) array_search($row->contact_kind, self::KINDS, true),
        ]);
        $seen = $visits->map(fn (object $row): array => [$source($row->source), $page($row->entry_path), (int) $row->n])->all();
        $prior = null;
        if ($span->before !== null) {
            $prior = $this->grouped($this->contacts($site->id, ...$span->before), fn (object $row): array => [
                $source($row->source), $page($row->entry_path), (int) array_search($row->contact_kind, self::KINDS, true),
            ]);
        }
        $recent = $this->recent($site, $now, $from, $to, $source, $page);
        $traffic = $this->traffic->for($site, $from, $to, array_column($buckets, 0), $source, $span->before);

        return [
            'period' => $span->key,
            // The days shown and the first measured day, for the calendar; the days compared with, if there are any.
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'first' => $first?->toDateString(),
            'compared' => $span->before !== null ? [$span->before[0]->toDateString(), $span->before[1]->subSecond()->toDateString()] : null,
            'label' => $span->label(),
            'before_label' => $span->beforeLabel,
            'state' => ! $meter->is_enabled ? 'off' : ($meter->first_visit_at === null ? 'waiting' : 'on'),
            'since' => $first !== null ? AnalyticsPeriod::day($first, $now) : '',
            // Measurement began inside the asked days: the days before it are missing, not empty, and left out.
            'partial' => $span->clipped,
            'buckets' => array_map(fn (array $b): array => [$b[1], $b[2]], $buckets),
            'people' => $people,
            'visits' => $this->merged($seen),
            'before' => $prior,
            'recent' => $recent,
            'traffic' => $traffic,
            // The brand's Google Maps profiles in the same days; null when the brand has none, or none with numbers yet.
            'map' => rescue(fn (): ?array => $this->map->for($site, $span->key, $now)),
            'sources' => array_map(TrafficSource::name(...), array_keys($sources)),
            'pages' => array_map(fn (string $path): array => [$path === '' ? 'Diğer sayfalar' : self::pageName($titles[$path] ?? null, $path), $path], array_map(strval(...), array_keys($pages))),
        ];
    }

    /** @param  list<array{0: CarbonImmutable, 1: string, 2: string}>  $buckets */
    private function bucket(array $buckets, CarbonImmutable $at): int
    {
        for ($i = count($buckets) - 1; $i > 0; $i--) {
            if ($at->gte($buckets[$i][0])) {
                return $i;
            }
        }

        return 0;
    }

    /** @return Collection<int, object{at: CarbonImmutable, source: string, entry_path: string, contact_kind: string}> */
    private function contacts(int $siteId, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->counted($siteId)->whereNotNull('contact_kind')->whereBetween('contacted_at', [$from->utc(), $to->utc()])
            ->get(['contacted_at', 'source', 'entry_path', 'contact_kind'])
            ->each(function (object $row): void {
                $row->at = CarbonImmutable::parse((string) $row->contacted_at, 'UTC');
            });
    }

    /** @return Collection<int, object{source: string, entry_path: string, n: int}> */
    private function visits(int $siteId, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->counted($siteId)->whereBetween('started_at', [$from->utc(), $to->utc()])->groupBy('source', 'entry_path')->selectRaw('source, entry_path, count(*) as n')->get();
    }

    private function counted(int $siteId): Builder
    {
        return SiteVisit::counted([$siteId]);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  callable(object): list<int>  $key
     * @return list<list<int>> the key's numbers and how many
     */
    private function grouped(Collection $rows, callable $key): array
    {
        return $this->merged($rows->map(fn (object $row): array => [...$key($row), 1])->all());
    }

    /**
     * @param  list<list<int>>  $rows
     * @return list<list<int>>
     */
    private function merged(array $rows): array
    {
        $sums = $keys = [];
        foreach ($rows as $row) {
            $n = array_pop($row);
            $key = implode('.', $row);
            $keys[$key] = $row;
            $sums[$key] = ($sums[$key] ?? 0) + $n;
        }

        return array_map(fn (string|int $key): array => [...$keys[$key], $sums[$key]], array_keys($keys));
    }

    /** @return array<string, string> newest name of every first page */
    private function titles(int $siteId, CarbonImmutable $from): array
    {
        $latest = $this->counted($siteId)->where('started_at', '>=', $from->utc())->whereNotNull('entry_title')->groupBy('entry_path')->selectRaw('max(id) as id');

        return DB::table('site_visits')->whereIn('id', $latest)->pluck('entry_title', 'entry_path')->all();
    }

    /**
     * The newest contacts with the way of the visitor: how they came, the pages in order, what they pressed.
     *
     * @return list<array{w: string, k: int, s: int, p: int, t: string, ok: bool, way: list<array{0: string, 1: string}>}>
     */
    private function recent(DigitalAsset $site, CarbonImmutable $now, CarbonImmutable $from, CarbonImmutable $to, callable $source, callable $page): array
    {
        $visits = SiteVisit::query()->where('digital_asset_id', $site->id)->where('is_automated', false)->whereNotNull('contact_kind')
            ->whereBetween('contacted_at', [$from->utc(), $to->utc()])->orderByDesc('contacted_at')->limit(self::MAX_RECENT)->with('steps')->get();
        $ids = $visits->pluck('campaign')->filter(fn (?string $c): bool => $c !== null && ctype_digit($c))->unique()->values()->all();
        $campaigns = $site->brand_id !== null ? AdClickReport::campaignNames((int) $site->brand_id, $ids) : [];

        return $visits->map(function (SiteVisit $visit) use ($now, $source, $page, $campaigns): array {
            $at = CarbonImmutable::instance($visit->contacted_at)->setTimezone(self::TZ);
            $campaign = $visit->campaign !== null ? ($campaigns[$visit->campaign] ?? (ctype_digit($visit->campaign) ? null : $visit->campaign)) : null;
            $paid = in_array($visit->source, [TrafficSource::GOOGLE_ADS, TrafficSource::META_ADS], true);
            $way = [[$this->clock($visit->started_at), TrafficSource::came($visit->source).($visit->source_carried ? ', daha önceki bir ziyaretle' : '').($paid && $campaign !== null ? ', '.$campaign.' kampanyası' : '')]];
            $last = '';
            foreach ($visit->steps->take(40) as $step) {
                $line = $this->step($step);
                if ($line !== null && $line !== $last) {
                    $way[] = [$this->clock($step->happened_at), $line];
                }
                $last = $line ?? $last;
            }
            if ($visit->contact_status === SiteVisit::ARRIVED) {
                $way[] = [$this->clock($visit->confirmed_at), $visit->contact_kind === VisitRecorder::FORM ? 'Form geldi' : 'İlk mesajı geldi'];
            }
            [$status, $ok] = match (true) {
                $visit->contact_kind === VisitRecorder::PHONE => ['Arama düğmesine bastı', false],
                $visit->contact_kind === VisitRecorder::FORM => $visit->contact_status === SiteVisit::ARRIVED ? ['Form geldi', true] : ['Formu gönderdi', false],
                default => $visit->contact_status === SiteVisit::ARRIVED ? ['Mesajı geldi', true] : ['WhatsApp\'a geçti', false],
            };

            return ['w' => match (true) {
                $at->isSameDay($now) => 'Bugün '.$at->format('H:i'),
                $at->isSameDay($now->subDay()) => 'Dün '.$at->format('H:i'),
                default => $at->day.' '.AnalyticsPeriod::short($at).' '.$at->format('H:i'),
            }, 'k' => (int) array_search($visit->contact_kind, self::KINDS, true), 's' => $source($visit->source), 'p' => $page($visit->entry_path), 't' => $status, 'ok' => $ok, 'way' => $way];
        })->all();
    }

    private function step(SiteVisitStep $step): ?string
    {
        return match ($step->kind) {
            SiteVisitStep::PAGE => $step->path === '/' ? 'Ana sayfayı açtı' : self::pageName($step->title, $step->path).' sayfasını açtı',
            VisitRecorder::WHATSAPP => 'WhatsApp\'a geçti',
            VisitRecorder::PHONE => 'Arama düğmesine bastı',
            VisitRecorder::FORM => 'Formu gönderdi',
            'eposta' => 'E-posta adresine bastı',
            'yol' => 'Yol tarifine bastı',
            default => null,
        };
    }

    public static function pageName(?string $title, string $path): string
    {
        if ($path === '/') {
            return 'Ana sayfa';
        }
        if ($title !== null && $title !== '') {
            return $title;
        }
        $slug = trim(str_replace(['-', '_'], ' ', rawurldecode(basename(rtrim($path, '/')))));

        return $slug !== '' ? mb_strtoupper(mb_substr($slug, 0, 1)).mb_substr($slug, 1) : $path;
    }

    private function clock(?\DateTimeInterface $at): string
    {
        return $at !== null ? CarbonImmutable::instance($at)->setTimezone(self::TZ)->format('H:i') : '';
    }
}
