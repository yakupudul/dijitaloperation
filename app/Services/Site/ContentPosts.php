<?php

namespace App\Services\Site;

use App\Models\CoreConnection;
use App\Models\DigitalAsset;
use App\Models\ExternalWriteAction;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\ExternalWrites\ExternalWriteService;
use App\Services\Integrations\WordPress\WordPressConnectorClient;
use App\Services\Work\PageSearchStats;
use App\Support\ShortCache;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Where the articles MoxDOP sent stand on the site (yakup, 2026-10-12: "Taslakta" shows the site's drafts, "Yayında"
 * the published ones). The site is asked hourly (connector 1.14.0 `/posts/status`); until then, or for an older
 * plugin, the content snapshot says it. A published article carries its Search Console clicks and impressions.
 */
final class ContentPosts
{
    public const int CACHE_HOURS = 6;

    public function __construct(private readonly WordPressConnectorClient $client) {}

    public static function cacheKey(int $siteId): string
    {
        return 'content-posts:'.$siteId;
    }

    /**
     * The WordPress posts of sent ideas: suggestion id => language => post id (source first).
     *
     * @param  Collection<int, Suggestion>  $ideas
     * @return array<int, array<string, int>>
     */
    public function postIds(Collection $ideas): array
    {
        $writeIds = [];
        foreach ($ideas as $idea) {
            foreach ([data_get($idea->action, 'article_write_id'), ...(array) data_get($idea->action, 'translation_write_ids', [])] as $id) {
                if ((int) $id > 0) {
                    $writeIds[(int) $id] = (int) $idea->id;
                }
            }
        }
        if ($writeIds === []) {
            return [];
        }
        $out = [];
        ExternalWriteAction::query()->whereIn('id', array_keys($writeIds))->whereIn('status', ['succeeded', 'partial'])->orderBy('id')->get(['id', 'result'])
            ->each(function (ExternalWriteAction $write) use ($writeIds, &$out): void {
                $ideaId = $writeIds[(int) $write->id];
                foreach ((array) data_get($write->result, 'posts', []) as $post) {
                    if (($post['ok'] ?? false) && (int) ($post['post_id'] ?? 0) > 0) {
                        $out[$ideaId][(string) ($post['language'] ?? '')] ??= (int) $post['post_id'];
                    }
                }
                if (! isset($out[$ideaId]) && (int) data_get($write->result, 'post_id') > 0) {
                    $out[$ideaId][''] = (int) data_get($write->result, 'post_id');
                }
            });

        return $out;
    }

    /**
     * post id => {status, date (Istanbul), link, checked} from the site's last answer, else the content snapshot.
     *
     * @param  list<int>  $postIds
     * @return array<int, array{status: string, date: ?CarbonImmutable, link: ?string, from: string}>
     */
    public function states(int $siteId, array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }
        $asked = (array) Cache::get(self::cacheKey($siteId), []);
        $out = [];
        $snapshot = DB::table('website_cms_object_snapshot')->where('digital_asset_id', $siteId)->where('object_type', '!=', 'attachment')
            ->whereIn('object_id', array_map('strval', $postIds))->orderByDesc('id')->get(['object_id', 'status', 'published_at', 'permalink'])->unique('object_id')->keyBy('object_id');
        foreach ($postIds as $postId) {
            $site = $asked[$postId] ?? null;
            $row = $snapshot->get((string) $postId);
            if (is_array($site) && ($site['status'] ?? 'missing') !== 'missing') {
                $out[$postId] = ['status' => (string) $site['status'], 'date' => self::date($site['date_gmt'] ?? null), 'link' => filled($site['link'] ?? null) ? (string) $site['link'] : null, 'from' => 'site'];
            } elseif ($row !== null) {
                $out[$postId] = ['status' => (string) $row->status, 'date' => self::date($row->published_at), 'link' => $row->status === 'publish' ? (string) $row->permalink : null, 'from' => 'snapshot'];
            } elseif (is_array($site)) {
                $out[$postId] = ['status' => 'missing', 'date' => null, 'link' => null, 'from' => 'site'];
            }
        }

