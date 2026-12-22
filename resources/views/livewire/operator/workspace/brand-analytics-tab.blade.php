<div data-brand-analytics>
    <div class="anz">
        @if ($sites->count() > 1)
            <div class="anz-pills" role="group" aria-label="Site">
                @foreach ($sites as $row)
                    <button type="button" wire:click="show({{ $row->id }})" aria-pressed="{{ $current?->id === $row->id ? 'true' : 'false' }}" data-analytics-site="{{ $row->id }}">{{ $row->domain ?: $row->name }}</button>
                @endforeach
            </div>
        @endif

        @if ($current === null)
            <p class="anz-empty">Markanın web sitesi yok.</p>
        @elseif (! $connection['paired'])
            <p class="anz-empty">{{ $current->domain ?: $current->name }} sitesinde MoxDOP eklentisi kurulu değil. Eklenti kurulunca ölçüm başlar.</p>
        @elseif (version_compare($connection['version'] ?: '0', $minimum, '<'))
            <div class="anz-filt mb-6"><span>Sitedeki eklenti {{ $connection['version'] }}. Ölçüm {{ $minimum }} sürümüyle başlar.</span>@if ($isAdmin)<a href="{{ route('operator.settings.site-plugin') }}" wire:navigate class="anz-link">Site eklentisini aç</a>@endif</div>
        @elseif (! $measured && $isAdmin)
            <div class="anz-filt mb-6"><span>Bu sitede ölçüm kapalı.</span><a href="{{ route('operator.settings.site-plugin') }}" wire:navigate class="anz-link">Site eklentisini aç</a></div>
        @endif
    </div>

    @if ($current !== null && $connection['paired'])
        <div wire:key="analiz-{{ $current->id }}" wire:ignore x-data x-init="$nextTick(() => $dispatch('analiz:open'))">
            <div class="anz" data-analiz="{{ route('operator.brand.analytics', ['brand' => $brand->id, 'site' => $current->id]) }}?donem="></div>
        </div>
    @endif

    <livewire:operator.workspace.ad-clicks-section :brand-id="$brand->id" :key="'ad-clicks-'.$brand->id" />
</div>
