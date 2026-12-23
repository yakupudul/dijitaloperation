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

    public const array PERIODS = ['gun' => 'Bugün', 'hafta' => '7 gün', 'ay' => 'Bu ay', 'uc' => '3 ay'];

    /** The order the screen draws them in. */
    public const array KINDS = [VisitRecorder::WHATSAPP, VisitRecorder::PHONE, VisitRecorder::FORM];

    /** First pages named one by one; the rest are counted together. */
    private const int MAX_PAGES = 40;

    private const int MAX_RECENT = 60;

    private const array MONTHS = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    private const array DAYS = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];

    public function __construct(private readonly SiteMeters $meters, private readonly ContactMatcher $matcher, private readonly SiteTrafficReport $traffic) {}

    /** @return array<string, mixed> */
    public function for(DigitalAsset $site, string $period, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::TZ);
        $period = isset(self::PERIODS[$period]) ? $period : 'ay';
        if ($site->brand_id !== null) {
            rescue(fn (): int => $this->matcher->run((int) $site->brand_id));
        }
        $meter = $this->meters->for($site);
        [$from, $before, $label, $beforeLabel] = $this->range($period, $now);
        $beforeTo = $this->beforeEnd($period, $before, $from, $now);
        $buckets = $this->buckets($period, $from, $now);

        $sources = $pages = [];
        $contacts = $this->contacts($site->id, $from, $now);
        $visits = $this->visits($site->id, $from, $now);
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
        $compare = $meter->first_visit_at !== null && $meter->first_visit_at->lte($before);
        $prior = null;
        if ($compare) {
            $prior = $this->grouped($this->contacts($site->id, $before, $beforeTo), fn (object $row): array => [
                $source($row->source), $page($row->entry_path), (int) array_search($row->contact_kind, self::KINDS, true),
            ]);
        }
        $recent = $this->recent($site, $now, $from, $source, $page);
        $traffic = $this->traffic->for($site, $from, $now, array_column($buckets, 0), $source, $compare ? [$before, $beforeTo] : null);

        return [
            'period' => $period,
            'label' => $label,
            'before_label' => $beforeLabel,
            'state' => ! $meter->is_enabled ? 'off' : ($meter->first_visit_at === null ? 'waiting' : 'on'),
            'since' => $meter->first_visit_at !== null ? self::day(CarbonImmutable::instance($meter->first_visit_at)->setTimezone(self::TZ), $now) : '',
            // Whether measurement began inside the period: its first days are then missing, not empty.
            'partial' => $meter->first_visit_at !== null && $meter->first_visit_at->gt($from),
            'buckets' => array_map(fn (array $b): array => [$b[1], $b[2]], $buckets),
            'people' => $people,
            'visits' => $this->merged($seen),
            'before' => $prior,
            'recent' => $recent,
            'traffic' => $traffic,
            'sources' => array_map(TrafficSource::name(...), array_keys($sources)),
            'pages' => array_map(fn (string $path): array => [$path === '' ? 'Diğer sayfalar' : self::pageName($titles[$path] ?? null, $path), $path], array_map(strval(...), array_keys($pages))),
        ];
    }

    /**
     * Start of the period, start of the same span before it, and how both are called.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string, 3: string}
     */
    private function range(string $period, CarbonImmutable $now): array
    {
        $today = $now->startOfDay();

        return match ($period) {
            'gun' => [$today, $today->subDay(), self::day($now, $now).', şu ana kadar', 'Dün bu saatte'],
            'hafta' => [$today->subDays(6), $today->subDays(13), self::span($today->subDays(6), $now), 'Önceki 7 günde'],
            'uc' => [$today->subDays(90), $today->subDays(181), self::span($today->subDays(90), $now), 'Önceki 3 ayda'],
            default => [$today->startOfMonth(), $today->startOfMonth()->subMonthNoOverflow(), self::span($today->startOfMonth(), $now), 'Geçen ayın aynı günlerinde'],
        };
    }

    private function beforeEnd(string $period, CarbonImmutable $before, CarbonImmutable $from, CarbonImmutable $now): CarbonImmutable
    {
        $end = $before->addSeconds((int) $from->diffInSeconds($now));

        return $period === 'ay' && $end->gt($from) ? $from : $end;
    }

    /** @return list<array{0: CarbonImmutable, 1: string, 2: string}> start, short name under the chart, full name */
    private function buckets(string $period, CarbonImmutable $from, CarbonImmutable $now): array
    {
        $out = [];
        if ($period === 'gun') {
            for ($at = $from; $at->lte($now); $at = $at->addHour()) {
                $out[] = [$at, $at->format('H:i'), $at->format('H:i').' - '.$at->addHour()->format('H:i')];
            }
        } elseif ($period === 'uc') {
            for ($at = $from; $at->lte($now); $at = $at->addWeek()) {
                $out[] = [$at, $at->day.' '.mb_substr(self::MONTHS[$at->month - 1], 0, 3), $at->day.' '.self::MONTHS[$at->month - 1].' haftası'];
            }
        } else {
            for ($at = $from; $at->lte($now); $at = $at->addDay()) {
                $name = self::DAYS[$at->dayOfWeek];
                $out[] = [$at, $period === 'hafta' ? ['Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt'][$at->dayOfWeek] : (string) $at->day, $at->day.' '.self::MONTHS[$at->month - 1].' '.$name];
            }
        }

        return $out;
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
    private function recent(DigitalAsset $site, CarbonImmutable $now, CarbonImmutable $from, callable $source, callable $page): array
    {
        $visits = SiteVisit::query()->where('digital_asset_id', $site->id)->where('is_automated', false)->whereNotNull('contact_kind')
            ->whereBetween('contacted_at', [$from->utc(), $now->utc()])->orderByDesc('contacted_at')->limit(self::MAX_RECENT)->with('steps')->get();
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
                default => $at->day.' '.mb_substr(self::MONTHS[$at->month - 1], 0, 3).' '.$at->format('H:i'),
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

    private static function day(CarbonImmutable $at, CarbonImmutable $now): string
    {
        return $at->day.' '.self::MONTHS[$at->month - 1].($at->year !== $now->year ? ' '.$at->year : '');
    }

    private static function span(CarbonImmutable $from, CarbonImmutable $to): string
    {
        if ($from->isSameDay($to)) {
            return self::day($to, $to);
        }

        return $from->month === $to->month && $from->year === $to->year ? $from->day.'-'.self::day($to, $to) : self::day($from, $to).' - '.self::day($to, $to);
    }

    private function clock(?\DateTimeInterface $at): string
    {
        return $at !== null ? CarbonImmutable::instance($at)->setTimezone(self::TZ)->format('H:i') : '';
    }
}
