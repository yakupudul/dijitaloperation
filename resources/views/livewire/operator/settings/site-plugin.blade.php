@php
    $table = fn (array $rows, bool $switch): \Illuminate\Contracts\View\View => view('livewire.operator.settings.partials.site-plugin-table', ['rows' => $rows, 'switch' => $switch, 'version' => $version]);
@endphp
<div class="anz" data-site-plugin @if ($busy > 0) wire:poll.4s @endif>
    <div class="anz-head">
        <div>
            <h1>Site eklentisi</h1>
            <p>{{ $version }} sürümü sitelere Analiz ekranını ekler ve ölçümü açar. Güncelleme buradan gider, sitelere girmek gerekmez.</p>
        </div>
        @if ($busy > 0)
            <button type="button" class="anz-btn anz-pri" disabled>Güncelleniyor</button>
        @elseif ($waiting > 0)
            <button type="button" class="anz-btn anz-pri" wire:click="sendAll" wire:confirm="{{ $version }} sürümü {{ $waiting }} siteye gönderilsin mi?" data-send-all>{{ $waiting }} siteyi güncelle</button>
        @endif
    </div>

    @if ($busy > 0 || $current < $total)
        <div class="anz-prog"><i style="width:{{ $total > 0 ? round($current / $total * 100) : 0 }}%"></i></div>
    @endif
    <p class="mt-2.5!" role="status" data-progress>{{ $message !== '' ? $message : ($current === $total ? 'Bütün siteler '.$version.' sürümünde.' : $current.' / '.$total.' site '.$version.' sürümünde.') }}</p>

    <section class="anz-s">
        <div class="anz-sh"><h2>Yayındaki siteler</h2><p>{{ count($live) }} site</p></div>
        {{ $table($live, true) }}
    </section>

    @if ($demo !== [])
        <section class="anz-s">
            <div class="anz-sh"><h2>Demo siteler</h2><p>{{ count($demo) }} site. Eklentileri güncellenir, ölçüm kapalı kalır, çünkü ziyaretçileri biziz.</p></div>
            {{ $table($demo, false) }}
        </section>
    @endif

    @if ($missing !== [])
        <section class="anz-s" data-without-plugin>
            <div class="anz-sh"><h2>Eklentisi olmayan siteler</h2><p>Eklenti kurulup bağlanınca yukarıdaki listeye geçer.</p></div>
            <div class="anz-box"><table class="anz-stk"><tbody>
                @foreach ($missing as $row)
                    <tr wire:key="missing-{{ $row['id'] }}"><td class="anz-k"><a href="{{ route('operator.website', ['assetId' => $row['id']]) }}" wire:navigate class="hover:underline">{{ $row['name'] }}</a><small>{{ $row['brand'] }}</small></td></tr>
                @endforeach
            </tbody></table></div>
        </section>
    @endif
</div>
