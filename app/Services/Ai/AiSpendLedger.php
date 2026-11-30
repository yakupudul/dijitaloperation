<?php

namespace App\Services\Ai;

use App\Models\AiTask;
use App\Services\AiTasks\AiWorkers;
use App\Support\SchemaState;
use Illuminate\Support\Facades\DB;

/**
 * Tek AI harcama defteri: the month's paid AI in one number. Two books existed side by side and never met: what the
 * API workers of the queue spend (with Moxi and Finans reading) and what the screens' own AI calls spend. Work done
 * through the subscription (MCP) costs nothing extra and is counted as jobs, not money.
 */
final class AiSpendLedger
{
    public function __construct(private readonly AiWorkers $workers, private readonly AiBudget $budget) {}

    /** @return array{queue_try: float, calls_try: float, total_try: float, total_usd: float, subscription_jobs: int, usd_try: float} */
    public function month(): array
    {
        $since = now('Europe/Istanbul')->startOfMonth()->utc();
        $rate = (float) $this->workers->settings()['usd_try'];
        $queue = 0.0;
        foreach ([AiWorkers::CLAUDE_API, AiWorkers::OPENAI_API] as $worker) {
            $queue += $this->workers->spendTry($worker, $since);
        }
        $calls = round($this->budget->monthSpend() * $rate, 2);
        $total = round($queue + $calls, 2);

        return [
            'queue_try' => round($queue, 2), 'calls_try' => $calls, 'total_try' => $total, 'total_usd' => $rate > 0 ? round($total / $rate, 2) : 0.0,
            'subscription_jobs' => SchemaState::hasColumn('ai_tasks', 'done_by') ? (int) DB::table('ai_tasks')->where('status', AiTask::DONE)->where('completed_at', '>=', $since)
                ->where(fn ($q) => $q->where('done_by', 'like', AiWorkers::CLAUDE_MCP.'%')->orWhere('done_by', 'like', AiWorkers::CHATGPT_MCP.'%'))->count() : 0,
            'usd_try' => $rate,
        ];
    }

    /**
     * Bütçe planı: at the month's pace, on which day the paid limit fills, and what that stops. Articles and the
     * replies people wait for are never stopped by a limit; the inner upkeep (clustering, matching, reviews of the
     * system's own data) is what waits. Null when no monthly limit is set.
     *
     * @return array{limit_try: float, spent_try: float, day: int, days: int, projected_try: float, fills_on: ?int, left_try: float, per_day_left: float}|null
     */
    public function plan(): ?array
    {
        $settings = $this->workers->settings();
        $limit = (float) array_sum(array_map(fn (array $api): float => $api['enabled'] ? (float) $api['monthly_try'] : 0.0, $settings['api']));
        if ($limit <= 0) {
            return null;
        }
        $now = now('Europe/Istanbul');
        $spent = $this->month()['total_try'];
        $pace = $spent / max(1, $now->day);
        $projected = round($pace * $now->daysInMonth, 2);
        $left = max(0.0, round($limit - $spent, 2));

        return ['limit_try' => $limit, 'spent_try' => $spent, 'day' => $now->day, 'days' => $now->daysInMonth, 'projected_try' => $projected,
            'fills_on' => $pace > 0 && $projected > $limit ? min($now->daysInMonth, (int) ceil($limit / $pace)) : null,
            'left_try' => $left, 'per_day_left' => round($left / max(1, $now->daysInMonth - $now->day + 1), 2)];
    }

    /** The plan as one or two plain sentences; '' when there is no limit. */
    public function planLine(): string
    {
        $plan = $this->plan();
        if ($plan === null) {
            return '';
        }
        $tl = fn (float $v): string => number_format($v, 0, ',', '.').' TL';
        $kept = 'Yazılar, WhatsApp ve aday cevapları sınırdan etkilenmez; bekleyen yalnız iç bakım işleri olur (kümeleme, eşleştirme, veri kontrolü).';
        if ($plan['left_try'] <= 0) {
            return 'Ayın '.$tl($plan['limit_try']).' sınırı doldu. '.$kept.' Onlar ay başında kendiliğinden devam eder ya da abonelikle yapılır.';
        }
        if ($plan['fills_on'] !== null) {
            return 'Bu hızla ayın '.$tl($plan['limit_try']).' sınırı ayın '.$plan['fills_on'].'. günü dolar (şu an '.$plan['day'].'. gün, '.$tl($plan['spent_try']).' harcandı). Sınırın ay sonuna yetmesi için günde '
                .$tl($plan['per_day_left']).' kalıyor. '.$kept;
        }

        return 'Bu hızla ay '.$tl($plan['projected_try']).' ile kapanır; '.$tl($plan['limit_try']).' sınırına yetiyor.';
    }

    /** One sentence for both screens. */
    public function line(): string
    {
        $m = $this->month();
        $tl = fn (float $v): string => number_format($v, 2, ',', '.').' TL';

        return 'Bu ay ücretli AI toplamı '.$tl($m['total_try']).' ('.number_format($m['total_usd'], 2, ',', '.').' $): sıradaki işler '.$tl($m['queue_try']).', ekranların kendi çağrıları '.$tl($m['calls_try'])
            .'. Abonelikle yapılan '.number_format($m['subscription_jobs'], 0, ',', '.').' işin ek maliyeti yok.'
            .(($plan = $this->planLine()) !== '' ? ' '.$plan : '');
    }
}
