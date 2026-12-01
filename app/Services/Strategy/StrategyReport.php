<?php

namespace App\Services\Strategy;

use App\Models\Strategy;
use App\Services\Goals\BrandTargets;
use App\Services\Measurement\BrandConversionDictionary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Stratejinin karnesi: what a strategy that is being applied brought, read at its 30th, 60th and 90th day. The 30 days
 * before it began stand beside the last 30 full days, in what the brand's conversion dictionary counts as a customer
 * on the strategy's own channel. The next strategy of the brand reads the same line.
 */
class StrategyReport
{
    /** Days back where every source has delivered its numbers. */
    public const int LAG = 3;

    public const int DAYS = 30;

    /** @var list<int> */
    public const array MARKS = [90, 60, 30];

    /** A move smaller than this share is called the same. */
    public const float SAME = 0.10;

    /** @var array<string, ?string> strategy channel => dictionary channel (null = every channel together) */
    private const array CHANNEL = ['google_ads' => 'google_ads', 'meta' => 'meta', 'gbp' => 'gbp', 'site' => 'web', 'multi' => null];

    public function __construct(private readonly BrandConversionDictionary $dictionary) {}

    /**
     * @return array{day: int, mark: ?int, before: float, after: float, change: ?float, verdict: string, line: string}|null
     */
    public function of(Strategy $strategy, ?CarbonImmutable $today = null): ?array
    {
        if ($strategy->status !== 'active' || $strategy->status_changed_at === null || $strategy->brand === null) {
            return null;
        }
        $today = ($today ?? CarbonImmutable::now('Europe/Istanbul'))->startOfDay();

        return Cache::remember('strategy-report.'.$strategy->id.'.'.$today->toDateString(), now()->addHours(6), fn (): ?array => $this->read($strategy, $today));
    }

    /** @return array{day: int, mark: ?int, before: float, after: float, change: ?float, verdict: string, line: string}|null */
    private function read(Strategy $strategy, CarbonImmutable $today): ?array
    {
        $began = CarbonImmutable::parse($strategy->status_changed_at)->timezone('Europe/Istanbul')->startOfDay();
        $end = $today->subDays(self::LAG);
        $day = (int) round($began->diffInDays($end));
        if ($day < self::DAYS) {
            return ['day' => max(0, $day), 'mark' => null, 'before' => 0.0, 'after' => 0.0, 'change' => null, 'verdict' => 'early',
                'line' => 'Karne 30. günde okunur; bugün '.max(0, $day).'. gün.'];
        }
        try {
            $before = $this->demand($strategy, $began->subDays(self::DAYS), $began->subDay());
            $after = $this->demand($strategy, $end->subDays(self::DAYS - 1), $end);
        } catch (Throwable $error) {
            report($error);

            return null;
        }
        $mark = collect(self::MARKS)->first(fn (int $m): bool => $day >= $m);
        $change = $before > 0 ? round(($after - $before) / $before, 2) : null;
        $verdict = match (true) {
            $before <= 0 && $after <= 0 => 'none',
            $change === null || $change >= self::SAME => 'better',
            $change <= -self::SAME => 'worse',
            default => 'same',
        };
        $n = fn (float $v): string => rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',');
        $line = match ($verdict) {
            'none' => $mark.'. gün: önce de sonra da sayılan talep yok; ölçüm kurulmadan karne okunamaz.',
            'better' => $mark.'. gün: 30 günde '.$n($before).' talepten '.$n($after).' talebe çıktı'.($change !== null ? ' (%'.(int) round($change * 100).' artış)' : '').'. İşe yaradı.',
            'worse' => $mark.'. gün: 30 günde '.$n($before).' talepten '.$n($after).' talebe indi (%'.(int) round(abs((float) $change) * 100).' düşüş). İşe yaramadı; gözden geçir.',
            default => $mark.'. gün: 30 günde '.$n($before).' talep vardı, şimdi '.$n($after).'. Belirgin bir fark yok.',
        };

        return ['day' => $day, 'mark' => $mark, 'before' => $before, 'after' => $after, 'change' => $change, 'verdict' => $verdict, 'line' => $line];
    }

    protected function demand(Strategy $strategy, CarbonImmutable $from, CarbonImmutable $to): float
    {
        $totals = DB::transaction(fn (): array => $this->dictionary->totals($strategy->brand, $from, $to));
        $channel = self::CHANNEL[$strategy->channel] ?? null;
        if ($channel === null) {
            return round((float) $totals['total'], 1);
        }
        $sum = 0.0;
        foreach ($totals['by_source'] as $source => $value) {
            if ((BrandTargets::SOURCE_CHANNEL[$source] ?? null) === $channel) {
                $sum += (float) $value;
            }
        }

        return round($sum, 1);
    }
}
