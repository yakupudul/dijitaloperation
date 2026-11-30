@php
    $n = fn (int|float $v): string => number_format((float) $v, 0, ',', '.');
    $day = fn (?string $d): string => $d ? \Carbon\CarbonImmutable::parse($d)->locale('tr')->isoFormat('D MMMM') : '';
    $change = $board['previous'] > 0 ? (int) round(($board['sessions'] - $board['previous']) / $board['previous'] * 100) : null;
@endphp
<div class="space-y-10 text-sm dark:text-gray-200" data-ai-reach>
    <header>
        <h1 class="page-title">Yapay zekâ asistanlarından {{ $n($board['sessions']) }} ziyaret</h1>
        <p class="page-sub">
            @if ($board['from'] === null) Google Analytics verisi henüz yok.
            @else {{ $day($board['from']) }} ile {{ $day($board['to']) }} arası, {{ $board['brands_with'] }} markada. Önceki 28 günde {{ $n($board['previous']) }}{{ $change !== null ? ' (%'.($change > 0 ? '+' : '').$change.')' : '' }}. Sayılar Google Analytics'in kaydettiği gerçek ziyaretlerdir; hiçbir modele soru sorulmaz.
            @endif
        </p>
    </header>

    @if ($board['rows'] === [])
        <p class="card px-4 py-6 text-gray-600 dark:text-gray-300">Google Analytics'i bağlı marka yok. Marka sayfasından Analytics bağlanınca burada görünür.</p>
    @else
        <div class="card hidden overflow-x-auto md:block">
            <table class="data-table w-full">
                <thead><tr><th class="text-left">Marka</th><th class="text-right">Ziyaret</th><th class="text-right">Önceki 28 gün</th><th class="text-left">Hangi asistan</th><th class="text-left">En çok açılan sayfa</th><th class="text-right">Sayılan işlem</th><th class="text-right">Bing tıkı</th></tr></thead>
                <tbody>
                    @foreach ($board['rows'] as $row)
                        <tr data-ai-reach-row="{{ $row['brand_id'] }}">
                            <td><a href="{{ route('operator.brand', ['brand' => $row['brand_id']]) }}" wire:navigate class="font-medium text-gray-900 hover:underline dark:text-white">{{ $row['brand'] }}</a></td>
                            <td class="text-right tabular-nums {{ $row['sessions'] > 0 ? 'font-medium text-gray-900 dark:text-white' : 'text-gray-400' }}">{{ $row['measured'] ? $n($row['sessions']) : 'Analytics bağlı değil' }}</td>
                            <td class="text-right tabular-nums text-gray-500">{{ $row['measured'] ? $n($row['previous']) : '' }}</td>
                            <td class="text-gray-600 dark:text-gray-300">{{ collect($row['by'])->map(fn ($v, $k) => $k.' '.$n($v))->implode(', ') }}</td>
                            <td class="max-w-[16rem] truncate text-gray-600 dark:text-gray-300">{{ array_key_first($row['pages']) ?? '' }}</td>
                            <td class="text-right tabular-nums text-gray-600 dark:text-gray-300">{{ $row['sessions'] > 0 ? $n($row['actions']) : '' }}</td>
                            <td class="text-right tabular-nums {{ $row['bing'] ? 'text-gray-600 dark:text-gray-300' : 'text-gray-400' }}">{{ $row['bing'] ? $n($row['bing_clicks']) : 'Bing bağlı değil' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="space-y-3 md:hidden">
            @foreach ($board['rows'] as $row)
                <a href="{{ route('operator.brand', ['brand' => $row['brand_id']]) }}" wire:navigate class="card block px-4 py-3.5">
                    <span class="flex items-baseline justify-between gap-3"><span class="text-[15px] font-medium text-gray-900 dark:text-white">{{ $row['brand'] }}</span><span class="tabular-nums text-gray-900 dark:text-white">{{ $row['measured'] ? $n($row['sessions']).' ziyaret' : 'Analytics bağlı değil' }}</span></span>
                    <span class="mt-1 block text-[13px] text-gray-500">{{ collect($row['by'])->map(fn ($v, $k) => $k.' '.$n($v))->implode(', ') ?: 'Asistanlardan ziyaret yok' }} · {{ $row['bing'] ? 'Bing '.$n($row['bing_clicks']).' tık' : 'Bing bağlı değil' }}</span>
                </a>
            @endforeach
        </div>
        <p class="text-[13px] text-gray-500">ChatGPT ve Copilot'un web araması Bing dizinine dayanır; Bing'i bağlı olmayan markanın asistanlarda çıkması tesadüfe kalır. <a href="{{ route('operator.integrations.bing') }}" wire:navigate class="link-neutral">Bing bağlantısı</a></p>
    @endif
</div>
