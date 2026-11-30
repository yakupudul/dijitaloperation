<?php

namespace App\Services\Operator;

use App\Models\Agreement;
use App\Models\Brand;
use App\Models\BrandReport;
use App\Models\ContentSiteState;
use App\Models\DigitalAsset;
use App\Models\GbpQueuedPost;
use App\Models\Suggestion;
use App\Services\Site\SiteSuggestionTypes;
use App\Support\SchemaState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Teslim: what each paying brand was due this month against what it got, in one table. Four lines per brand, each read
 * from what the system already keeps: articles (the site's weekly rhythm against the articles sent), profile posts
 * (the posts whose day has passed against the ones published), reviews (those waiting for a reply longer than the
 * limit) and last month's report. A brand with a line behind is "short"; the rest are not listed first.
 */
final class Deliveries
{
    public const string TZ = 'Europe/Istanbul';

    /** A review may wait this many days for its reply. */
    public const int REVIEW_DAYS = 3;

    /** Reviews older than this are not chased any more. */
    public const int REVIEW_WINDOW_DAYS = 60;

    /** Last month's report is expected by this day of the month. */
    public const int REPORT_DAY = 7;

    /**
     * @return array{month: string, rows: list<array<string, mixed>>, short: int, total: int}
     */
    public function month(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $from = $now->startOfMonth();
        $weeks = intdiv($now->day, 7);
        $agreements = Agreement::query()->where('status', 'active')->whereNotNull('brand_id')->whereIn('kind', ['monthly', 'term', 'partnership'])->orderBy('id')->get()->keyBy('brand_id');
        $brands = Brand::query()->whereIn('id', $agreements->keys())->orderBy('name')->get(['id', 'name']);
        if ($brands->isEmpty()) {
            return ['month' => $now->format('Y-m'), 'rows' => [], 'short' => 0, 'total' => 0];
        }
        $ids = $brands->pluck('id')->all();
        $assets = DigitalAsset::query()->whereIn('brand_id', $ids)->get(['id', 'brand_id', 'type', 'intent']);
        $sites = $assets->where('type', 'website')->reject(fn (DigitalAsset $a): bool => (string) $a->intent === DigitalAsset::INTENT_WATCH);
        $rhythm = ContentSiteState::query()->whereIn('digital_asset_id', $sites->pluck('id'))->pluck('new_per_week', 'digital_asset_id');
        $articles = Suggestion::query()->whereIn('brand_id', $ids)->where('action_type', SiteSuggestionTypes::CONTENT)->where('status', Suggestion::APPLIED)
            ->where('applied_at', '>=', $from->utc())->selectRaw('brand_id, count(*) as n')->groupBy('brand_id')->pluck('n', 'brand_id');
        $posts = SchemaState::hasTable('gbp_post_queue') ? GbpQueuedPost::query()->whereIn('brand_id', $ids)->where('status', '!=', GbpQueuedPost::SKIPPED)
            ->whereBetween('publish_on', [$from->toDateString(), $now->subDay()->toDateString()])->where('publish_on', '>=', $from->toDateString())
            ->selectRaw("brand_id, count(*) as due, sum(case when status = 'published' then 1 else 0 end) as done")->groupBy('brand_id')->get()->keyBy('brand_id') : collect();
        // Reviews are kept per bound profile, so they are counted through the brand's active bindings.
        $owners = DB::table('core_asset_bindings as b')->join('digital_assets as a', 'a.id', '=', 'b.digital_asset_id')->whereIn('a.brand_id', $ids)->where('b.status', 'active')
            ->pluck('a.brand_id', 'b.external_resource_id');
        $reviews = [];
        foreach (DB::table('gbp_reviews')->whereIn('external_resource_id', $owners->keys())->whereRaw("(review_reply is null or cast(review_reply as text) in ('', 'null', '[]'))")
            ->whereNotNull('comment')->where('comment', '!=', '')->whereBetween('create_time', [$now->subDays(self::REVIEW_WINDOW_DAYS)->utc(), $now->subDays(self::REVIEW_DAYS)->utc()])
            ->selectRaw('external_resource_id, count(*) as n')->groupBy('external_resource_id')->pluck('n', 'external_resource_id') as $resourceId => $n) {
            $reviews[(int) $owners[$resourceId]] = ($reviews[(int) $owners[$resourceId]] ?? 0) + (int) $n;
        }
        $last = $from->subMonthNoOverflow()->format('Y-m');
        $sent = SchemaState::hasTable('brand_reports') ? BrandReport::query()->whereIn('brand_id', $ids)->where('month', $last)->whereNotNull('sent_at')->pluck('brand_id')->flip() : collect();

        $rows = [];
        foreach ($brands as $brand) {
            $perWeek = (int) $sites->where('brand_id', $brand->id)->sum(fn (DigitalAsset $a): int => (int) ($rhythm[$a->id] ?? 0));
            $agreement = $agreements[$brand->id];
            $start = CarbonImmutable::parse(($agreement->starts_on ?? $agreement->created_at)->toDateString(), self::TZ);
            // A brand that started inside the month owes only the weeks since its start.
            $owedWeeks = $start->gt($from) ? max(0, intdiv((int) $start->diffInDays($now), 7)) : $weeks;
            $due = $perWeek * $owedWeeks;
            $got = (int) ($articles[$brand->id] ?? 0);
            $post = $posts[$brand->id] ?? null;
            $waiting = (int) ($reviews[(int) $brand->id] ?? 0);
            $reportDue = $now->day > self::REPORT_DAY && $start->lt($from->subMonthNoOverflow()->endOfMonth()->subDays(14));
            $lines = [
                'articles' => ['label' => 'Yazı', 'due' => $perWeek > 0 ? $due : null, 'got' => $got, 'short' => $perWeek > 0 && $got < $due,
                    'text' => $perWeek > 0 ? $got.' / '.$due : ($got > 0 ? (string) $got : 'Plan yok')],
                'posts' => ['label' => 'Profil gönderisi', 'due' => $post !== null ? (int) $post->due : null, 'got' => (int) ($post->done ?? 0), 'short' => $post !== null && (int) $post->done < (int) $post->due,
                    'text' => $post !== null ? (int) $post->done.' / '.(int) $post->due : 'Sıra yok'],
                'reviews' => ['label' => 'Yorum cevabı', 'due' => null, 'got' => $waiting, 'short' => $waiting > 0,
                    'text' => $waiting > 0 ? $waiting.' yorum '.self::REVIEW_DAYS.' günden uzun bekliyor' : 'Bekleyen yok'],
                'report' => ['label' => 'Geçen ayın raporu', 'due' => $reportDue ? 1 : null, 'got' => isset($sent[$brand->id]) ? 1 : 0, 'short' => $reportDue && ! isset($sent[$brand->id]),
                    'text' => isset($sent[$brand->id]) ? 'Gönderildi' : ($reportDue ? 'Gönderilmedi' : 'Sırası gelmedi')],
            ];
            $short = array_keys(array_filter($lines, fn (array $line): bool => $line['short']));
            $rows[] = ['brand_id' => (int) $brand->id, 'brand' => (string) $brand->name, 'lines' => $lines, 'short' => $short];
        }
        usort($rows, fn (array $a, array $b): int => [count($b['short']), $a['brand']] <=> [count($a['short']), $b['brand']]);

        return ['month' => $now->format('Y-m'), 'rows' => $rows, 'short' => count(array_filter($rows, fn (array $row): bool => $row['short'] !== [])), 'total' => count($rows)];
    }

    /** @return Collection<int, array<string, mixed>> brands with a line behind this month */
    public function short(?CarbonImmutable $now = null): Collection
    {
        return collect($this->month($now)['rows'])->filter(fn (array $row): bool => $row['short'] !== [])->values();
    }
}
