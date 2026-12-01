<?php

namespace App\Services\Finance;

use App\Models\Agreement;
use App\Models\AgreementPayment;
use App\Models\AiTask;
use App\Services\AiTasks\AiWorkers;
use App\Services\Brand\Baseline;
use App\Services\Work\OperatorTime;
use App\Support\SchemaState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * İleriye bakan üç hesap, all from what Finans already keeps:
 *  - nakit: the next three months' money in and out; every open payment is moved by the days its payer usually pays
 *    late, the recurring costs come from the subscription radar;
 *  - kârlılık: per paying brand the monthly fee, the paid AI its work cost in the last 30 days and the minutes it took
 *    of the operator's last four weeks;
 *  - zam metni: the message for a fee that has stood a year, with the fee that buys the same today.
 * Nothing is sent and no fee is changed here.
 */
final class FinanceOutlook
{
    public const string TZ = FinanceBoard::TZ;

    public const int MONTHS = 3;

    /** A payer's habit is read from this many of their last paid rows and never moves a payment further than this. */
    public const int HABIT_ROWS = 6;

    public const int HABIT_MAX_DAYS = 45;

    public function __construct(private readonly FinanceBoard $board) {}

    /**
     * @return array{months: list<array{month: CarbonImmutable, due: int, expected: int, costs: int, net: int, moved_in: int}>, later: int, late_now: int, habits: list<array{name: string, days: int}>}
     */
    public function cash(?CarbonImmutable $now = null): array
    {
        $today = ($now ?? CarbonImmutable::now(self::TZ))->startOfDay();
        $end = $today->startOfMonth()->addMonthsNoOverflow(self::MONTHS - 1)->endOfMonth();
        $period = $this->board->period($today->startOfMonth(), $end);
        $rows = $period['rows']->concat($period['late'])->filter(fn (array $row): bool => (int) $row['open'] > 0)->values();
        $habits = $this->habits($rows->map(fn (array $row): int => (int) $row['agreement']->id)->unique()->all());

        $months = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $month = $today->startOfMonth()->addMonthsNoOverflow($i);
            $months[$month->format('Y-m')] = ['month' => $month, 'due' => 0, 'expected' => 0, 'costs' => 0, 'net' => 0, 'moved_in' => 0];
        }
        $later = 0;
        foreach ($rows as $row) {
            $due = $row['due'];
            $dueKey = max($due, $today)->format('Y-m');
            if (isset($months[$dueKey])) {
                $months[$dueKey]['due'] += (int) $row['open'];
            }
            $when = max($today, $due->addDays($habits[(int) $row['agreement']->id] ?? 0));
            $key = $when->format('Y-m');
            if (! isset($months[$key])) {
                $later += (int) $row['open'];

                continue;
            }
            $months[$key]['expected'] += (int) $row['open'];
            if ($key !== $dueKey) {
                $months[$key]['moved_in'] += (int) $row['open'];
            }
        }
        foreach ($this->board->subscriptions() as $sub) {
            if ($sub['stopped'] || $sub['monthly_try'] === null || $sub['brand'] !== null) {
                continue;
            }
            $steps = ['yıllık' => 12, '3 aylık' => 3, 'aylık' => 1][$sub['every']];
            for ($next = $sub['next']; $next !== null && $next->lte($end); $next = $next->addMonthsNoOverflow($steps)) {
                $key = max($next, $today)->format('Y-m');
                if (isset($months[$key])) {
                    $months[$key]['costs'] += (int) round($sub['monthly_try'] * $steps);
                }
            }
        }
        foreach ($months as &$month) {
            $month['net'] = $month['expected'] - $month['costs'];
        }
        $names = $rows->mapWithKeys(fn (array $row): array => [(int) $row['agreement']->id => (string) $row['name']]);

