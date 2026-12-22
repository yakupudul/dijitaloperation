@php
    $num = fn (int|float $value): string => number_format($value, 0, ',', '.');
    $months = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    $day = fn ($at): string => $at->day.' '.$months[$at->month - 1];
    $when = fn (array $row): string => $row['first']->isSameDay($row['last']) ? $day($row['first'])
        : ($row['first']->month === $row['last']->month ? $row['first']->day.'-'.$day($row['last']) : $day($row['first']).' - '.$day($row['last']));
    $stay = fn (int $seconds): string => $seconds < 90 ? $seconds.' sn' : round($seconds / 60).' dk';
    $chosen = count($selected);
@endphp
<div>
@if ($report['visits'] > 0 || $report['rows'] !== [])
    <section class="anz mt-13" data-ad-clicks>
        <div class="anz-sh">
            <h2>Reklam tıklamaları</h2>
            <p>Google Ads. Yalnız panelde görünür, müşterinin sitesinde görünmez.</p>
            <div class="anz-seg sm:ml-auto" role="group" aria-label="Dönem">
                @foreach (\App\Livewire\Operator\Workspace\AdClicksSection::SPANS as $key => $label)
                    <button type="button" wire:click="setSpan('{{ $key }}')" aria-pressed="{{ $span === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div class="anz-sum">
            <div><span>Reklamdan gelen tıklama</span><b>{{ $num($report['visits']) }}</b></div>
            <div><span>Şüpheli tıklama</span><b data-suspicious>{{ $num($report['suspicious']) }}</b></div>
            <div><span>Şüpheli tıklamaya giden, yaklaşık</span><b>{{ $report['cost'] !== null ? $num($report['cost']).' '.($report['currency'] === 'TRY' ? 'TL' : $report['currency']) : 'Belli değil' }}</b></div>
        </div>

        <div class="anz-box">
            @if ($report['rows'] === [])
                <p class="anz-empty">Bu dönemde aynı adresten tekrarlayan tıklama yok.</p>
            @else
                <table class="anz-stk">
                    <thead><tr><th class="w-10"><span class="sr-only">Seç</span></th><th>Adres</th><th class="anz-n">Tıklama</th><th>Ne zaman</th><th>Sitede kalma</th><th>Neden</th><th>Öneri</th></tr></thead>
                    <tbody>
                        @foreach ($report['rows'] as $row)
                            <tr wire:key="ip-{{ $row['ip'] }}" data-ad-address="{{ $row['ip'] }}">
                                <td class="anz-e">@if ($row['decision'] === null)<input type="checkbox" class="anz-check" wire:model.live="selected" value="{{ $row['ip'] }}" id="ip-{{ $loop->index }}" aria-label="{{ $row['ip'] }} adresini seç">@endif</td>
                                <td class="anz-k"><label for="ip-{{ $loop->index }}">{{ $row['ip'] }}</label></td>
                                <td class="anz-n anz-w">{{ $row['clicks'] }}<span class="anz-lab"> tıklama, {{ $when($row) }}, {{ $stay($row['seconds']) }}</span></td>
                                <td class="anz-hidem">{{ $when($row) }}</td>
                                <td class="anz-hidem">{{ $stay($row['seconds']) }}</td>
                                <td class="anz-w">{{ $row['reason'] }}</td>
                                <td class="anz-w">
                                    @if ($row['decision'] !== null)
                                        <span class="anz-stat">{{ $row['decision'] === 'block' ? 'Engelleme listesinde' : 'Dokunulmayacak' }} <button type="button" class="anz-link" wire:click="undo('{{ $row['ip'] }}')">Geri al</button></span>
                                    @elseif ($row['propose'])
                                        <span class="anz-stat"><i class="anz-dot anz-bad"></i>Engelle</span>
                                    @else
                                        <span class="anz-stat"><i class="anz-dot"></i>Dokunma</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if ($report['rows'] !== [])
            <div class="anz-act">
                <button type="button" class="anz-btn anz-pri" wire:click="decide('block')" @disabled($chosen === 0)>{{ $chosen > 0 ? $chosen.' adresi engelle' : 'Adres seç' }}</button>
                @if ($chosen > 0)<button type="button" class="anz-btn" wire:click="decide('leave')">Bunlara dokunma</button>@endif
                <button type="button" class="anz-btn" wire:click="evidence">Google'a itiraz dosyası hazırla</button>
                <p role="status">{{ $message }}</p>
            </div>
        @endif
    </section>
@endif
</div>
