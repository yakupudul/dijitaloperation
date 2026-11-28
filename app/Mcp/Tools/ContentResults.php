<?php

namespace App\Mcp\Tools;

use App\Models\ContentTopic;
use App\Models\DigitalAsset;
use App\Models\Suggestion;
use App\Services\Site\ContentPlanner;
use App\Services\Site\ContentPosts;
use App\Services\Site\SiteSuggestionTypes;
use App\Services\Work\ContentAutopilot;
use App\Services\Work\ContentOutcomes;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Content engine results, read-only. `outcomes`: every article MoxDOP sent and the site published with its Search Console result of the last 90 days (shown = it got impressions, clicked, silent = older than 30 days without an impression, young = too early), summed in total, by article type and per site; detail=true lists each article of the site_id / brand_id asked. `engine`: per site how many written articles wait unsent and how their check stands (ok, being corrected, held with the reason), plus briefs dropped as foreign. `map`: per site the questions of its topic maps by where they are answered (own page to write, riding on another page, sent). `schedules`: per site the posts MoxDOP sent by state (published, draft, scheduled, past their hour) and the last scheduler call.')]
#[IsReadOnly]
class ContentResults extends Tool
{
    public function handle(Request $request, ContentOutcomes $outcomes): Response
    {
        $validated = $request->validate(['brand_id' => ['nullable', 'integer'], 'site_id' => ['nullable', 'integer'], 'detail' => ['nullable', 'boolean'], 'engine' => ['nullable', 'boolean']]);
        $brandId = isset($validated['brand_id']) ? (int) $validated['brand_id'] : null;
        $siteId = isset($validated['site_id']) ? (int) $validated['site_id'] : null;
        $detail = (bool) ($validated['detail'] ?? false) && ($brandId !== null || $siteId !== null);

        return Response::json(['outcomes' => $outcomes->measure($brandId, $siteId, $detail)]
            + (($validated['engine'] ?? true) ? ['engine' => $this->engine($brandId, $siteId, $detail), 'map' => $this->map($brandId, $siteId), 'schedules' => $brandId === null ? $this->schedules($siteId) : null] : []));
    }

    /** @return list<array<string, mixed>> per site with posts on it: scheduled, past their hour, drafts, and the last scheduler call */
    private function schedules(?int $siteId): array
    {
        $out = [];
        $ids = ContentPosts::sentIdeas()->toBase()->map(fn (Suggestion $s): int => (int) data_get($s->action, 'site_id'))->filter()->unique()
            ->when($siteId !== null, fn ($list) => $list->intersect([$siteId]))->values();
        foreach ($ids as $id) {
            $states = collect((array) Cache::get(ContentPosts::cacheKey($id), []))->filter(fn (mixed $s): bool => is_array($s));
            $future = $states->where('status', 'future');
            $out[] = ['site_id' => $id, 'published' => $states->where('status', 'publish')->count(), 'draft' => $states->where('status', 'draft')->count(), 'scheduled' => $future->count(),
                'past_their_hour' => $future->filter(fn (array $s): bool => filled($s['date_gmt'] ?? null) && CarbonImmutable::parse((string) $s['date_gmt'])->lte(now()))->count(),
                'last_wake' => Cache::get(ContentPosts::wakeKey($id))];
        }

        return $out;
    }

    /** @return list<array<string, int>> per site: the questions of its topic maps by where they are answered */
    private function map(?int $brandId, ?int $siteId): array
    {
        return ContentTopic::query()->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))->when($siteId !== null, fn ($q) => $q->where('website_asset_id', $siteId))
            ->get(['website_asset_id', 'status', 'coverage'])->groupBy('website_asset_id')
            ->map(fn ($list, $id): array => ['site_id' => (int) $id, 'questions' => $list->count(), 'riding_on_another_page' => $list->where('status', 'merged')->count(),
                'to_write' => $list->where('status', 'open')->where('coverage', 'missing')->count(), 'to_strengthen' => $list->where('status', 'open')->where('coverage', 'weak')->count(),
                'idea' => $list->where('status', 'idea')->count(), 'sent_or_live' => $list->whereIn('status', ['sent', 'live'])->count(),
                'answered_on_site' => $list->where('status', 'open')->where('coverage', 'covered')->count(), 'dropped' => $list->where('status', 'dropped')->count()])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function engine(?int $brandId, ?int $siteId, bool $detail): array
    {
        $ideas = Suggestion::query()->where('channel', 'search')->where('action_type', SiteSuggestionTypes::CONTENT)->where('status', Suggestion::APPROVED)
            ->whereNull('action->article_write_id')->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))
            ->when($siteId !== null, fn ($q) => $q->where('action->site_id', $siteId))->get(['id', 'brand_id', 'title', 'status', 'action']);
        $sites = DigitalAsset::query()->whereIn('id', $ideas->map(fn (Suggestion $s): int => (int) data_get($s->action, 'site_id'))->unique()->all() ?: [0])->get()->keyBy('id');
        $out = [];
        foreach ($ideas->groupBy(fn (Suggestion $s): int => (int) data_get($s->action, 'site_id')) as $id => $rows) {
            $row = ['site_id' => (int) $id, 'site' => (string) ($sites[$id]?->name ?? $id), 'language' => isset($sites[$id]) ? ContentPlanner::mainLanguage($sites[$id]) : null, 'approved_unsent' => $rows->count(), 'written' => 0, 'ok' => 0, 'fixing' => 0, 'held' => 0,
                'unchecked' => 0, 'blocked' => 0, 'briefs_dropped' => 0, 'held_reasons' => []];
            foreach ($rows as $idea) {
                $action = (array) $idea->action;
                $row['briefs_dropped'] += isset($action['brief_dropped']) ? 1 : 0;
                $row['blocked'] += isset($action['article_blocked']) ? 1 : 0;
                if (ContentAutopilot::fixing($idea)) {
                    $row['fixing']++;

                    continue;
                }
                if (! is_array($action['article'] ?? null)) {
                    continue;
                }
                $row['written']++;
                $verdict = data_get($action, 'autopilot.review.verdict');
                if ($verdict === 'ok') {
                    $row['ok']++;
                } elseif ($verdict === null) {
                    $row['unchecked']++;
                } else {
                    $row['held']++;
                    if ($detail || count($row['held_reasons']) < 3) {
                        $row['held_reasons'][] = ['id' => (int) $idea->id, 'title' => (string) $idea->title, 'reason' => (string) data_get($action, 'autopilot.review.reason'),
                            'rules' => (int) data_get($action, 'autopilot.review.rules', 0)];
                    }
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'brand_id' => $schema->integer()->description('Only this brand.'),
            'site_id' => $schema->integer()->description('Only this website (site_id from list-sites).'),
            'detail' => $schema->boolean()->description('With brand_id or site_id: list every article and every held reason.'),
            'engine' => $schema->boolean()->description('Include the engine state (default true).'),
        ];
    }
}
