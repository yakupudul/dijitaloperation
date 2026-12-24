<?php

namespace App\Services\SiteAnalytics;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * The days the Analiz screen shows (yakup 2026-12-24: "tarih filtresini çok daha iyi yap"): a ready choice or two chosen
 * days ("2026-12-01_2026-12-10"), never earlier than the first measured day, and the span it is compared with.
 */
final class AnalyticsPeriod
{
    public const string DEFAULT = 'ay';

    /** The ready choices; the screen names them. "gun", "hafta", "ay" and "uc" are also asked by connector 1.39 and 1.40. */
    public const array PRESETS = ['gun', 'dun', 'hafta', 'dort', 'ay', 'gecen', 'uc', 'yil', 'hepsi'];

    /** Visits are kept 25 months. */
    private const int MAX_DAYS = 800;

    private const array MONTHS = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    private const array DAYS = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];

    /**
     * @param  bool  $clipped  measurement began inside the asked days: the days before it are left out
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $before  the span compared with
     */
    private function __construct(
        public readonly string $key,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly bool $clipped,
        public readonly ?array $before,
        public readonly string $beforeLabel,
        private readonly CarbonImmutable $now,
    ) {}

    /** Whether an asked period means something; the two entrances refuse the rest. */
    public static function known(string $key): bool
    {
        return in_array($key, self::PRESETS, true) || self::chosen($key) !== null;
    }

    public static function for(string $key, CarbonImmutable $now, ?CarbonImmutable $first): self
    {
        $now = $now->setTimezone(SiteAnalyticsReport::TZ);
        $first = $first?->setTimezone(SiteAnalyticsReport::TZ);
        $key = self::known($key) ? $key : self::DEFAULT;
        $today = $now->startOfDay();
        $month = $today->startOfMonth();
        [$from, $to, $before, $label] = match ($key) {
            'gun' => [$today, $now, $today->subDay(), 'Dün bu saatte'],
            'dun' => [$today->subDay(), $today->subDay()->endOfDay(), $today->subDays(2), 'Önceki gün'],
            'hafta' => [$today->subDays(6), $now, $today->subDays(13), 'Önceki 7 günde'],
            'dort' => [$today->subDays(27), $now, $today->subDays(55), 'Önceki 28 günde'],
            'ay' => [$month, $now, $month->subMonthNoOverflow(), 'Geçen ayın aynı günlerinde'],
            'gecen' => [$month->subMonthNoOverflow(), $month->subDay()->endOfDay(), $month->subMonthsNoOverflow(2), 'Ondan önceki ayda'],
            'uc' => [$today->subDays(90), $now, $today->subDays(181), 'Önceki 3 ayda'],
            'yil' => [$today->subYearNoOverflow()->addDay(), $now, $today->subYearsNoOverflow(2)->addDay(), 'Önceki 12 ayda'],
            'hepsi' => [$first?->startOfDay() ?? $today, $now, null, ''],
            default => self::between(self::chosen($key), $now),
        };
        // The span before is as long as the shown one, and never runs into it (a shorter month before "Bu ay").
        $compared = $before !== null && $first !== null && $first->lte($before)
            ? [$before, $key === 'gecen' ? $from->subSecond() : $before->addSeconds((int) $from->diffInSeconds($to))->min($from)]
            : null;
        $clipped = $first !== null && $first->gt($from) && $first->startOfDay()->lte($to) && $key !== 'hepsi';

        return new self($key, $clipped ? $first->startOfDay() : $from, $to, $clipped, $compared, $label, $now);
    }

    /**
     * The same days as far as a source that reports late has them; null when it has none of them yet.
     *
     * @param  CarbonImmutable  $last  the last day the source has
     * @param  CarbonImmutable  $complete  the first day the span compared with may start on
     */
    public function until(CarbonImmutable $last, CarbonImmutable $complete): ?self
    {
        $to = CarbonImmutable::parse($last->toDateString(), SiteAnalyticsReport::TZ)->endOfDay()->min($this->to->endOfDay());
        if ($to->lt($this->from)) {
            return null;
        }
        $days = (int) $this->from->diffInDays($to->startOfDay()) + 1;
        [$start, $label] = match (true) {
            $this->key === 'ay' && $this->from->day === 1 => [$this->from->subMonthNoOverflow(), $this->beforeLabel],
            $this->key === 'gecen' && $this->from->day === 1 && $to->isSameDay($this->to) => [$this->from->subMonthNoOverflow(), $this->beforeLabel],
            // Whole weeks back, so that a Sunday is not set against a Monday.
            $this->key === 'hafta' && ! $this->clipped => [$this->from->subDays(7), 'Bir hafta önce aynı günlerde'],
            $this->key === 'dort' && ! $this->clipped => [$this->from->subDays(28), 'Dört hafta önce aynı günlerde'],
            $this->key === 'yil' && ! $this->clipped => [$this->from->subYearNoOverflow(), 'Önceki yılın aynı günlerinde'],
            default => [$this->from->subDays($days), $days === 1 ? 'Önceki gün' : 'Önceki '.$days.' günde'],
        };
        $end = $label === $this->beforeLabel && $this->key === 'gecen' ? $this->from->subSecond() : $start->addDays($days - 1)->endOfDay()->min($this->from->subSecond());
        $before = $this->key !== 'hepsi' && $complete->toDateString() <= $start->toDateString() ? [$start, $end] : null;

        return new self($this->key, $this->from, $to, $this->clipped, $before, $label, $this->now);
    }

    /** "1-24 Aralık", "24 Aralık, şu ana kadar". */
    public function label(): string
    {
        return self::span($this->from, $this->to, $this->now).($this->key === 'gun' ? ', şu ana kadar' : '');
    }

    /**
     * @param  bool  $hours  one or two days are drawn by the hour
     * @return list<array{0: CarbonImmutable, 1: string, 2: string}> the bars: start, short name under the chart, full name
     */
    public function buckets(bool $hours = true): array
    {
        $days = (int) $this->from->startOfDay()->diffInDays($this->to->startOfDay()) + 1;
        $oneMonth = $this->from->isSameMonth($this->to);
        $out = [];
        $at = $this->from;
        while ($at->lte($this->to)) {
            $date = $at->day.' '.self::short($at);
            if ($hours && $days <= 2) {
                $next = $at->addHour();
                $hour = $at->format('H:i').' - '.$next->format('H:i');
                $out[] = [$at, $at->format('H:i'), $days === 1 ? $hour : $date.' '.$hour];
            } elseif ($days <= 62) {
                $next = $at->addDay();
                $out[] = [$at, $days <= 7 ? ['Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt'][$at->dayOfWeek] : ($oneMonth ? (string) $at->day : $date), $at->day.' '.self::MONTHS[$at->month - 1].' '.self::DAYS[$at->dayOfWeek]];
            } elseif ($days <= 190) {
                $next = $at->addWeek();
                $out[] = [$at, $date, self::span($at, $next->subDay()->min($this->to), $this->now)];
            } else {
                $next = $at->startOfMonth()->addMonthNoOverflow();
                $out[] = [$at, self::short($at), self::month($at)];
            }
            $at = $next;
        }

        return $out;
    }

    public static function day(CarbonImmutable $at, CarbonImmutable $now): string
    {
        return $at->day.' '.self::MONTHS[$at->month - 1].($at->year !== $now->year ? ' '.$at->year : '');
    }

    public static function short(CarbonImmutable $at): string
    {
        return mb_substr(self::MONTHS[$at->month - 1], 0, 3);
    }

    /** "Kasım 2026". */
    public static function month(CarbonImmutable $at): string
    {
        return self::MONTHS[$at->month - 1].' '.$at->year;
    }

    private static function span(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $now): string
    {
        if ($from->isSameDay($to)) {
            return self::day($to, $now);
        }

        return $from->isSameMonth($to) ? $from->day.'-'.self::day($to, $now) : self::day($from, $now).' - '.self::day($to, $now);
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $days
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: string}
     */
    private static function between(array $days, CarbonImmutable $now): array
    {
        $to = $days[1]->endOfDay()->min($now);
        $from = $days[0]->min($to->startOfDay());
        $count = (int) $from->diffInDays($to->startOfDay()) + 1;

        return [$from, $to, $from->subDays($count), $count === 1 ? 'Önceki gün' : 'Önceki '.$count.' günde'];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null the two chosen days */
    private static function chosen(string $key): ?array
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})_(\d{4}-\d{2}-\d{2})$/', $key, $m) !== 1) {
            return null;
        }
        try {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $m[1], SiteAnalyticsReport::TZ);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $m[2], SiteAnalyticsReport::TZ);
        } catch (Throwable) {
            return null;
        }

        return $from->toDateString() === $m[1] && $to->toDateString() === $m[2] && $from->lte($to) && $from->diffInDays($to) < self::MAX_DAYS ? [$from, $to] : null;
    }
}
