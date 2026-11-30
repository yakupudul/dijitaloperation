<?php

namespace App\Services\Operator;

use App\Models\Agreement;
use App\Services\Finance\FinanceBoard;
use App\Services\Sales\SalesMonthReport;
use App\Services\Work\OperatorTime;
use Carbon\CarbonImmutable;

/**
 * Hedef: the customer goal read backwards on one page. How many customers are missing, how many a month that asks
 * for, how many applications and offers that takes at the rates of the last three months, what really came in, what
 * the running agreements bring a month, who left, and how much of the operator's week it all took.
 */
final class GoalPath
{
    public const string TZ = 'Europe/Istanbul';

    /** Rates are read from this many full months before the running one. */
    public const int RATE_MONTHS = 3;

    /** The goal's last day when the settings carry only a label. */
    public const string DEFAULT_END = '2027-12-31';

    public function __construct(private readonly FinanceBoard $board, private readonly SalesMonthReport $sales, private readonly OperatorTime $time) {}

    /** @return array<string, mixed> */
    public function page(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(self::TZ);
        $customers = $this->board->customers();
        $missing = max(0, $customers['target'] - $customers['count']);
        $end = CarbonImmutable::parse(self::DEFAULT_END, self::TZ)->endOfDay();
        $monthsLeft = max(1, (int) ceil($now->floatDiffInMonths($end)));
        $perMonth = $missing > 0 ? round($missing / $monthsLeft, 1) : 0.0;

        $months = [];
        for ($i = self::RATE_MONTHS; $i >= 0; $i--) {
            $row = $this->sales->month($now->startOfMonth()->subMonthsNoOverflow($i));
            $months[] = ['month' => $row['month'], 'running' => $i === 0, 'opened' => (int) $row['opened'], 'priced' => (int) ($row['funnel']['priced'] ?? 0),
                'won' => (int) $row['won'], 'lost' => (int) $row['lost'], 'reply_hours' => $row['reply_hours'], 'reply_waiting' => (int) $row['reply_waiting']];
        }
        $full = array_values(array_filter($months, fn (array $m): bool => ! $m['running']));
        $opened = array_sum(array_column($full, 'opened'));
        $priced = array_sum(array_column($full, 'priced'));
        $won = array_sum(array_column($full, 'won'));
        $toOffer = $opened > 0 ? $priced / $opened : null;
        $toWin = $priced > 0 && $won > 0 ? min(1.0, $won / $priced) : null;

        // What a month has to bring at those rates. Without a single win in the period no rate can be said.
        $needOffers = $toWin !== null && $perMonth > 0 ? (int) ceil($perMonth / $toWin) : null;
        $needOpened = $needOffers !== null && $toOffer !== null && $toOffer > 0 ? (int) ceil($needOffers / $toOffer) : null;
        $average = fn (int $sum): float => round($sum / max(1, count($full)), 1);

        $running = Agreement::query()->where('status', 'active')->whereNotIn('kind', ['one_time'])->get(['id', 'kind', 'fee', 'brand_id', 'party']);
        $monthly = (int) $running->sum(fn (Agreement $a): int => $a->kind === 'yearly' ? (int) round((int) $a->fee / 12) : (int) $a->fee);
        $left = Agreement::query()->with('brand:id,name')->where('status', 'ended')->whereNotIn('kind', ['one_time'])
            ->whereBetween('ends_on', [$now->subDays(90)->toDateString(), $now->toDateString()])->get()
            ->reject(fn (Agreement $a): bool => $running->contains(fn (Agreement $r): bool => $a->brand_id !== null ? $r->brand_id === $a->brand_id : $r->party === $a->party))
            ->unique(fn (Agreement $a): string => $a->brand_id !== null ? 'b'.$a->brand_id : 'p'.$a->party)->values();

        $week = rescue(fn (): array => $this->time->week(), ['minutes' => 0, 'previous' => 0, 'wait_seconds' => null, 'per_brand' => null], false);

        return [
            'count' => $customers['count'], 'target' => $customers['target'], 'by' => $customers['by'], 'missing' => $missing, 'months_left' => $monthsLeft, 'per_month' => $perMonth,
            'months' => $months,
            'chain' => [
                ['key' => 'opened', 'label' => 'Başvuru', 'need' => $needOpened, 'average' => $average($opened)],
                ['key' => 'priced', 'label' => 'Teklif', 'need' => $needOffers, 'average' => $average($priced)],
                ['key' => 'won', 'label' => 'Yeni müşteri', 'need' => $perMonth > 0 ? (int) ceil($perMonth) : 0, 'average' => $average($won)],
            ],
            'rates' => ['to_offer' => $toOffer !== null ? (int) round($toOffer * 100) : null, 'to_win' => $toWin !== null ? (int) round($toWin * 100) : null],
            'verdict' => self::verdict($won, $priced, $opened, $toOffer, $perMonth, $average($won), end($months) ?: []),
            'monthly' => $monthly, 'monthly_at_goal' => $customers['count'] > 0 ? (int) round($monthly / $customers['count'] * $customers['target']) : null,
            'left' => $left->map(fn (Agreement $a): array => ['name' => $a->name(), 'fee' => (int) $a->fee, 'on' => $a->ends_on?->toDateString()])->all(),
            'week' => ['minutes' => (int) $week['minutes'], 'previous' => (int) $week['previous'], 'wait_days' => $week['wait_seconds'] !== null ? round($week['wait_seconds'] / 86400, 1) : null,
                'budget_minutes' => OperatorTime::BRAND_WEEK_MINUTES * max(1, $customers['count']), 'budget_at_goal' => OperatorTime::BRAND_WEEK_MINUTES * $customers['target']],
        ];
    }

    /**
     * The one sentence that says where the chain is weakest.
     *
     * @param  array<string, mixed>  $running
     */
    private static function verdict(int $won, int $priced, int $opened, ?float $toOffer, float $perMonth, float $wonAverage, array $running): string
    {
        if ($perMonth <= 0) {
            return 'Hedefe ulaşıldı.';
        }
        if ($opened === 0) {
            return 'Son üç ayda hiç başvuru yok; önce başvuru gelmeli.';
        }
        if (($running['reply_waiting'] ?? 0) > 0) {
            return 'Bu ay '.$running['reply_waiting'].' kişi cevap bekliyor; en ucuz kazanç onlara bugün yazmak.';
        }
        if ($won === 0) {
            return $priced === 0 ? 'Son üç ayda '.$opened.' başvurudan hiçbiri teklife ulaşmadı; zincir başvurudan sonra kopuyor.'
                : 'Son üç ayda '.$priced.' teklif verildi, hiçbiri müşteri olmadı; zincir teklifte kopuyor.';
        }
        if ($wonAverage >= $perMonth) {
            return 'Bu hızla hedef tutuyor; zinciri bozmamak yeter.';
        }

        return $toOffer !== null && $toOffer < 0.5 ? 'Başvuruların yarısından azı teklife ulaşıyor; en çok kazandıracak yer burası.'
            : 'Tekliften müşteriye geçiş hedef için yetmiyor; ya daha çok başvuru ya da daha çok kapanış gerekiyor.';
    }
}
