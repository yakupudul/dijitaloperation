<?php

namespace App\Services\Operator;

use App\Models\AgreementPayment;
use App\Models\Brand;
use App\Models\BrandFinding;
use App\Models\BrandSession;
use App\Models\Reminder;
use App\Models\SalesLead;
use App\Models\Strategy;
use App\Models\User;
use App\Services\Ads\AdLibraries;
use App\Services\Brand\ClientStanding;
use App\Services\Brand\FirstMonth;
use App\Services\Calendar\CalendarFeed;
use App\Services\Calendar\PromiseBook;
use App\Services\Finance\FinanceBoard;
use App\Services\Finance\FinanceReminders;
use App\Services\Sales\ClosingSteps;
use App\Services\Sales\LeadIntake;
use App\Services\Sales\OfferPages;
use App\Services\Sales\TodayFive;
use App\Support\Roles;
use App\Support\SchemaState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tek gündem (Günlük Düzen 2.1). Komuta opens with the one list of the day, at most seven lines, in the order the day
 * is worked: the operator's meetings, today's people (one line), the brands that wait for his approval (one line per
 * brand), his own tasks. Everything else on Komuta stands behind "daha fazla". When the list is empty the day is
 * done, and the screen says so. Read only: each line opens the place where the work is done.
 */
final class Agenda
{
    /** A draft strategy older than this is brought to the day list; after STRATEGY_OLD_DAYS its data is called old. */
    public const int STRATEGY_STALE_DAYS = 14;

    public const int STRATEGY_OLD_DAYS = 30;

    public const int MAX = 7;

    /** How fast somebody who wrote first should get an answer in working hours. */
    public const int FIRST_ANSWER_MINUTES = 15;

    private const string TZ = 'Europe/Istanbul';

    public function __construct(private readonly CalendarFeed $calendar, private readonly TodayFive $five, private readonly ClosingSteps $closing) {}

    /**
     * @return array{rows: list<array{key: string, kind: string, when: ?string, title: string, line: string, url: string, late: bool}>, hidden: int, total: int}
     */
    public function today(int $userId): array
    {
        $rows = [...$this->part(fn (): array => $this->unanswered()), ...$this->part(fn (): array => $this->money($userId)), ...$this->part(fn (): array => $this->meetings($userId)), ...$this->part(fn (): array => $this->people()),
            ...$this->part(fn (): array => $this->brands()), ...$this->part(fn (): array => $this->promises($userId)), ...$this->part(fn (): array => $this->tasks($userId))];

        return ['rows' => array_slice($rows, 0, self::MAX), 'hidden' => max(0, count($rows) - self::MAX), 'total' => count($rows)];
    }

    /** One part failing never empties the day. */
    private function part(callable $read): array
    {
        try {
            return $read();
        } catch (Throwable $error) {
            report($error);

            return [];
        }
    }

    /**
     * Somebody new wrote and nobody has answered yet: the first line of the day, with how long the oldest has waited
     * (red after FIRST_ANSWER_MINUTES in working hours). One person opens their ready answer, several open Satış.
     */
    private function unanswered(): array
    {
        if (! SchemaState::hasTable('sales_leads')) {
            return [];
        }
        $waiting = SalesLead::query()->open()->relevant()->where('history_only', false)->whereNull('last_contact_at')->whereNotNull('last_incoming_at')
            ->where('last_incoming_at', '>=', now()->subDays(7))->orderBy('last_incoming_at')->limit(20)->get()
            ->filter(fn (SalesLead $lead): bool => ! $lead->isCustomer())->values();
        if ($waiting->isEmpty()) {
            return [];
        }
        $first = $waiting->first();
        $minutes = (int) $first->last_incoming_at->diffInMinutes(now());
        $since = $minutes < 60 ? $minutes.' dakikadır' : ($minutes < 2880 ? intdiv($minutes, 60).' saattir' : intdiv($minutes, 1440).' gündür');

        return [['key' => 'unanswered', 'kind' => 'people', 'when' => null,
            'title' => $waiting->count() === 1 ? $first->title().' cevap bekliyor' : $waiting->count().' kişi ilk cevabı bekliyor',
            'line' => ($waiting->count() === 1 ? '' : 'En eskisi '.$first->title().', ').$since.' bekliyor · hedef '.self::FIRST_ANSWER_MINUTES.' dakika',
            'url' => $waiting->count() === 1 ? $first->workUrl() : route('operator.sales'),
            'late' => $minutes >= self::FIRST_ANSWER_MINUTES && ! LeadIntake::quiet()]];
    }