        return ['months' => array_values($months), 'later' => $later, 'late_now' => (int) $period['late']->sum('open'),
            'habits' => collect($habits)->filter(fn (int $days): bool => $days >= 5)->sortDesc()->map(fn (int $days, int $id): array => ['name' => (string) ($names[$id] ?? ''), 'days' => $days])->values()->all()];
    }

    /**
     * How many days after its day each agreement usually pays (average of its last paid rows, never negative).
     *
     * @param  list<int>  $agreementIds
     * @return array<int, int>
     */
    private function habits(array $agreementIds): array
    {
        $out = [];
        AgreementPayment::query()->whereIn('agreement_id', $agreementIds)->whereNotNull('paid_on')->orderByDesc('due_on')->get(['agreement_id', 'due_on', 'paid_on'])
            ->groupBy('agreement_id')->each(function (Collection $paid, int $id) use (&$out): void {
                $days = $paid->take(self::HABIT_ROWS)->map(fn (AgreementPayment $p): int => max(0, (int) $p->due_on->diffInDays($p->paid_on, false)));
                $out[$id] = min(self::HABIT_MAX_DAYS, (int) round($days->avg()));
            });

        return $out;
    }

    /**
     * KDV kenara: the money that came in this month from invoiced agreements carried KDV that is not the agency's.
     * What to keep aside for the month's declaration, before the KDV of the month's own expenses is taken off.
     *
     * @return array{received: int, vat: int, rate: int}
     */
    public function vatAside(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $received = (int) AgreementPayment::query()->whereBetween('paid_on', [$now->startOfMonth()->toDateString(), $now->endOfMonth()->toDateString()])
            ->whereHas('agreement', fn ($q) => $q->where('no_invoice', false))->get(['amount', 'paid_amount', 'paid_on'])->sum(fn (AgreementPayment $p): int => $p->received());
        $rate = (int) round((app(FinanceSettings::class)->vatFactor() - 1) * 100);

        return ['received' => $received, 'vat' => (int) round($received * $rate / 100), 'rate' => $rate];
    }

    /**
     * @return array{rows: list<array<string, mixed>>, fee: int, ai: int, minutes: int}
     */
    public function profit(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $agreements = Agreement::query()->with('brand:id,name')->where('status', 'active')->whereNotNull('brand_id')->whereIn('kind', ['monthly', 'term', 'yearly', 'partnership'])->get()->groupBy('brand_id');
        $ids = $agreements->keys()->all();
        $rate = (float) app(AiWorkers::class)->settings()['usd_try'];
        $ai = SchemaState::hasColumn('ai_tasks', 'cost_usd') ? AiTask::query()->whereIn('brand_id', $ids)->where('completed_at', '>=', $now->subDays(30)->utc())
            ->selectRaw('brand_id, sum(cost_usd) as usd, count(*) as jobs')->groupBy('brand_id')->get()->keyBy('brand_id') : collect();
        $minutes = SchemaState::hasTable('operator_activity') ? DB::table('operator_activity')->whereIn('brand_id', $ids)->where('day', '>=', $now->subDays(27)->toDateString())
            ->selectRaw('brand_id, count(*) as minutes')->groupBy('brand_id')->pluck('minutes', 'brand_id') : collect();
        $rows = [];
        foreach ($agreements as $brandId => $set) {
            $fee = (int) $set->sum(fn (Agreement $a): int => $a->kind === 'yearly' ? (int) round((int) $a->fee / 12) : (int) $a->fee);
            $cost = (int) round((float) ($ai[$brandId]->usd ?? 0) * $rate);
            $mins = (int) ($minutes[$brandId] ?? 0);
            $left = $fee - $cost;
            $rows[] = ['brand_id' => (int) $brandId, 'brand' => (string) $set->first()->brand?->name, 'fee' => $fee, 'ai' => $cost, 'jobs' => (int) ($ai[$brandId]->jobs ?? 0), 'minutes' => $mins,
                'budget' => OperatorTime::BRAND_WEEK_MINUTES * 4, 'over_time' => $mins > OperatorTime::BRAND_WEEK_MINUTES * 4, 'left' => $left,
                // What an hour of the operator's own time on this brand brought, when it took at least half an hour.
                'per_hour' => $mins >= 30 ? (int) round($left / ($mins / 60)) : null];
        }
        usort($rows, fn (array $a, array $b): int => [$a['per_hour'] ?? PHP_INT_MAX, $a['left']] <=> [$b['per_hour'] ?? PHP_INT_MAX, $b['left']]);

        return ['rows' => $rows, 'fee' => array_sum(array_column($rows, 'fee')), 'ai' => array_sum(array_column($rows, 'ai')), 'minutes' => array_sum(array_column($rows, 'minutes'))];
    }

    /**
     * The message for a raise row of {@see FinanceBoard::raises()}; null when no new fee can be named.
     *
     * @param  array<string, mixed>  $row
     */
    public function raiseText(array $row): ?string
    {
        if (($row['same'] ?? null) === null || (int) $row['same'] <= (int) $row['fee']) {
            return null;
        }
        $agreement = $row['agreement'];
        $tl = fn (int $v): string => number_format($v, 0, ',', '.').' TL';
        $since = $row['since']->locale('tr')->isoFormat('MMMM YYYY');
        $from = CarbonImmutable::now(self::TZ)->addMonthNoOverflow()->startOfMonth()->locale('tr')->isoFormat('D MMMM');
        $result = '';
        $card = $agreement->brand !== null ? rescue(fn (): ?array => app(Baseline::class)->card($agreement->brand), null, false) : null;
        foreach ((array) ($card['lines'] ?? []) as $line) {
            if (($line['change'] ?? 0) >= 10 && (float) $line['start'] > 0) {
                $result = ' Bu sürede '.mb_strtolower((string) $line['label']).' '.number_format((float) $line['start'], 0, ',', '.').' seviyesinden '.number_format((float) $line['now'], 0, ',', '.').' seviyesine çıktı.';
                break;
            }
        }

        return 'Merhaba, '.$since.' tarihinden beri '.$tl((int) $row['fee']).' + KDV '.($row['unit'] === 'yıl' ? 'yıllık' : 'aylık').' ücretle çalışıyoruz.'.$result
            .' Geçen sürede maliyetlerimiz arttığı için ücreti '.$from.' itibarıyla '.$tl((int) $row['same']).' + KDV olarak güncellemek istiyorum. Çalışmanın kapsamı aynı kalıyor. Uygun görürseniz yeni dönemi bu şekilde başlatalım.';
    }
}
