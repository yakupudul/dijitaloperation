<?php

namespace App\Services\SiteAnalytics;

use App\Models\SiteVisit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Robots that imitate people: a real browser, a scroll, Google written as the source. One of them cannot be told from a
 * visitor, a crowd of them can: hundreds of visits a day from one source and practically nobody reaches the business.
 * While that lasts the source's visits are left out; a visitor who writes, calls or sends a form is always kept.
 */
final class VisitFlood
{
    /** Social media is not here: one shared post can bring a crowd that only looks. */
    public const array SOURCES = ['google', 'arama', 'site', TrafficSource::DIRECT];

    /** Visits of one source in a day before a flood is thought of. */
    private const int CROWD = 500;

    /** Fewer than one contact in this many visits is not people. */
    private const int VISITS_PER_CONTACT = 500;

    private const int CHECK_EVERY = 100;

    /** A flood that sends fewer visits than one check needs in this time is over. */
    private const int LASTS_HOURS = 6;

    public function isRunning(int $siteId, string $source): bool
    {
        return in_array($source, self::SOURCES, true) && Cache::has(self::key($siteId, $source));
    }

    /** @return list<string> */
    public function sources(int $siteId): array
    {
        return array_values(array_filter(self::SOURCES, fn (string $source): bool => $this->isRunning($siteId, $source)));
    }

    /** Counts a new unpaid visit, kept or left out, and looks at the day after every hundred of them. */
    public function count(int $siteId, string $source): void
    {
        if (! in_array($source, self::SOURCES, true)) {
            return;
        }
        $today = CarbonImmutable::now(SiteAnalyticsReport::TZ)->startOfDay();
        $counter = self::key($siteId, $source).':'.$today->toDateString();
        Cache::add($counter, 0, $today->addDays(2));
        $seen = (int) Cache::increment($counter);
        if ($seen % self::CHECK_EVERY !== 0) {
            return;
        }
        $this->leaveOut($siteId, $source, $today->subDay(), 0);
        if ($this->leaveOut($siteId, $source, $today, $seen)) {
            Cache::put(self::key($siteId, $source), true, now()->addHours(self::LASTS_HOURS));
        } else {
            Cache::forget(self::key($siteId, $source));
        }
    }

    /** Whether the day is a flood; its visits without a contact are then marked as robots. */
    private function leaveOut(int $siteId, string $source, CarbonImmutable $day, int $seen): bool
    {
        $visits = fn () => SiteVisit::query()->where('digital_asset_id', $siteId)->where('source', $source)->whereNull('ad_network')
            ->where('started_at', '>=', $day->utc())->where('started_at', '<', $day->addDay()->utc());
        $seen = max($seen, $visits()->count());
        $crowd = $seen >= ($day->isSameDay(CarbonImmutable::now(SiteAnalyticsReport::TZ)) && $this->isRunning($siteId, $source) ? self::CHECK_EVERY : self::CROWD);
        if (! $crowd || $visits()->whereNotNull('contact_kind')->count() * self::VISITS_PER_CONTACT >= $seen) {
            return false;
        }
        $visits()->whereNull('contact_kind')->where('is_automated', false)->update(['is_automated' => true]);

        return true;
    }

    private static function key(int $siteId, string $source): string
    {
        return 'site-flood:'.$siteId.':'.$source;
    }
}