    /**
     * Para: what is late, who owes it and for how long, with the month's money so far. Only the owner sees it, and
     * only while something is late (the month's own rows stay on Finans).
     */
    private function money(int $userId): array
    {
        if (! SchemaState::hasTable('agreement_payments') || ! (bool) User::query()->find($userId)?->hasRole(Roles::ADMIN)) {
            return [];
        }
        $today = CarbonImmutable::now(self::TZ)->startOfDay();
        $late = AgreementPayment::query()->with('agreement.brand:id,name')->whereNull('paid_on')->whereDate('due_on', '<=', $today->subDays(FinanceReminders::LATE_AFTER_DAYS)->toDateString())
            ->whereHas('agreement', fn ($q) => $q->where('status', 'active')->orWhere('plan', 'schedule'))->orderBy('due_on')->get()
            ->filter(fn (AgreementPayment $p): bool => $p->open() > 0)->values();
        if ($late->isEmpty()) {
            return [];
        }
        $tl = fn (int $v): string => number_format($v, 0, ',', '.').' ₺';
        $byPayer = $late->groupBy(fn (AgreementPayment $p): string => (string) $p->agreement->payer())
            ->map(fn ($rows, string $payer): array => ['payer' => $payer, 'open' => (int) $rows->sum(fn (AgreementPayment $p): int => $p->open()), 'days' => (int) $rows->max(fn (AgreementPayment $p): int => $p->daysLate())])
            ->sortByDesc('days')->values();
        $totals = app(FinanceBoard::class)->month($today)['totals'];
        $worst = (int) $byPayer->first()['days'];

        return [['key' => 'money', 'kind' => 'money', 'when' => null, 'title' => $tl((int) $late->sum(fn (AgreementPayment $p): int => $p->open())).' gecikti',
            'line' => $byPayer->take(2)->map(fn (array $p): string => $p['payer'].' '.$tl($p['open']).' ('.$p['days'].' gün)')->implode(' · ')
                .($byPayer->count() > 2 ? ' ve '.($byPayer->count() - 2).' kişi daha' : '').' · bu ay '.$tl((int) $totals['received']).' / '.$tl((int) $totals['expected']).' geldi'
                .($worst >= 45 ? ' · 45 günü geçen var' : ''),
            'url' => route('operator.finance'), 'late' => true]];
    }

    /** Today's meetings that are not over yet, by hour. */
    private function meetings(int $userId): array
    {
        $day = CarbonImmutable::now(self::TZ);
        $out = [];
        foreach ($this->calendar->own($day->startOfDay(), $day->endOfDay(), $userId) as $row) {
            if ($row['kind'] !== 'meeting' || $row['done'] || ($row['over'] && filled($row['outcome']))) {
                continue;
            }
            $out[] = ['key' => 'meeting:'.$row['id'], 'kind' => 'meeting', 'when' => $row['time'], 'title' => $row['title'],
                'line' => $row['over'] ? 'Bitti, notu bekliyor' : trim(($row['lead'] ?? $row['brand'] ?? '').($row['place'] ? ' · '.$row['place'] : ''), ' ·'),
                'url' => route('operator.calendar'), 'late' => false];
        }

        return $out;
    }

    /** Today's people, one line. */
    private function people(): array
    {
        // Said yes, not set up yet (Satış Düzeni 3.1): nearest to money, so before the day's people.
        // An offer the person keeps opening while nothing was said since: the best moment to write.
        $warm = rescue(fn (): array => app(OfferPages::class)->warm()->take(2)->map(fn ($page): array => ['key' => 'offer:'.$page->sales_lead_id, 'kind' => 'closing', 'when' => null,
            'title' => (string) $page->lead->title(), 'line' => 'Teklifi '.$page->opens.' kez açtı, son '.$page->last_opened_at->timezone('Europe/Istanbul')->format('H:i').'. Şimdi yazmanın tam zamanı.',
            'url' => route('operator.sales.lead', ['lead' => $page->sales_lead_id]), 'late' => true])->all(), [], false);
        $closing = $this->closing->open()->take(2)->map(fn (array $row): array => ['key' => 'closing:'.$row['lead']->id, 'kind' => 'closing', 'when' => null,
            'title' => (string) $row['lead']->title(), 'line' => $row['line'], 'url' => route('operator.sales.lead', ['lead' => $row['lead']->id]), 'late' => false])->all();
        $deck = $this->five->deck();
        $closing = [...$warm, ...$closing];
        if ($deck->isEmpty()) {
            return $closing;
        }
        $names = $deck->take(3)->map(fn (array $row): string => (string) $row['lead']->title())->implode(', ');

        return [...$closing, ['key' => 'people', 'kind' => 'people', 'when' => null, 'title' => 'Bugün '.$deck->count().' kişi',
            'line' => $names.($deck->count() > 3 ? ' ve '.($deck->count() - 3).' kişi daha' : ''), 'url' => route('operator.sales'), 'late' => false]];
    }

