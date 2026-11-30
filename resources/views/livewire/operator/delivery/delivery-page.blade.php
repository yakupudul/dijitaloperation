@php
    $monthName = \Carbon\CarbonImmutable::parse($board['month'].'-01')->locale('tr')->isoFormat('MMMM');
    $keys = ['articles' => 'Yazı', 'posts' => 'Profil gönderisi', 'reviews' => 'Yorum cevabı', 'report' => 'Geçen ayın raporu'];
@endphp
<div class="space-y-10 text-sm dark:text-gray-200" data-delivery>
    <header>
        <h1 class="page-title">{{ $board['short'] > 0 ? $board['short'].' markada '.$monthName.' teslimi geride' : $monthName.' teslimleri yolunda' }}</h1>
        <p class="page-sub">{{ $board['total'] }} ödeyen markanın bu ay alması gereken ile aldığı. Geride kalanlar üstte.</p>
    </header>

    @if ($board['rows'] === [])
        <p class="card px-4 py-6 text-gray-600 dark:text-gray-300">Süren anlaşması olan marka yok. Anlaşma girilince marka burada görünür.</p>
    @else
        <div class="card hidden overflow-x-auto md:block">
            <table class="data-table w-full">
                <thead><tr><th class="text-left">Marka</th>@foreach ($keys as $label)<th class="text-left">{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($board['rows'] as $row)
                        <tr data-delivery-row="{{ $row['brand_id'] }}" data-short="{{ count($row['short']) }}">
                            <td><a href="{{ route('operator.brand', ['brand' => $row['brand_id']]) }}" wire:navigate class="font-medium text-gray-900 hover:underline dark:text-white">{{ $row['brand'] }}</a></td>
                            @foreach ($keys as $key => $label)
                                <td class="tabular-nums {{ $row['lines'][$key]['short'] ? 'font-medium text-error-600 dark:text-error-400' : 'text-gray-600 dark:text-gray-300' }}">{{ $row['lines'][$key]['text'] }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="space-y-3 md:hidden">
            @foreach ($board['rows'] as $row)
                <a href="{{ route('operator.brand', ['brand' => $row['brand_id']]) }}" wire:navigate class="card block px-4 py-3.5">
                    <span class="block text-[15px] font-medium text-gray-900 dark:text-white">{{ $row['brand'] }}</span>
                    <span class="mt-2 grid grid-cols-2 gap-x-4 gap-y-2">
                        @foreach ($keys as $key => $label)
                            <span class="block"><span class="block text-[13px] text-gray-500">{{ $label }}</span><span class="block tabular-nums {{ $row['lines'][$key]['short'] ? 'font-medium text-error-600 dark:text-error-400' : 'text-gray-700 dark:text-gray-300' }}">{{ $row['lines'][$key]['text'] }}</span></span>
                        @endforeach
                    </span>
                </a>
            @endforeach
        </div>
        <p class="text-[13px] text-gray-500">Yazı: sitenin haftalık yazı planına göre bu ay gönderilen. Profil gönderisi: günü geçenlerden yayınlanan. Yorum: {{ \App\Services\Operator\Deliveries::REVIEW_DAYS }} günden uzun cevapsız kalan. Rapor: ayın {{ \App\Services\Operator\Deliveries::REPORT_DAY }}'sine kadar gönderilmesi beklenir.</p>
    @endif
</div>
