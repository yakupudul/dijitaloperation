<div class="anz-box">
    <table class="anz-stk">
        <thead><tr><th>Site</th><th>Sürüm</th><th>Durum</th><th class="anz-n">@if ($switch)Ölçüm @endif</th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
                <tr wire:key="plugin-{{ $row['id'] }}" data-plugin-row="{{ $row['id'] }}">
                    <td class="anz-k"><a href="{{ route('operator.website', ['assetId' => $row['id']]) }}" wire:navigate class="hover:underline">{{ $row['name'] }}</a><small>{{ $row['brand'] }}</small></td>
                    <td class="anz-hidem tabular-nums">{{ $row['version'] }}</td>
                    <td class="anz-w">
                        <span class="anz-stat"><i @class(['anz-dot', 'anz-ok' => $row['tone'] === 'ok', 'anz-bad' => $row['tone'] === 'bad'])></i><span>{{ $row['state'] }}<span class="anz-lab">, {{ $row['version'] }}</span></span>
                            @if ($row['can_send'])<button type="button" class="anz-link" wire:click="send({{ $row['id'] }})" wire:loading.attr="disabled" data-send="{{ $row['id'] }}">Güncelle</button>@endif
                        </span>
                        @if ($row['detail'] !== '')<small>{{ \Illuminate\Support\Str::limit($row['detail'], 160) }}</small>@endif
                    </td>
                    <td class="anz-n anz-e">
                        @if ($switch)<button type="button" role="switch" class="anz-sw" wire:click="toggle({{ $row['id'] }})" aria-checked="{{ $row['on'] ? 'true' : 'false' }}" aria-label="{{ $row['name'] }} ölçümü"></button>@endif
                    </td>
                </tr>
            @empty
                <tr><td class="anz-empty" colspan="4">Eklentisi bağlı site yok.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
