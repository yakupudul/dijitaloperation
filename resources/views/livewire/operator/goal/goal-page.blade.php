@php
    use Carbon\CarbonImmutable;

    $n = fn (int|float $v, int $d = 0): string => number_format((float) $v, $d, ',', '.');
    $one = fn (float $v): string => number_format($v, $v === floor($v) ? 0 : 1, ',', '.');
    $monthName = fn (string $m): string => CarbonImmutable::parse($m.'-01')->locale('tr')->isoFormat('MMMM');
    $hours = fn (int $minutes): string => $minutes >= 60 ? $one(round($minutes / 60, 1)).' saat' : $minutes.' dk';
    $share = $goal['target'] > 0 ? min(100, (int) round($goal['count'] / $goal['target'] * 100)) : 0;
@endphp
<div class="space-y-12 text-sm dark:text-gray-200" data-goal>
    <header>
        <h1 class="page-title">{{ $goal['target'] }} müşteriye {{ $goal['missing'] }} kaldı</h1>
        <p class="page-sub">Bugün {{ $goal['count'] }} müşteri var. {{ $goal['by'] }} için {{ $goal['months_left'] }} ay kaldı; her ay {{ $one($goal['per_month']) }} yeni müşteri gerekiyor.</p>
        <div class="mt-5 h-2 max-w-xl overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800" role="img" aria-label="{{ $goal['count'] }} / {{ $goal['target'] }}">
            <div class="h-full rounded-full bg-primary" style="width: {{ max(1, $share) }}%"></div>
        </div>
        <p class="mt-4 max-w-2xl text-[15px] leading-relaxed text-gray-900 dark:text-white" data-goal-verdict>{{ $goal['verdict'] }}</p>
    </header>

    <section data-goal-chain>
        <div class="section-head">
            <h2 class="section-title">Hedef tersten</h2>
            <span class="text-sm text-gray-500">son üç tam ayın oranlarıyla</span>
        </div>
        <div class="card overflow-x-auto">
            <table class="data-table w-full">
                <thead><tr><th class="text-left">Adım</th><th class="text-right">Ayda gereken</th><th class="text-right">Ayda gelen</th><th class="text-left">Durum</th></tr></thead>
                <tbody>
                    @foreach ($goal['chain'] as $row)
                        <tr data-goal-step="{{ $row['key'] }}">
                            <td class="font-medium text-gray-900 dark:text-white">{{ $row['label'] }}</td>
                            <td class="text-right tabular-nums">{{ $row['need'] !== null ? $n($row['need']) : 'Oran yok' }}</td>
                            <td class="text-right tabular-nums">{{ $one($row['average']) }}</td>
                            <td>
                                @if ($row['need'] === null) <span class="text-gray-500">Henüz müşteriye dönen teklif olmadığı için hesaplanamıyor</span>
                                @elseif ($row['average'] >= $row['need']) <span class="text-success-700 dark:text-success-400">Yetiyor</span>
                                @else <span class="text-error-600 dark:text-error-400">{{ $one($row['need'] - $row['average']) }} eksik</span> @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-[13px] text-gray-500">
            Başvurudan teklife {{ $goal['rates']['to_offer'] !== null ? '%'.$goal['rates']['to_offer'] : 'oran yok' }}, tekliften müşteriye {{ $goal['rates']['to_win'] !== null ? '%'.$goal['rates']['to_win'] : 'oran yok' }}.
            <a href="{{ route('operator.sales') }}" wire:navigate class="link-neutral">Satış</a>
        </p>
    </section>

    <section data-goal-months>
        <div class="section-head"><h2 class="section-title">Ay ay</h2></div>
        <div class="card overflow-x-auto">
            <table class="data-table w-full">
                <thead><tr><th class="text-left">Ay</th><th class="text-right">Başvuru</th><th class="text-right">Teklif</th><th class="text-right">Müşteri</th><th class="text-right">Kaybedilen</th><th class="text-right">Yazana ilk cevap</th></tr></thead>
                <tbody>
                    @foreach ($goal['months'] as $m)
                        <tr>
                            <td class="text-gray-900 dark:text-white">{{ $monthName($m['month']) }}@if ($m['running']) <span class="text-gray-500">(sürüyor)</span>@endif</td>
                            <td class="text-right tabular-nums">{{ $m['opened'] }}</td>
                            <td class="text-right tabular-nums">{{ $m['priced'] }}</td>
                            <td class="text-right tabular-nums">{{ $m['won'] }}</td>
                            <td class="text-right tabular-nums">{{ $m['lost'] }}</td>
                            <td class="text-right tabular-nums">{{ $m['reply_hours'] !== null ? ($m['reply_hours'] < 1 ? (int) round($m['reply_hours'] * 60).' dk' : $one(round($m['reply_hours'], 1)).' saat') : 'Yok' }}{{ $m['reply_waiting'] > 0 ? ', '.$m['reply_waiting'].' bekliyor' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="grid gap-10 lg:grid-cols-2">
        <div data-goal-income>
            <div class="section-head"><h2 class="section-title">Aylık gelir</h2></div>
            <p class="text-[28px] font-semibold tabular-nums text-gray-900 dark:text-white">{{ $n($goal['monthly']) }} ₺</p>
            <p class="mt-1 text-gray-600 dark:text-gray-300">Süren anlaşmaların bir ayda getirdiği.@if ($goal['monthly_at_goal']) Bugünkü ortalamayla {{ $goal['target'] }} müşteride {{ $n($goal['monthly_at_goal']) }} ₺ olur.@endif</p>
            @if ($goal['left'] !== [])
                <p class="mt-4 font-medium text-gray-900 dark:text-white">Son 90 günde ayrılan</p>
                <ul class="mt-1 space-y-1 text-gray-700 dark:text-gray-300">
                    @foreach ($goal['left'] as $row)<li>{{ $row['name'] }}, {{ $n($row['fee']) }} ₺</li>@endforeach
                </ul>
            @else
                <p class="mt-4 text-gray-600 dark:text-gray-300">Son 90 günde ayrılan müşteri yok.</p>
            @endif
            <p class="mt-3"><a href="{{ route('operator.finance') }}" wire:navigate class="link-neutral">Finans</a></p>
        </div>
        <div data-goal-time>
            <div class="section-head"><h2 class="section-title">Senin haftan</h2></div>
            <p class="text-[28px] font-semibold tabular-nums text-gray-900 dark:text-white">{{ $hours($goal['week']['minutes']) }}</p>
            <p class="mt-1 text-gray-600 dark:text-gray-300">
                Son 7 günde panelde geçen süre; önceki hafta {{ $hours($goal['week']['previous']) }}. Marka başına haftada 20 dakikayla bugünkü bütçe {{ $hours($goal['week']['budget_minutes']) }}, {{ $goal['target'] }} müşteride {{ $hours($goal['week']['budget_at_goal']) }}.
                @if ($goal['week']['wait_days'] !== null) Bir karar ortalama {{ $one($goal['week']['wait_days']) }} gün bekliyor; hedef 2 gün. @endif
            </p>
            <p class="mt-3"><a href="{{ route('operator.flow') }}" wire:navigate class="link-neutral">Akış</a></p>
        </div>
    </section>
</div>