        return $out;
    }

    /**
     * Search Console clicks and impressions of published addresses in the last 30 and 90 days.
     *
     * @param  list<string>  $urls
     * @return array<string, array{clicks30: int, impressions30: int, clicks90: int, impressions90: int}>
     */
    public function metrics(array $urls, ?DigitalAsset $site = null): array
    {
        if ($urls === []) {
            return [];
        }

        // Search Console numbers change once a day; /icerik asked them again for every site on every render.
        return ShortCache::remember('content-posts.metrics:'.($site?->id ?? 0).':'.md5(implode('|', $urls)), 1800, fn (): array => $this->readMetrics($urls, $site));
    }

    /**
     * @param  list<string>  $urls
     * @return array<string, array{clicks30: int, impressions30: int, clicks90: int, impressions90: int}>
     */
    private function readMetrics(array $urls, ?DigitalAsset $site): array
    {
        $variants = collect($urls)->flatMap(fn (string $url): array => [$url, rtrim($url, '/'), rtrim($url, '/').'/'])->unique()->values()->all();
        $since30 = now()->subDays(30)->toDateString();
        $rows = PageSearchStats::scope(DB::table('gsc_page_daily'), $site)->whereIn('page', $variants)->where('reporting_date', '>=', now()->subDays(90)->toDateString())
            ->groupBy('page')->selectRaw('page, sum(clicks) as clicks90, sum(impressions) as impressions90, sum(case when reporting_date >= ? then clicks else 0 end) as clicks30, sum(case when reporting_date >= ? then impressions else 0 end) as impressions30', [$since30, $since30])
            ->get()->keyBy(fn (object $row): string => rtrim((string) $row->page, '/'));
        $out = [];
        foreach ($urls as $url) {
            $row = $rows->get(rtrim($url, '/'));
            $out[$url] = ['clicks30' => (int) ($row->clicks30 ?? 0), 'impressions30' => (int) ($row->impressions30 ?? 0), 'clicks90' => (int) ($row->clicks90 ?? 0), 'impressions90' => (int) ($row->impressions90 ?? 0)];
        }

        return $out;
    }

    /**
     * Asks the site where the posts of its sent articles stand (connector 1.14.0); older plugins keep the snapshot.
     *
     * @return int posts asked
     */
    public function sync(DigitalAsset $site): int
    {
        $connection = CoreConnection::query()->with('credential')->where('digital_asset_id', $site->id)->where('type', 'wordpress_connector')->where('enabled', true)->first();
        if ($connection === null || version_compare((string) data_get($connection->config, 'plugin_version', '0.0.0'), '1.14.0', '<')) {
            return 0;
        }
        $ideas = self::sentIdeas()->filter(fn (Suggestion $s): bool => (int) data_get($s->action, 'site_id') === (int) $site->id);
        $byIdea = $this->postIds($ideas);
        $postIds = array_values(array_unique(array_merge(...array_map('array_values', array_values($byIdea) ?: [[]]))));
        if ($postIds === []) {
            return 0;
        }
        $states = [];
        foreach (array_chunk($postIds, 100) as $chunk) {
            foreach ($this->client->postsStatus($connection, $chunk) as $post) {
                $states[(int) ($post['post_id'] ?? 0)] = array_intersect_key($post, array_flip(['status', 'date_gmt', 'link', 'featured_media_id']));
            }
        }
        Cache::put(self::cacheKey((int) $site->id), $states, now()->addHours(self::CACHE_HOURS));
        $this->closeVanished($byIdea, $states);

        return count($states);
    }

    /**
     * Kök neden planı madde 2 (yakup 2026-11-09): MoxDOP's record must follow the site, not the other way round. An
     * approved idea whose every article the site itself answers "missing" for (deleted, or the site was reinstalled;
     * the connector answers only for posts MoxDOP made) is closed with a note instead of showing "taslak var" forever.
     * Two answers at least an hour apart are needed, so one odd answer closes nothing. Replaces one-off fixes like
     * 2027_01_12_090300_moximu_close_vanished_drafts.
     *
     * @param  array<int, array<string, int>>  $byIdea  idea id => language => post id
     * @param  array<int, array<string, mixed>>  $states  post id => the site's answer
     * @return int ideas closed
     */
    public function closeVanished(array $byIdea, array $states): int
    {
        $closed = 0;
        $ideas = Suggestion::query()->whereKey(array_keys($byIdea))->where('status', Suggestion::APPROVED)->get();
        foreach ($ideas as $idea) {
            $posts = array_values($byIdea[(int) $idea->id] ?? []);
            $answered = array_filter($posts, fn (int $postId): bool => isset($states[$postId]));
            $vanished = $posts !== [] && count($answered) === count($posts)
                && array_filter($posts, fn (int $postId): bool => ($states[$postId]['status'] ?? '') !== 'missing') === [];
            $action = (array) $idea->action;
            if (! $vanished) {
                if (isset($action['missing_since'])) {
                    unset($action['missing_since']);
                    $idea->forceFill(['action' => $action])->save();
                }

                continue;
            }
            $since = isset($action['missing_since']) ? CarbonImmutable::parse((string) $action['missing_since']) : null;
            if ($since === null) {
                $idea->forceFill(['action' => $action + ['missing_since' => now()->toIso8601String()]])->save();

                continue;
            }
            if ($since->gt(now()->subMinutes(55))) {
                continue;
            }
            $idea->forceFill(['status' => Suggestion::DISMISSED, 'resolved_at' => now(),
                'operator_note' => trim(((string) $idea->operator_note).' Sitede artık yok: gönderilen yazı sitede silinmiş ya da site yeniden kurulmuş; kendiliğinden kapatıldı.')])->save();
            $closed++;
        }

        return $closed;
    }

    /** One post's new state straight after MoxDOP changed its date (the next hourly read confirms it). */
    public static function remember(int $siteId, int $postId, array $state): void
    {
        $states = (array) Cache::get(self::cacheKey($siteId), []);
        $states[$postId] = array_intersect_key($state, array_flip(['status', 'date_gmt', 'link', 'featured_media_id']));
        Cache::put(self::cacheKey($siteId), $states, now()->addHours(self::CACHE_HOURS));
    }

    /**
     * Site events as they arrive (yakup 2026-10-14: a draft published on the site must show in MoxDOP at once). Connector
     * 1.17.0 sends the state of a post MoxDOP made with the event; for an older plugin a publish / unpublish / trash /
     * delete event of a post MoxDOP already tracks moves it too. The hourly read still confirms everything.
     *
     * @param  list<array<string, mixed>>  $events
     */
    public static function applyEvents(int $siteId, array $events): void
    {
        $states = (array) Cache::get(self::cacheKey($siteId), []);
        $changed = false;
        foreach ($events as $event) {
            $postId = ctype_digit((string) ($event['object_id'] ?? '')) ? (int) $event['object_id'] : 0;
            if ($postId < 1) {
                continue;
            }
            $sent = $event['post_state'] ?? null;
            if (is_array($sent) && (int) ($sent['post_id'] ?? 0) === $postId && filled($sent['status'] ?? null)) {
                $states[$postId] = array_intersect_key($sent, array_flip(['status', 'date_gmt', 'link', 'featured_media_id']));
                $changed = true;

                continue;
            }
            $status = ['content.published' => 'publish', 'content.unpublished' => 'draft', 'content.trashed' => 'trash', 'content.deleted' => 'missing'][$event['type'] ?? ''] ?? null;
            if ($status === null || ! isset($states[$postId]) || ! is_array($states[$postId])) {
                continue;
            }
            $before = (string) ($states[$postId]['status'] ?? '');
            $states[$postId] = ['status' => $status, 'link' => $status === 'publish' ? (string) ($event['url'] ?? '') : ''] + $states[$postId];
            if ($status === 'publish' && ($before !== 'future' || blank($states[$postId]['date_gmt'] ?? null))) {
                // A draft published by hand goes out now; a scheduled one keeps its planned date.
                $states[$postId]['date_gmt'] = (string) ($event['occurred_at'] ?? '');
            }
            $changed = true;
        }
        if ($changed) {
            Cache::put(self::cacheKey($siteId), $states, now()->addHours(self::CACHE_HOURS));
        }
    }

    public static function wakeKey(int $siteId): string
    {
        return 'content-posts:wake:'.$siteId;
    }

    /** A scheduled article this long past its hour after a scheduler call has lost its publish event on the site. */
    public const int RESCHEDULE_AFTER_MINUTES = 45;

    /**
     * Zamanlama kaçırıldı (yakup, 2026-11-28): a site whose own scheduler does not run on visits (WP-Cron switched off,
     * or a quiet site) leaves a scheduled article unpublished after its hour. Every ten minutes each site with such an
     * article gets its scheduler called once, the way an outside cron job calls it (no key in the address: WordPress
     * drops a call whose key it did not hand out itself), then is asked again where its posts stand. An article still
     * waiting 45 minutes after its hour has no publish event left on the site, so it is scheduled again for a quarter
     * of an hour later through the recorded post-date write (once in six hours per article).
     *
     * @return array{sites: int, due: int, left: int, rescheduled: int}
     */
    public function wakeDue(?User $actor = null): array
    {
        $out = ['sites' => 0, 'due' => 0, 'left' => 0, 'rescheduled' => 0];
        $overdue = fn (array $states, int $minutes = 0): array => array_keys(array_filter($states, fn (mixed $state): bool => is_array($state) && ($state['status'] ?? null) === 'future'
            && ($at = self::date($state['date_gmt'] ?? null)) !== null && $at->lte(now()->subMinutes($minutes))));
        $ideas = self::sentIdeas();
        $siteIds = $ideas->toBase()->map(fn (Suggestion $s): int => (int) data_get($s->action, 'site_id'))->filter()->unique()->values();
        foreach ($siteIds as $siteId) {
            $waiting = count($overdue((array) Cache::get(self::cacheKey($siteId), [])));
            if ($waiting === 0) {
                continue;
            }
            $site = DigitalAsset::query()->find($siteId);
            if ($site === null) {
                continue;
            }
            $status = null;
            try {
                $status = Http::timeout(20)->withHeaders(['Cache-Control' => 'no-cache'])->get(rtrim(SiteScope::origin($site), '/').'/wp-cron.php')->status();
                $this->sync($site);
            } catch (Throwable) {
                // The site did not answer: the next round tries again.
            }
            $states = (array) Cache::get(self::cacheKey($siteId), []);
            $left = count($overdue($states));
            $rescheduled = $actor !== null ? $this->reschedule($actor, $site, $ideas, $overdue($states, self::RESCHEDULE_AFTER_MINUTES)) : 0;
            Cache::put(self::wakeKey($siteId), ['at' => now()->toIso8601String(), 'due' => $waiting, 'left' => $left, 'http' => $status, 'rescheduled' => $rescheduled], now()->addDays(3));
            $out['sites']++;
            $out['due'] += $waiting;
            $out['left'] += $left;
            $out['rescheduled'] += $rescheduled;
        }

        return $out;
    }

    /**
     * @param  Collection<int, Suggestion>  $ideas
     * @param  list<int>  $postIds  scheduled posts long past their hour
     * @return int posts scheduled again
     */
    private function reschedule(User $actor, DigitalAsset $site, Collection $ideas, array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }
        $count = 0;
        $mine = $ideas->filter(fn (Suggestion $s): bool => (int) data_get($s->action, 'site_id') === (int) $site->id);
        foreach ($this->postIds($mine) as $ideaId => $byLanguage) {
            $posts = array_filter($byLanguage, fn (int $postId): bool => in_array($postId, $postIds, true)
                && Cache::add('content-posts:rescheduled:'.$site->id.':'.$postId, true, now()->addHours(6)));
            $idea = $posts !== [] ? Suggestion::query()->find($ideaId) : null;
            if ($idea === null) {
                continue;
            }
            try {
                app(ExternalWriteService::class)->requestPostDate($actor, $site, $idea, $posts, CarbonImmutable::now()->addMinutes(15), true);
                $count += count($posts);
            } catch (Throwable) {
                // Scheduling is switched off on the site, or the write is already running: the article stays as it is.
            }
        }

        return $count;
    }

    /** @return Collection<int, Suggestion> ideas whose article went to WordPress */
    public static function sentIdeas(): Collection
    {
        return Suggestion::query()->where('channel', 'search')->where('action_type', SiteSuggestionTypes::CONTENT)->whereNotNull('action->article_write_id')
            ->where('updated_at', '>=', now()->subDays(365))->get(['id', 'action']);
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse((string) $value)->timezone('Europe/Istanbul') : null;
    }
}
