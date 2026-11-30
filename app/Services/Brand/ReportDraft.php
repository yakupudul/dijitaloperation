<?php

namespace App\Services\Brand;

use App\Models\Agreement;
use App\Models\Brand;
use App\Models\BrandFinding;
use App\Models\BrandSession;
use App\Models\GbpQueuedPost;
use App\Models\Suggestion;
use App\Services\Gbp\ReviewVoice;
use App\Services\Marketing\AiReach;
use App\Services\Site\SiteSuggestionTypes;
use App\Support\SchemaState;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Rapor taslağı: on the first days of a month every paying brand gets last month's report as a draft, written by
 * rules from what is recorded (the work finished with its result, the articles and profile posts that went out, the
 * numbers against the start numbers). It waits on the brand page like any session: the operator reads, approves and
 * sends it. When the month's session is written later it replaces the draft; an approved one is never touched.
 */
final class ReportDraft
{
    public const string TZ = 'Europe/Istanbul';

    /** A brand that started later than this day of the reported month has nothing to report yet. */
    public const int LATEST_START_DAY = 15;

    public function __construct(private readonly MonthlySession $sessions, private readonly Baseline $baseline, private readonly BrandRules $rules) {}

    /** @return array{written: int, brands: list<string>} */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(self::TZ);
        if (! SchemaState::hasColumn('brand_sessions', 'auto')) {
            return ['written' => 0, 'brands' => []];
        }
        $latest = $now->startOfMonth()->subMonthNoOverflow()->day(self::LATEST_START_DAY)->toDateString();
        $brandIds = Agreement::query()->where('status', 'active')->whereNotNull('brand_id')->whereIn('kind', ['monthly', 'term', 'partnership'])
            ->where(fn ($q) => $q->where('starts_on', '<=', $latest)->orWhere(fn ($n) => $n->whereNull('starts_on')->where('created_at', '<=', $latest.' 23:59:59')))->pluck('brand_id')->unique();
        $done = [];
        foreach (Brand::query()->whereIn('id', $brandIds)->whereNotIn('id', BrandSession::query()->where('month', $now->format('Y-m'))->select('brand_id'))->orderBy('id')->get() as $brand) {
            try {
                if ($this->draft($brand, $now) !== null) {
                    $done[] = (string) $brand->name;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return ['written' => count($done), 'brands' => $done];
    }

    /** Writes the draft of the month before $now. Null when there is nothing to say. */
    public function draft(Brand $brand, ?CarbonImmutable $now = null): ?BrandSession
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $from = $now->startOfMonth()->subMonthNoOverflow();
        $to = $from->endOfMonth();
        $label = $from->locale('tr')->isoFormat('MMMM');
        $lines = [];

        $finished = BrandFinding::query()->where('brand_id', $brand->id)->where('kind', 'finding')->where('status', 'done')->whereNotNull('result')
            ->whereBetween('resolved_at', [$from->utc(), $to->utc()])->orderByRaw('case when effect is null then 1 else 0 end')->orderBy('resolved_at')->limit(4)->get();
        foreach ($finished as $row) {
            $lines[] = ['what' => (string) $row->title, 'result' => (string) ($row->effect ?: $row->result)];
        }
        $articles = Suggestion::query()->where('brand_id', $brand->id)->where('action_type', SiteSuggestionTypes::CONTENT)->where('status', Suggestion::APPLIED)
            ->whereBetween('applied_at', [$from->utc(), $to->utc()])->count();
        if ($articles > 0) {
            $lines[] = ['what' => 'Siteye '.$articles.' yeni yazı eklendi', 'result' => ''];
        }
        $posts = SchemaState::hasTable('gbp_post_queue') ? GbpQueuedPost::query()->where('brand_id', $brand->id)->where('status', GbpQueuedPost::PUBLISHED)
            ->whereBetween('publish_on', [$from->toDateString(), $to->toDateString()])->count() : 0;
        if ($posts > 0) {
            $lines[] = ['what' => 'İşletme profilinde '.$posts.' gönderi paylaşıldı', 'result' => ''];
        }
        // Counted for the 28 days that end with the reported month, so the line and the month say the same thing.
        $reach = rescue(fn (): ?array => app(AiReach::class)->of($brand, $to->addDay()), null, false);
        if (($reach['sessions'] ?? 0) > 0) {
            $lines[] = ['what' => 'Yapay zekâ asistanlarından siteye '.$reach['sessions'].' ziyaret geldi', 'result' => implode(', ', array_map(fn (string $name, int $n): string => $name.' '.$n, array_keys($reach['by']), $reach['by']))
                .($reach['previous'] > 0 ? '. Önceki dönem '.$reach['previous'].'.' : '')];
        }
        $numbers = [];
        foreach ((array) ($this->baseline->card($brand)['lines'] ?? []) as $line) {
            if ((float) $line['start'] > 0 || (float) $line['now'] > 0) {
                $numbers[] = $line['label'].' '.self::n((float) $line['start']).' → '.self::n((float) $line['now']).($line['change'] !== null ? ' (%'.($line['change'] > 0 ? '+' : '').(int) $line['change'].')' : '');
            }
        }
        if ($numbers !== [] && count($lines) < MonthlySession::MAX_LINES) {
            $lines[] = ['what' => 'Başlangıca göre son 30 gün', 'result' => implode(', ', array_slice($numbers, 0, 4))];
        }
        // The customer reads these lines: one that breaks a brand rule is left out, not softened.
        $lines = array_values(array_filter($lines, fn (array $line): bool => $this->rules->breach($brand, trim($line['what'].' '.$line['result'])) === null));
        if ($lines === []) {
            return null;
        }
        $voice = rescue(fn (): array => app(ReviewVoice::class)->of($brand, $now)['warnings'] ?? [], [], false);
        $open = BrandFinding::query()->where('brand_id', $brand->id)->where('kind', 'finding')->whereIn('status', ['open', 'requested', 'waiting'])->count();

        return $this->sessions->write($brand, [
            'month' => $now->format('Y-m'), 'auto' => true,
            'summary' => $label.' ayının taslağı kayıtlardan kendiliğinden hazırlandı: '.$finished->count().' biten iş, '.$articles.' yazı, '.$posts.' profil gönderisi.'
                .($open > 0 ? ' '.$open.' bulgu hâlâ açık.' : '').($voice !== [] ? ' Yorumlar: '.implode(' ', $voice) : '').' Satırları oku, gerekirse düzelt, onaylayınca rapor bağlantısı gönderilmeye hazır olur.',
            'jobs' => [],
            'client_note' => $label.' ayında yapılan işler ve sonuçları aşağıda.',
            'report_lines' => array_slice($lines, 0, MonthlySession::MAX_LINES),
        ]);
    }

    private static function n(float $value): string
    {
        return number_format($value, $value === floor($value) ? 0 : 1, ',', '.');
    }
}
