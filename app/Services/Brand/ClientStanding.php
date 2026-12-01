<?php

namespace App\Services\Brand;

use App\Models\Agreement;
use App\Models\AgreementPayment;
use App\Models\BrandTarget;
use App\Services\Goals\BrandTargets;
use App\Services\Operator\Deliveries;
use App\Support\SchemaState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Müşteri durumu: for every paying brand its fee, how long it has been a customer, what it owes late and one
 * number from 0 to 100 that says how firmly it stands (payment, result, what we delivered). Only the operator sees
 * it. A brand under RISK_BELOW is one that may leave, with the first thing to do about it.
 */
final class ClientStanding
{
    public const int RISK_BELOW = 60;

    private const string TZ = 'Europe/Istanbul';

    /** @var array<int, array<string, mixed>>|null */
    private ?array $memo = null;

    public function __construct(private readonly Deliveries $deliveries) {}

    /**
     * @return array<int, array{fee: int, months: int, late: int, late_days: int, short: list<string>, state: string, score: int, reasons: list<string>, step: ?string}>
     */
    public function all(?CarbonImmutable $now = null): array
    {
        if ($this->memo !== null && $now === null) {
            return $this->memo;
        }
        $now ??= CarbonImmutable::now(self::TZ);
        $agreements = Agreement::query()->where('status', 'active')->whereNotNull('brand_id')->whereIn('kind', ['monthly', 'term', 'yearly', 'partnership'])->orderBy('id')->get()->groupBy('brand_id');
        if ($agreements->isEmpty()) {
            return $this->memo = [];
        }
        $late = AgreementPayment::query()->whereIn('agreement_id', $agreements->flatten()->pluck('id'))->whereNull('paid_on')->whereDate('due_on', '<', $now->toDateString())
            ->get(['agreement_id', 'amount', 'paid_amount', 'paid_on', 'due_on'])->groupBy('agreement_id');
        $targets = SchemaState::hasTable('brand_targets') ? BrandTarget::query()->whereIn('brand_id', $agreements->keys())->get()->keyBy('brand_id') : collect();
        $delivered = collect($this->deliveries->month($now)['rows'])->keyBy('brand_id');

        $out = [];
        foreach ($agreements as $brandId => $set) {
            /** @var Collection<int, Agreement> $set */
            $fee = (int) $set->sum(fn (Agreement $a): int => $a->kind === 'yearly' ? (int) round((int) $a->fee / 12) : (int) $a->fee);
            $start = $set->map(fn (Agreement $a) => $a->starts_on ?? $a->created_at)->filter()->min();
            $months = $start !== null ? (int) CarbonImmutable::parse($start->toDateString(), self::TZ)->startOfMonth()->diffInMonths($now->startOfMonth()) + 1 : 1;
            $open = $set->flatMap(fn (Agreement $a): Collection => $late->get($a->id, collect()));
            $lateSum = (int) $open->sum(fn (AgreementPayment $p): int => $p->open());
            $lateDays = (int) $open->max(fn (AgreementPayment $p): int => (int) CarbonImmutable::parse($p->due_on->toDateString(), self::TZ)->diffInDays($now->startOfDay()));
            $progress = BrandTargets::progress($targets->get($brandId));
            $short = array_map(fn (string $key): string => (string) $delivered[$brandId]['lines'][$key]['label'], (array) ($delivered[$brandId]['short'] ?? []));

            $score = 100;
            $reasons = [];
            $step = null;
            if ($lateSum > 0) {
                $score -= match (true) {
                    $lateDays > 45 => 40, $lateDays > 30 => 30, $lateDays > 15 => 20, default => 10
                };
                $reasons[] = number_format($lateSum, 0, ',', '.').' TL '.$lateDays.' gündür gecikmede';
                $step = 'Ayın sonuç kartıyla birlikte ödemeyi hatırlat.';
            }
            if ($progress['state'] === 'behind') {
                $score -= min(25, max(10, (int) round(abs((int) $progress['gap_pct']) / 2)));
                $reasons[] = 'talep amacın %'.abs((int) $progress['gap_pct']).' gerisinde';
                $step ??= 'Sonuçları konuşmak için kısa bir görüşme iste.';
            }
            if ($short !== []) {
                $score -= min(24, 8 * count($short));
                $reasons[] = 'teslimde eksik: '.mb_strtolower(implode(', ', $short));
                $step ??= 'Bu ayın eksik teslimini tamamla.';
            }
            $out[(int) $brandId] = ['fee' => $fee, 'months' => max(1, $months), 'late' => $lateSum, 'late_days' => $lateSum > 0 ? $lateDays : 0, 'short' => $short,
                'state' => (string) $progress['state'], 'score' => max(0, $score), 'reasons' => $reasons, 'step' => $step];
        }

        return $this->memo = $out;
    }

    /**
     * Brands that may leave, weakest first.
     *
     * @return list<array{brand_id: int, score: int, reasons: list<string>, step: ?string}>
     */
    public function atRisk(?CarbonImmutable $now = null): array
    {
        $rows = [];
        foreach ($this->all($now) as $brandId => $row) {
            if ($row['score'] < self::RISK_BELOW) {
                $rows[] = ['brand_id' => $brandId, 'score' => $row['score'], 'reasons' => $row['reasons'], 'step' => $row['step']];
            }
        }
        usort($rows, fn (array $a, array $b): int => $a['score'] <=> $b['score']);

        return $rows;
    }
}
