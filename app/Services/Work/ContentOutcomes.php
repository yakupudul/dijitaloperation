<?php

namespace App\Services\Work;

use App\Models\DigitalAsset;
use App\Models\Suggestion;
use App\Services\SeoTasks\SeoText;
use App\Services\Site\ContentPosts;
use App\Services\Site\SiteSuggestionTypes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Yazıların sonucu (yakup, 2026-11-28: "258 yazının kaçı dizinde, kaçı gösterim alıyor?"). Every article MoxDOP sent
 * and the site published, with what Google did with it in the last 90 days (Search Console page rows): shown (it is in
 * the index: it got impressions), clicked, or silent. An article younger than YOUNG_DAYS without impressions is "too
 * early to tell", not silent. Rules only; the same numbers feed the results board and the weekly approval.
 */
final class ContentOutcomes
{
    /** Days an article gets before "no impressions" counts against it. */
    public const int YOUNG_DAYS = 30;

    public const int WINDOW_DAYS = 90;

    public function __construct(private readonly ContentPosts $posts) {}

    /**
     * @return array{window_days: int, totals: array<string, int>, by_type: array<string, array<string, int>>, sites: list<array<string, mixed>>}
     */
    public function measure(?int $brandId = null, ?int $siteId = null, bool $withArticles = false): array
    {
        $ideas = Suggestion::query()->where('channel', 'search')->where('action_type', SiteSuggestionTypes::CONTENT)->whereNotNull('action->article_write_id')
            ->where('updated_at', '>=', now()->subDays(365))->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))
            ->when($siteId !== null, fn ($q) => $q->where('action->site_id', $siteId))
            ->get(['id', 'brand_id', 'title', 'status', 'applied_at', 'action']);
        $postIds = $this->posts->postIds($ideas);
        $sites = DigitalAsset::query()->with('brand:id,name')->whereIn('id', $ideas->map(fn (Suggestion $s): int => (int) data_get($s->action, 'site_id'))->unique()->all() ?: [0])->get()->keyBy('id');
        $empty = ['published' => 0, 'shown' => 0, 'clicked' => 0, 'silent' => 0, 'young' => 0, 'impressions' => 0, 'clicks' => 0, 'waiting_on_site' => 0, 'scheduled' => 0];
        $totals = $empty;
        $byType = [];
        $out = [];
        foreach ($ideas->groupBy(fn (Suggestion $s): int => (int) data_get($s->action, 'site_id')) as $id => $rows) {
            $site = $sites->get($id);
            if ($site === null) {
                continue;
            }
            $articles = $this->articles($rows, $site, $postIds);
            $stats = PageSearchStats::forUrls(array_values(array_filter(array_column($articles, 'url'))), self::WINDOW_DAYS, $site);
            $sum = $empty;
            foreach ($articles as $i => $article) {
                if ($article['state'] !== 'publish') {
                    $sum[$article['state'] === 'future' ? 'scheduled' : 'waiting_on_site']++;

                    continue;
                }
                $stat = $stats[SeoText::urlKey((string) $article['url'])] ?? ['impressions' => 0, 'clicks' => 0, 'position' => null];
                $outcome = match (true) {
                    $stat['clicks'] > 0 => 'clicked',
                    $stat['impressions'] > 0 => 'shown',
                    $article['age_days'] !== null && $article['age_days'] < self::YOUNG_DAYS => 'young',
                    default => 'silent',
                };
                $articles[$i] += ['impressions' => $stat['impressions'], 'clicks' => $stat['clicks'], 'position' => $stat['position'], 'outcome' => $outcome];
                $type = $article['kind'].' · '.$article['page_type'];
                $byType[$type] ??= $empty;
                foreach ([&$sum, &$byType[$type]] as &$bucket) {
                    $bucket['published']++;
                    $bucket['shown'] += $outcome === 'shown' || $outcome === 'clicked' ? 1 : 0;
                    $bucket['clicked'] += $outcome === 'clicked' ? 1 : 0;
                    $bucket['silent'] += $outcome === 'silent' ? 1 : 0;
                    $bucket['young'] += $outcome === 'young' ? 1 : 0;
                    $bucket['impressions'] += $stat['impressions'];
                    $bucket['clicks'] += $stat['clicks'];
                }
                unset($bucket);
            }
            foreach ($sum as $key => $value) {
                $totals[$key] += $value;
            }
            $out[] = ['site_id' => (int) $id, 'site' => (string) ($site->name ?? $id), 'brand' => $site->brand?->name] + $sum
                + ($withArticles ? ['articles' => collect($articles)->sortByDesc(fn (array $a): int => (int) ($a['impressions'] ?? -1))->values()->all()] : []);
        }
        usort($out, fn (array $a, array $b): int => $b['published'] <=> $a['published']);
        foreach ($byType as $type => $bucket) {
            $byType[$type] = array_diff_key($bucket, ['waiting_on_site' => 1, 'scheduled' => 1]);
        }

        return ['window_days' => self::WINDOW_DAYS, 'totals' => $totals, 'by_type' => $byType, 'sites' => $out];
    }

    /**
     * @param  Collection<int, Suggestion>  $rows
     * @param  array<int, array<string, int>>  $postIds
     * @return list<array<string, mixed>>
     */
    private function articles(Collection $rows, DigitalAsset $site, array $postIds): array
    {
        $states = $this->posts->states((int) $site->id, array_values(array_unique(array_merge([], ...array_map('array_values', array_values(array_intersect_key($postIds, $rows->keyBy('id')->all())))))));
        $out = [];
        foreach ($rows as $idea) {
            $action = (array) $idea->action;
            $base = ['id' => (int) $idea->id, 'title' => (string) $idea->title, 'kind' => ($action['kind'] ?? null) === 'update' ? 'update' : 'new', 'page_type' => (string) ($action['page_type'] ?? 'blog')];
            if (! empty($action['page_update'])) {
                // A strengthened page is live once its new version was applied; it is measured on the page's own address.
                $applied = isset($action['page_apply_write_id']);
                $date = $applied && $idea->applied_at !== null ? CarbonImmutable::parse($idea->applied_at) : null;
                $out[] = $base + ['state' => $applied ? 'publish' : 'draft', 'url' => $applied ? (string) ($action['target_url'] ?? '') : '', 'language' => '',
                    'published_at' => $date?->toDateString(), 'age_days' => $date !== null ? (int) $date->diffInDays(now()) : null];

                continue;
            }
            foreach ($postIds[(int) $idea->id] ?? [] as $language => $postId) {
                $state = $states[$postId] ?? null;
                if ($state === null || in_array($state['status'], ['missing', 'trash'], true)) {
                    continue;
                }
                $out[] = $base + ['state' => (string) $state['status'], 'url' => (string) ($state['link'] ?? ''), 'language' => (string) $language,
                    'published_at' => $state['date']?->toDateString(), 'age_days' => $state['date'] !== null ? max(0, (int) $state['date']->diffInDays(now())) : null];
            }
        }

        return $out;
    }
}