    /** Brands that wait for the operator: a monthly session to approve, work waiting for his approval, findings to hand over. One line per brand. */
    private function brands(): array
    {
        if (! SchemaState::hasTable('brand_findings')) {
            return [];
        }
        $byBrand = [];
        BrandFinding::query()->with('brand:id,name')->where('kind', 'finding')->whereIn('status', ['open', 'waiting'])->orderBy('id')->get()
            ->each(function (BrandFinding $row) use (&$byBrand): void {
                $byBrand[$row->brand_id] ??= ['name' => (string) $row->brand?->name, 'open' => 0, 'waiting' => 0, 'session' => false];
                $byBrand[$row->brand_id][$row->status]++;
                $byBrand[$row->brand_id]['cost'] = max((int) ($byBrand[$row->brand_id]['cost'] ?? 0), (int) $row->monthly_cost);
            });
        if (SchemaState::hasTable('brand_sessions')) {
            BrandSession::query()->with('brand:id,name')->where('status', 'draft')->orderBy('id')->get()->each(function (BrandSession $session) use (&$byBrand): void {
                $byBrand[$session->brand_id] ??= ['name' => (string) $session->brand?->name, 'open' => 0, 'waiting' => 0, 'session' => false];
                $byBrand[$session->brand_id]['session'] = true;
            });
        }
        $out = [];
        foreach ($byBrand as $brandId => $b) {
            $cost = (int) ($b['cost'] ?? 0);
            $parts = array_filter([$cost > 0 ? 'ayda '.number_format($cost, 0, ',', '.').' TL kaybettiren bulgu var' : null, $b['session'] ? 'aylık oturum onayını bekliyor' : null, $b['waiting'] > 0 ? $b['waiting'].' iş onayını bekliyor' : null,
                $b['open'] > 0 ? $b['open'].' bulgu çözülmeyi bekliyor' : null]);
            $out[] = ['key' => 'brand:'.$brandId, 'kind' => 'brand', 'when' => null, 'title' => $b['name'], 'line' => ucfirst(implode(', ', $parts)),
                'url' => route('operator.brand', ['brand' => $brandId]), 'late' => $cost > 0,
                'weight' => $cost * 1000000 + ($b['session'] ? 100000 : 0) + $b['waiting'] * 1000 + $b['open']];
        }
        usort($out, fn (array $a, array $b): int => [$b['weight'], $a['title']] <=> [$a['weight'], $b['title']]);
        // A new customer whose first-month step is late comes before the standing brands (at most two lines).
        $young = rescue(fn (): array => app(FirstMonth::class)->late()->take(2)->map(fn (array $row): array => ['key' => 'first:'.$row['brand']->id, 'kind' => 'brand', 'when' => null,
            'title' => (string) $row['brand']->name, 'line' => $row['line'], 'url' => route('operator.brand', ['brand' => $row['brand']->id]).'#ilk-30-gun', 'late' => true])->all(), [], false);

        $behind = [];
        $short = rescue(fn (): Collection => app(Deliveries::class)->short(), collect(), false);
        if ($short->isNotEmpty()) {
            $behind = [['key' => 'delivery', 'kind' => 'brand', 'when' => null, 'title' => $short->count().' markada bu ayın teslimi geride',
                'line' => $short->take(3)->pluck('brand')->implode(', ').($short->count() > 3 ? ' ve '.($short->count() - 3).' marka daha' : ''), 'url' => route('operator.delivery'), 'late' => true]];
        }

        // Brands whose payment, result and delivery together say they may leave: one line, weakest first.
        $leaving = rescue(function (): array {
            $risk = app(ClientStanding::class)->atRisk();
            if ($risk === []) {
                return [];
            }
            $names = Brand::query()->whereIn('id', array_column($risk, 'brand_id'))->pluck('name', 'id');
            $first = $risk[0];

            return [['key' => 'standing', 'kind' => 'brand', 'when' => null, 'title' => count($risk) === 1 ? $names[$first['brand_id']].' ayrılabilir' : count($risk).' marka ayrılabilir',
                'line' => (count($risk) === 1 ? '' : $names[$first['brand_id']].': ').ucfirst(implode(', ', $first['reasons'])).'. '.$first['step'],
                'url' => route('operator.portfolio', ['sira' => 'risk']), 'late' => true]];
        }, [], false);

        // A strategy left as a draft goes stale with the numbers it was written from: decide or archive (two lines at most).
        $drafts = rescue(fn (): array => Strategy::query()->with('brand:id,name')->where('status', 'draft')->where('updated_at', '<', now()->subDays(self::STRATEGY_STALE_DAYS))
            ->orderBy('updated_at')->limit(2)->get()->map(function (Strategy $strategy): array {
                $days = (int) $strategy->updated_at->diffInDays(now());

                return ['key' => 'strategy:'.$strategy->id, 'kind' => 'brand', 'when' => null, 'title' => trim(($strategy->brand?->name ?? '').' strateji taslağı'),
                    'line' => '«'.$strategy->title.'» '.$days.' gündür karar bekliyor'.($days >= self::STRATEGY_OLD_DAYS ? '; yazıldığı veri eskidi, yeniden yazdır ya da arşivle.' : '; onayla ya da arşivle.'),
                    'url' => route('operator.strategy', ['strategyId' => $strategy->id]), 'late' => $days >= self::STRATEGY_OLD_DAYS];
            })->all(), [], false);

        // A season about to begin is prepared before it starts: one line, the busiest sector first.
        $season = rescue(function (): array {
            // Said in the first week of the month only: the calendar moves by months, a daily line would be noise.
            if (now('Europe/Istanbul')->day > 7) {
                return [];
            }
            $coming = collect(app(AdLibraries::class)->upcoming())->where('brands', '>', 0)->sortByDesc('brands')->first();

            return $coming === null ? [] : [['key' => 'season:'.$coming['sector_id'], 'kind' => 'brand', 'when' => null, 'title' => $coming['sector'].': sezon yaklaşıyor',
                'line' => $coming['line'].' Bu türde '.$coming['brands'].' marka var.', 'url' => route('operator.libraries', ['sekme' => 'mevsim', 'sektor' => $coming['sector_id']]), 'late' => false]];
        }, [], false);

        return [...$young, ...$leaving, ...array_map(fn (array $row): array => array_diff_key($row, ['weight' => 0]), $out), ...$behind, ...$drafts, ...$season];
    }

