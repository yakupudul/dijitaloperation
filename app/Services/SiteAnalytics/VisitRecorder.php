<?php

namespace App\Services\SiteAnalytics;

use App\Models\SiteMeter;
use App\Models\SiteVisit;
use App\Models\SiteVisitStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Writes what a page of a customer's website reports: a page opened, a button pressed, time spent. A robot leaves
 * nothing, except when it clicked a paid ad: that visit is kept apart as evidence and is never counted.
 */
final class VisitRecorder
{
    public const string WHATSAPP = 'whatsapp';

    public const string PHONE = 'arama';

    public const string FORM = 'form';

    /** A visit is one person with one contact: the kind that can be confirmed wins over the one that cannot. */
    public const array CONTACTS = [self::PHONE => 1, self::WHATSAPP => 2, self::FORM => 3];

    /** Steps kept for one visit; a page that reports without end stops here. */
    private const int MAX_STEPS = 150;

    private const int RELOAD_SECONDS = 5;

    private const string ROBOTS = '~(?<!cu)bot\b|crawl|spider|slurp|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|preview|facebookexternalhit|whatsapp/|telegrambot|curl/|wget|python|java/|okhttp|axios|node-fetch|go-http|phantom|selenium|puppeteer|playwright|scrapy|semrush|ahrefs|dataprovider|bytespider|archive|validator~i';

    public function __construct(private readonly VisitFlood $flood) {}

    /** @param  array{id: int, site_id: int, hosts: list<string>}  $meter */
    public function record(array $meter, array $ping, string $ip, string $agent): bool
    {
        $key = (string) ($ping['v'] ?? '');
        $kind = (string) ($ping['e'] ?? '');
        if (preg_match('/^[a-z0-9]{12,32}$/', $key) !== 1 || preg_match('/^[a-z0-9_-]{2,16}$/', $kind) !== 1) {
            return false;
        }
        $robot = $agent === '' || preg_match(self::ROBOTS, $agent) === 1 || ! empty($ping['a']);
        $visit = $this->visit($meter, $key, $kind, $ping, $ip, $agent, $robot);
        if ($visit === null) {
            return false;
        }
        $now = CarbonImmutable::now();
        if ($kind === 'sure') {
            $spent = max(0, min(3600, (int) ($ping['t'] ?? 0)));
            if ($spent > 0) {
                $visit->steps()->reorder('id', 'desc')->where('kind', SiteVisitStep::PAGE)->where('path', self::path($ping['p'] ?? ''))->first()?->increment('seconds', $spent);
            }
            $visit->forceFill(['seconds' => min(86400, $visit->seconds + $spent), 'is_human' => $visit->is_human || ! empty($ping['h']), 'last_at' => $now])->save();

            return true;
        }
        if ($visit->steps()->count() >= self::MAX_STEPS || ($kind === SiteVisitStep::PAGE && $this->loadedAgain($visit, self::path($ping['p'] ?? ''), $now))) {
            return false;
        }
        $target = preg_replace('/[^0-9a-z.@_-]/i', '', (string) ($ping['x'] ?? '')) ?? '';
        SiteVisitStep::query()->create([
            'site_visit_id' => $visit->id, 'kind' => $kind, 'path' => self::path($ping['p'] ?? ''), 'title' => self::title($ping['n'] ?? ''),
            'target' => $target !== '' ? mb_substr($target, 0, 64) : null, 'happened_at' => $now,
        ]);
        $values = ['last_at' => $now];
        if ($kind === SiteVisitStep::PAGE) {
            $values['page_count'] = min(65000, $visit->page_count + 1);
        } else {
            $values['is_human'] = true;
        }
        if (isset(self::CONTACTS[$kind]) && empty($ping['g']) && $this->outranks($kind, $visit)) {
            $values += ['contact_kind' => $kind, 'contact_status' => SiteVisit::TAPPED, 'contact_target' => $target !== '' ? mb_substr($target, 0, 32) : null,
                'contacted_at' => $now, 'match_closed_at' => null];
            // Somebody who reached the business is a person, also when the day's crowd was taken for robots.
            $values += $visit->ad_network === null ? ['is_automated' => false] : [];
        }
        $visit->forceFill($values)->save();
        $this->touch($meter['id'], $now);

        return true;
    }

    /** Some page caches load the first page of a new visitor twice within a second or two; it was opened once. */
    private function loadedAgain(SiteVisit $visit, string $path, CarbonImmutable $now): bool
    {
        $last = $visit->steps()->reorder('id', 'desc')->first();

        return $last !== null && $last->kind === SiteVisitStep::PAGE && $last->path === $path && $last->happened_at->gt($now->subSeconds(self::RELOAD_SECONDS));
    }

