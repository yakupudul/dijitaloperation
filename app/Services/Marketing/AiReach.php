<?php

namespace App\Services\Marketing;

use App\Models\Brand;
use App\Support\SchemaState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Yapay zekâ görünürlüğü, measured and not asked: the visits a brand's site really got from AI assistants (the source
 * Google Analytics recorded) in the last 28 days against the 28 before, which assistant sent them, which pages they
 * landed on, how many ended in a counted action; and beside it Bing, whose index the assistants' web search leans on.
 * No question is sent to any model and nothing is spent.
 */
final class AiReach
{
    public const int DAYS = 28;

    /** assistant => fragments of the session source */
    public const array ASSISTANTS = [
        'ChatGPT' => ['chatgpt', 'openai'],
        'Gemini' => ['gemini.google', 'bard.google'],
        'Copilot' => ['copilot'],
        'Perplexity' => ['perplexity'],
        'Claude' => ['claude.ai'],
        'Diğer' => ['deepseek', 'meta.ai', 'you.com', 'phind', 'mistral.ai', 'grok'],
    ];

    /**
     * @return array{from: ?string, to: ?string, rows: list<array<string, mixed>>, sessions: int, previous: int, brands_with: int}
     */
    public function board(?CarbonImmutable $now = null): array
    {
        $data = $this->read(null, $now);
        $brands = Brand::query()->whereIn('id', array_keys($data['brands']))->orderBy('name')->get(['id', 'name'])->keyBy('id');
        $rows = [];
        foreach ($data['brands'] as $brandId => $row) {
            if ($brands->has($brandId)) {
                $rows[] = ['brand_id' => $brandId, 'brand' => (string) $brands[$brandId]->name] + $row;
            }
        }
        usort($rows, fn (array $a, array $b): int => [$b['sessions'], $b['bing_clicks'], $a['brand']] <=> [$a['sessions'], $a['bing_clicks'], $b['brand']]);

        return ['from' => $data['from'], 'to' => $data['to'], 'rows' => $rows, 'sessions' => array_sum(array_column($rows, 'sessions')),
            'previous' => array_sum(array_column($rows, 'previous')), 'brands_with' => count(array_filter($rows, fn (array $row): bool => $row['sessions'] > 0))];
    }

    /** @return array<string, mixed>|null one brand's row; null when it has no measured site */
    public function of(Brand $brand, ?CarbonImmutable $now = null): ?array
    {
        return $this->read((int) $brand->id, $now)['brands'][(int) $brand->id] ?? null;
    }

    /** @return array{from: ?string, to: ?string, brands: array<int, array<string, mixed>>} */
    private function read(?int $brandId, ?CarbonImmutable $now): array
    {
        if (! SchemaState::hasTable('ga4_landing_source_daily')) {
            return ['from' => null, 'to' => null, 'brands' => []];
        }
        $owners = DB::table('core_asset_bindings as b')->join('digital_assets as a', 'a.id', '=', 'b.digital_asset_id')->where('b.status', 'active')->where('b.capability', 'ga4')
            ->whereNotNull('a.brand_id')->when($brandId !== null, fn ($q) => $q->where('a.brand_id', $brandId))->pluck('a.brand_id', 'b.external_resource_id');
        $sites = DB::table('digital_assets')->where('type', 'website')->whereNotNull('brand_id')->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))->pluck('brand_id', 'id');
        $to = ($now ?? CarbonImmutable::now('Europe/Istanbul'))->subDay()->startOfDay();
        $from = $to->subDays(self::DAYS - 1);
        $before = $from->subDays(self::DAYS);
        $blank = ['sessions' => 0, 'previous' => 0, 'actions' => 0.0, 'by' => [], 'pages' => [], 'measured' => false, 'bing' => false, 'bing_clicks' => 0, 'bing_impressions' => 0];
        $brands = [];
        foreach ($owners as $owner) {
            $brands[(int) $owner] ??= ['measured' => true] + $blank;
        }

        if ($owners->isNotEmpty()) {
            $wrap = fn (string $column): string => DB::getQueryGrammar()->wrap($column);
            $fragments = array_merge(...array_values(self::ASSISTANTS));
            $rows = DB::table('ga4_landing_source_daily')->whereIn('external_resource_id', $owners->keys())->whereBetween('reporting_date', [$before->toDateString(), $to->toDateString()])
                ->where(function ($q) use ($fragments, $wrap): void {
                    foreach ($fragments as $fragment) {
                        $q->orWhereRaw('lower('.$wrap('sessionSource').') like ?', ['%'.$fragment.'%']);
                    }
                })
                ->get(['external_resource_id', 'reporting_date', 'landingPage', 'sessionSource', 'sessions', 'keyEvents']);
            foreach ($rows as $row) {
                $id = (int) $owners[$row->external_resource_id];
                $n = (int) $row->sessions;
                if ((string) $row->reporting_date < $from->toDateString()) {
                    $brands[$id]['previous'] += $n;

                    continue;
                }
                $assistant = self::assistant((string) $row->sessionSource);
                $path = (string) strtok((string) $row->landingPage, '?') ?: '/';
                $brands[$id]['sessions'] += $n;
                $brands[$id]['actions'] += (float) $row->keyEvents;
                $brands[$id]['by'][$assistant] = ($brands[$id]['by'][$assistant] ?? 0) + $n;
                $brands[$id]['pages'][$path] = ($brands[$id]['pages'][$path] ?? 0) + $n;
            }
        }
        if (SchemaState::hasTable('bing_sites') && $sites->isNotEmpty()) {
            foreach (DB::table('bing_sites')->whereIn('digital_asset_id', $sites->keys())->where('verified', true)->pluck('digital_asset_id') as $assetId) {
                $brands[(int) $sites[$assetId]] ??= $blank;
                $brands[(int) $sites[$assetId]]['bing'] = true;
            }
            foreach (DB::table('bing_query_stats')->whereIn('digital_asset_id', $sites->keys())->where('week', '>=', $from->toDateString())
                ->selectRaw('digital_asset_id, sum(clicks) as clicks, sum(impressions) as impressions')->groupBy('digital_asset_id')->get() as $row) {
                $brands[(int) $sites[$row->digital_asset_id]] ??= $blank;
                $brands[(int) $sites[$row->digital_asset_id]]['bing_clicks'] += (int) $row->clicks;
                $brands[(int) $sites[$row->digital_asset_id]]['bing_impressions'] += (int) $row->impressions;
            }
        }
        foreach ($brands as &$row) {
            arsort($row['by']);
            arsort($row['pages']);
            $row['pages'] = array_slice($row['pages'], 0, 5, true);
        }

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'brands' => $brands];
    }

    public static function assistant(string $source): string
    {
        $source = mb_strtolower($source);
        foreach (self::ASSISTANTS as $name => $fragments) {
            foreach ($fragments as $fragment) {
                if (str_contains($source, $fragment)) {
                    return $name;
                }
            }
        }

        return 'Diğer';
    }
}