    /** Söz defteri (Günlük Düzen 4.2): promises caught in his own messages that wait for "işe ekle?", one line. */
    private function promises(int $userId): array
    {
        $asked = app(PromiseBook::class)->asked($userId);
        if ($asked->isEmpty()) {
            return [];
        }
        $first = $asked->first();

        return [['key' => 'promises', 'kind' => 'promise', 'when' => null, 'title' => $asked->count().' söz yakalandı',
            'line' => Str::limit((filled($first->who) ? $first->who.': ' : '').$first->text, 90).($asked->count() > 1 ? ' ve '.($asked->count() - 1).' söz daha' : ''),
            'url' => route('operator.calendar').'#sozler', 'late' => false]];
    }

    /** The operator's own tasks: today's, then the ones left from earlier days and the ones without a date. */
    private function tasks(int $userId): array
    {
        $day = CarbonImmutable::now(self::TZ);
        $out = [];
        foreach ($this->calendar->own($day->startOfDay(), $day->endOfDay(), $userId) as $row) {
            if ($row['kind'] === 'task' && ! $row['done']) {
                $out['task:'.$row['id']] = ['key' => 'task:'.$row['id'], 'kind' => 'task', 'when' => $row['time'], 'title' => $row['title'],
                    'line' => (string) ($row['lead'] ?? $row['brand'] ?? ''), 'url' => route('operator.calendar'), 'late' => false];
            }
        }
        foreach (Reminder::query()->with(['brand:id,name'])->openTodos($userId)->orderByRaw('remind_at is null')->orderBy('remind_at')->orderBy('id')->limit(20)->get() as $todo) {
            $late = $todo->remind_at !== null;
            $out['task:'.$todo->id] ??= ['key' => 'task:'.$todo->id, 'kind' => 'task', 'when' => null, 'title' => (string) $todo->title,
                'line' => trim(($todo->waitsForApproval() ? 'Onayını bekliyor' : '').($late ? CarbonImmutable::instance($todo->remind_at)->setTimezone(self::TZ)->locale('tr')->isoFormat('D MMMM').' gününden kaldı' : '')
                    .($todo->brand?->name ? ' · '.$todo->brand->name : ''), ' ·'), 'url' => route('operator.calendar'), 'late' => $late];
        }

        return array_values($out);
    }
}
