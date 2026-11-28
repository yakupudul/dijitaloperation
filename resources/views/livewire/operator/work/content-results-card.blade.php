@php
    $t = $data['totals'];
    $n = fn (int $v): string => number_format($v, 0, ',', '.');
    $share = fn (int $part, int $all): string => $all > 0 ? '%'.(int) round(100 * $part / $all) : '';
@endphp
<section class="space-y-3" data-content-results>
    @if ($t['published'] > 0)
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <div class="min-w-0 flex-1">
                <h2 class="section-title mb-0!">Yazıların sonucu</h2>
                <p class="text-[13px] text-gray-500">Yayındaki {{ $n($t['published']) }} yazının {{ $n($t['shown']) }} tanesi son {{ $data['window_days'] }} günde Google'da gösterildi, {{ $n($t['clicked']) }} tanesi tıklama aldı. {{ $n($t['silent']) }} yazı bir aydan eski ve hiç gösterilmedi.</p>
            </div>
            <button type="button" wire:click="toggle" class="btn" aria-expanded="{{ $open ? 'true' : 'false' }}">{{ $open ? 'Kapat' : 'Site site göster' }}</button>
        </div>
        @if ($open)
            <div class="card">
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Site</th>
                                <th class="text-right">Yayında</th>
                                <th class="text-right" title="Son {{ $data['window_days'] }} günde en az bir gösterim alan yazılar">Gösterilen</th>
                                <th class="text-right">Tıklanan</th>
                                <th class="text-right" title="Bir aydan eski, hiç gösterim almamış yazılar">Sessiz</th>
                                <th class="text-right">Gösterim</th>
                                <th class="text-right">Tıklama</th>
                                <th class="text-right" title="Siteye gitti, henüz yayında değil">Taslak ve zamanlı</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data['sites'] as $site)
                                <tr wire:key="result-site-{{ $site['site_id'] }}" data-result-site="{{ $site['site_id'] }}">
                                    <td class="min-w-48"><span class="font-medium text-gray-900 dark:text-white">{{ $site['brand'] ?? $site['site'] }}</span><span class="block text-xs text-gray-500">{{ \Illuminate\Support\Str::limit((string) $site['site'], 40) }}</span></td>
                                    <td class="text-right tabular-nums">{{ $n($site['published']) }}</td>
                                    <td class="text-right tabular-nums">{{ $n($site['shown']) }} <span class="text-xs text-gray-500">{{ $share($site['shown'], $site['published']) }}</span></td>
                                    <td class="text-right tabular-nums">{{ $n($site['clicked']) }}</td>
                                    <td @class(['text-right tabular-nums', 'font-medium text-warning-700 dark:text-warning-400' => $site['published'] >= 4 && $site['silent'] * 2 > $site['published']])>{{ $n($site['silent']) }}</td>
                                    <td class="text-right tabular-nums">{{ $n($site['impressions']) }}</td>
                                    <td class="text-right tabular-nums">{{ $n($site['clicks']) }}</td>
                                    <td class="text-right tabular-nums">{{ $n($site['waiting_on_site'] + $site['scheduled']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($data['by_type'] !== [])
                    <p class="border-t border-gray-200 px-4 py-2.5 text-[13px] text-gray-600 dark:border-gray-800 dark:text-gray-300" data-result-types>
                        @foreach ($data['by_type'] as $type => $row)
                            <span class="mr-4 inline-block">{{ $types[$type] ?? $type }}: {{ $n($row['published']) }} yayında, {{ $n($row['shown']) }} gösterilen, {{ $n($row['clicks']) }} tıklama</span>
                        @endforeach
                    </p>
                @endif
            </div>
            @if ($silent->isNotEmpty())
                <div class="card" data-result-silent>
                    <div class="px-4 py-3">
                        <h3 class="text-sm font-medium text-gray-900 dark:text-white">Hiç gösterilmeyen yazılar <span class="font-normal tabular-nums text-gray-500">{{ $silent->count() }}</span></h3>
                        <p class="text-[13px] text-gray-500">Her biri tek tek ele alınır: sebebi bulunur, yazı güçlendirilir ya da ilgili sayfaya katılır.</p>
                    </div>
                    <ul class="divide-y divide-gray-200 border-t border-gray-200 dark:divide-gray-800 dark:border-gray-800">
                        @foreach ($silent->take(40) as $article)
                            <li class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5 px-4 py-2 text-sm" wire:key="silent-{{ $article['id'] }}-{{ $article['language'] }}">
                                <a href="{{ $article['url'] }}" target="_blank" rel="noopener" class="min-w-0 flex-[1_1_16rem] break-words text-gray-900 hover:underline dark:text-white">{{ $article['title'] }}</a>
                                <span class="text-xs text-gray-500">{{ \Illuminate\Support\Str::limit((string) $article['site'], 30) }}, {{ $article['age_days'] }} gündür yayında</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endif
    @endif
</section>
