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

    /** One sentence for both screens. */
    public function line(): string
    {
        $m = $this->month();
        $tl = fn (float $v): string => number_format($v, 2, ',', '.').' TL';

        return 'Bu ay ücretli AI toplamı '.$tl($m['total_try']).' ('.number_format($m['total_usd'], 2, ',', '.').' $): sıradaki işler '.$tl($m['queue_try']).', ekranların kendi çağrıları '.$tl($m['calls_try'])
            .'. Abonelikle yapılan '.number_format($m['subscription_jobs'], 0, ',', '.').' işin ek maliyeti yok.';
    }
}