    private function outranks(string $kind, SiteVisit $visit): bool
    {
        return $visit->contact_kind === null
            || ($visit->contact_status !== SiteVisit::ARRIVED && self::CONTACTS[$kind] > (self::CONTACTS[$visit->contact_kind] ?? 0));
    }

    /** @param  array{id: int, site_id: int, hosts: list<string>}  $meter */
    private function visit(array $meter, string $key, string $kind, array $ping, string $ip, string $agent, bool $robot): ?SiteVisit
    {
        $visit = SiteVisit::query()->where('digital_asset_id', $meter['site_id'])->where('visit_key', $key)->first();
        if ($visit !== null) {
            return $visit->last_at->gt(now()->subHours(12)) ? $visit : null;
        }
        $from = is_array($ping['s'] ?? null) ? $ping['s'] : [];
        $read = TrafficSource::read(self::text($from['r'] ?? '', 500), self::query($from['q'] ?? []));
        $carried = false;
        // A visitor who came back by typing the address still belongs to what brought them the first time.
        if ($read['source'] === TrafficSource::DIRECT && is_array($from['o'] ?? null)) {
            $older = TrafficSource::read(self::text($from['o']['r'] ?? '', 500), self::query($from['o']['q'] ?? []));
            if ($older['source'] !== TrafficSource::DIRECT) {
                [$read, $carried] = [['click_id' => null, 'network' => null] + $older, true];
            }
        }
        $ad = $read['network'] !== null && ! $carried;
        if ($robot && ! $ad) {
            return null;
        }
        if (! $ad && ! isset(self::CONTACTS[$kind]) && $this->flood->isRunning($meter['site_id'], $read['source'])) {
            if ($kind === SiteVisitStep::PAGE) {
                $this->flood->count($meter['site_id'], $read['source']);
            }

            return null;
        }
        $width = (int) ($ping['w'] ?? 0);
        $now = CarbonImmutable::now();

        $visit = SiteVisit::query()->firstOrCreate(['digital_asset_id' => $meter['site_id'], 'visit_key' => $key], [
            'source' => $read['source'], 'source_carried' => $carried, 'campaign' => $read['campaign'],
            'entry_path' => self::path($from['p'] ?? $ping['p'] ?? ''), 'entry_title' => self::title($from['m'] ?? $ping['n'] ?? ''),
            'device' => preg_match('~ipad|tablet~i', $agent) === 1 ? 'tablet' : (preg_match('~mobi|android|iphone~i', $agent) === 1 ? 'telefon' : 'bilgisayar'),
            'is_returning' => isset($from['b']) ? (bool) $from['b'] : null,
            'is_automated' => $robot, 'ad_network' => $ad ? $read['network'] : null, 'click_id' => $ad ? $read['click_id'] : null,
            'ip' => $ad ? mb_substr($ip, 0, 45) : null, 'device_key' => $ad ? substr(sha1($agent.'|'.$width), 0, 12) : null, 'is_cellular' => $ad && ! empty($ping['c']),
            'started_at' => $now, 'last_at' => $now,
        ]);
        if (! $ad && $visit->wasRecentlyCreated) {
            $this->flood->count($meter['site_id'], $read['source']);
        }

        return $visit->refresh();
    }

    /** When the first and the last visit came, at most one write a minute. */
    private function touch(int $meterId, CarbonImmutable $now): void
    {
        if (Cache::add('site-meter.touched.'.$meterId, 1, 60)) {
            SiteMeter::query()->whereKey($meterId)->update(['last_visit_at' => $now, 'first_visit_at' => DB::raw('coalesce(first_visit_at, '.DB::connection()->getPdo()->quote($now->toDateTimeString()).')')]);
        }
    }

    /** @return array<string, string> */
    private static function query(mixed $query): array
    {
        return is_array($query) ? array_map(fn (mixed $value): string => self::text($value, 255), array_filter($query, is_scalar(...))) : [];
    }

    private static function path(mixed $path): string
    {
        $path = self::text($path, 400);
        $path = (string) (parse_url($path, PHP_URL_PATH) ?: '/');

        return mb_substr(str_starts_with($path, '/') ? $path : '/'.$path, 0, 400);
    }

    private static function title(mixed $title): ?string
    {
        $title = trim(preg_replace('/\s+/u', ' ', self::text($title, 160)) ?? '');

        return $title !== '' ? $title : null;
    }

    private static function text(mixed $value, int $length): string
    {
        return is_scalar($value) ? mb_substr(str_replace("\0", '', mb_scrub((string) $value)), 0, $length) : '';
    }
}
