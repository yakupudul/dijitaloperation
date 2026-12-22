@php
    // Panel concept (2026-10-20): the brand page answers "how is this brand doing and what does it need from me".
    // Head = the brand's own logo, its name and one gray line; the tabs underline; each tab is sections of white cards.
    // Canlı panel (2026-10-20): the period and the settings sections are pill tabs (seg), the active one near-black.
    $segment = fn (bool $active): string => $active ? 'seg seg-active h-8! px-3!' : 'seg h-8! px-3!';
    $segmentGroup = 'inline-flex flex-wrap items-center gap-1.5';
    $headLine = collect([
        $sectors !== [] ? e(implode(', ', $sectors)) : null,
        $areas !== [] ? e(implode(', ', array_slice($areas, 0, 3))).(count($areas) > 3 ? ' +'.(count($areas) - 3) : '') : null,
    ])->filter()->implode(', ');
@endphp
<div class="space-y-8 text-sm dark:text-gray-200" data-brand-screen>
    @include('livewire.demo.partials.flash')

    <header class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-4">
            <div class="flex min-w-0 flex-1 items-center gap-3.5">
                <a href="{{ route('operator.brands') }}" wire:navigate class="-ml-1 hidden shrink-0 rounded-md p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-900 sm:block dark:hover:bg-white/5 dark:hover:text-white" aria-label="Markalar" title="Markalar"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12.5 15 7.5 10l5-5" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
                <x-ta.brand-avatar :name="$brandModel->name" :logo="$brandModel->logo_url" size="lg" class="h-12! w-12! rounded-xl! text-base!" />
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h1 class="page-title min-w-0 break-words">{{ $brandModel->name }}</h1>
                        @if ($operational)
                            <x-ta.pill tone="ok" data-brand-state="active">Aktif</x-ta.pill>
                        @else
                            <x-ta.pill tone="info" data-brand-state="passive" title="{{ \App\Support\ServiceScope::NOT_SERVED }}">{{ $brandModel->customer?->status === \App\Enums\CustomerStatus::Archived ? 'Ayrıldı' : 'Pasif' }}</x-ta.pill>
                        @endif
                    </div>
                    <p class="page-sub flex flex-wrap items-baseline gap-x-3 gap-y-0.5 break-words">
                        @if ($headLine !== '')<span class="min-w-0">{!! $headLine !!}</span>@endif
                        @foreach ($websites as $website)
                            <a href="{{ route('operator.website', ['assetId' => $website->id]) }}" wire:navigate data-open-website="{{ $website->id }}" title="Siteyi aç" class="link-neutral min-w-0 break-all">{{ $website->domain ?: $website->name }}</a>
                        @endforeach
                    </p>
                    @if ($operational)
                        {{-- Ticari şerit (Aşama 3): the agreement, this month's payment, the last report and contact; edited on Satış. --}}
                        <div class="mt-1.5"><livewire:operator.portfolio.brand-commercial-strip :brand-id="$brandModel->id" :key="'brand-commercial-'.$brandModel->id" lazy /></div>
                    @endif
                </div>
            </div>
            <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:shrink-0">
                <x-operator.shortcuts :groups="$shortcuts" />
                @if ($tab === 'ozet')
                    <x-operator.date-range-picker :range="$range" :last-day="$lastDay" class="w-full sm:w-auto" data-period-selector />
                @endif
                @if ($tab === 'varliklar')
                    <a href="{{ route('operator.asset.create', ['brandId' => $brandModel->id]) }}" wire:navigate class="btn">Varlık ekle</a>
                @endif
                @if ($tab === 'ayarlar')
                    <a href="{{ route('operator.brand.edit', ['brandId' => $brandModel->id]) }}" wire:navigate class="btn">Düzenle</a>
                @endif
                {{-- The page's one main action while the brand is not set up; elsewhere (and once set up) a bordered button. --}}
                <x-ta.button size="sm" :variant="! $checklist['complete'] && $tab === 'ozet' ? 'primary' : 'outline'" :href="route('operator.brand.setup', ['brand' => $brandModel->id])" wire:navigate data-auto-setup>Otomatik kur</x-ta.button>
            </div>
        </div>

        {{-- Admin audit 2026-11-07 (T1): one flat row, every view one click away (Genel · Varlıklar · Hizmetler · Strateji · Epikriz · Ayarlar). --}}
        <nav class="no-scrollbar -mb-px flex gap-1 overflow-x-auto border-b border-gray-200 dark:border-gray-800" role="tablist" aria-label="Marka sayfası" data-brand-tabs>
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" wire:click="setTab('{{ $key }}')" data-tab="{{ $key }}" @if ($key === 'ayarlar') data-brand-settings-link @endif aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @if ($tab === $key) aria-current="page" @endif @class(['tab', 'tab-active' => $tab === $key])>{{ $label }}@if (($tabCounts[$key] ?? 0) > 0)<span class="menu-count ml-1.5 inline-grid align-middle" data-tab-count="{{ $key }}">{{ $tabCounts[$key] }}</span>@endif</button>
            @endforeach
        </nav>
    </header>

    @if ($tab === 'ozet')
        @include('livewire.operator.portfolio.partials.brand-overview')
    @elseif ($channelComponent !== null)
        @include('livewire.operator.portfolio.partials.brand-workspace')
    @elseif (isset(\App\Livewire\Operator\Portfolio\BrandShow::PANEL_TABS[$tab]))
        <livewire:operator.portfolio.brand-panel-tab :brand-id="(int) $brandModel->id" :view="$tab" :key="'brand-panel-'.$brandModel->id.'-'.$tab" />
    @elseif ($tab === 'analiz')
        <livewire:operator.workspace.brand-analytics-tab :brand-id="(int) $brandModel->id" :key="'brand-analytics-'.$brandModel->id" />
    @elseif ($tab === 'karne')
        <livewire:operator.workspace.brand-scorecard-tab :brand-id="(int) $brandModel->id" :key="'brand-scorecard-'.$brandModel->id" />
    @elseif ($tab === 'strateji')
        <livewire:operator.portfolio.brand-strategies-tab :brand-id="(int) $brandModel->id" :key="'brand-strategies-'.$brandModel->id" />
    @elseif ($tab === 'dosya')
        {{-- Epikriz: the record every AI step reads (layers, questions), then what the AI knows (Marka bilgi kartı), whether the brand looks the same everywhere (Kimlik tutarlılığı), then the file itself. --}}
        <div class="space-y-10" data-brand-file-tab>
            <livewire:operator.portfolio.brand-epicrisis-tab lazy :brand-id="(int) $brandModel->id" :key="'brand-epicrisis-'.$brandModel->id" />
            <livewire:operator.portfolio.brand-direction-card lazy :brand-id="(int) $brandModel->id" :key="'brand-direction-'.$brandModel->id" />
            <livewire:operator.portfolio.brand-facts-card lazy :brand-id="(int) $brandModel->id" :key="'brand-facts-'.$brandModel->id" />
            <livewire:operator.portfolio.brand-identity-card lazy :brand-id="(int) $brandModel->id" :key="'brand-identity-'.$brandModel->id" />
            <livewire:operator.workspace.brand-dossier-tab :brand-id="(int) $brandModel->id" :key="'brand-dossier-'.$brandModel->id" />
        </div>
    @elseif ($tab === 'varliklar')
        @include('livewire.operator.portfolio.partials.brand-assets')
    @else
        {{-- ============================================================ MARKA AYARLARI (one page, Aşama 6) --}}
        <div class="space-y-10" data-brand-settings>
            @include('livewire.operator.portfolio.partials.brand-info')

            <livewire:operator.portfolio.brand-agreement-card :brand-id="$brandModel->id" :key="'brand-agreement-'.$brandModel->id" />

            <section id="dosyalar" data-brand-files>
                <div class="section-head">
                    <h2 class="section-title" title="Sözleşme, teklif, logo, marka kılavuzu gibi bu markaya ait dosyalar.">Dosyalar <span class="section-count">{{ count($brandFiles) }}</span></h2>
                    <a href="{{ route('operator.files', ['scope' => 'brand', 'brand' => $brandModel->id]) }}" wire:navigate class="btn ml-auto">Dosya yükle</a>
                </div>
                <ul class="card">
                    @forelse ($brandFiles as $file)
                        <li wire:key="brand-file-{{ $file->id }}" class="card-row">
                            <span class="row-icon" aria-hidden="true"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/></svg></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-gray-900 dark:text-white">{{ $file->original_name }}</p>
                                <p class="mt-0.5 truncate text-[13px] text-gray-500">{{ $file->created_at?->format('d.m.Y') }}, {{ number_format(((int) $file->size) / 1024, 0, ',', '.') }} KB @if ($file->description), {{ $file->description }}@endif</p>
                            </div>
                            <a href="{{ route('operator.files.download', $file) }}" class="btn-quiet">İndir</a>
                        </li>
                    @empty
                        <li class="px-4 py-3.5 text-[13px] text-gray-500">Bu markaya bağlı dosya yok.</li>
                    @endforelse
                </ul>
            </section>

            {{-- Markayı durdur: the customer goes passive (service runs per customer); accounts stay bound. --}}
            @if (! $leave['left'])
            <section data-brand-stop>
                <div class="section-head"><h2 class="section-title">{{ $stop['running'] ? 'Markayı durdur' : 'Marka durduruldu' }}</h2></div>
                <div class="card flex flex-wrap items-center gap-4 p-5">
                    <div class="min-w-0 flex-1">
                        @if ($stop['running'])
                            <p class="text-sm text-gray-900 dark:text-white">Durdurunca bu markada otomatik iş, veri çekme, AI ve siteye gönderim durur. Hesaplar bağlı kalır; istediğin an yeniden başlatırsın.</p>
                        @else
                            <p class="text-sm text-gray-900 dark:text-white">Bu markada otomatik iş, veri çekme, AI ve gönderim durdu. Yeniden başlatınca kaldığı yerden sürer.</p>
                        @endif
                        @if ($stop['siblings'] !== [])
                            <p class="mt-1 text-[13px] text-gray-500" data-brand-stop-siblings>Aynı müşterinin markaları da birlikte {{ $stop['running'] ? 'durur' : 'başlar' }}: {{ implode(', ', $stop['siblings']) }}.</p>
                        @endif
                    </div>
                    @if ($stop['can'])
                        @if ($stop['running'])
                            <button type="button" wire:click="toggleService" wire:confirm="{{ $brandModel->name }}{{ $stop['siblings'] !== [] ? ' ve aynı müşterinin '.count($stop['siblings']).' markası' : '' }} durdurulsun mu? Otomatik işler ve veri çekme durur." class="btn" data-brand-stop-button>Markayı durdur</button>
                        @else
                            <button type="button" wire:click="toggleService" class="btn-dark" data-brand-start-button>Yeniden başlat</button>
                        @endif
                    @endif
                </div>
            </section>
            @endif

            {{-- Müşteri ayrıldı (Bağlantı Düzeni 4.4): one step; work stops, agreements end, the accesses to give back are listed. --}}
            <section data-brand-leave>
                <div class="section-head"><h2 class="section-title">{{ $leave['left'] ? 'Müşteri ayrıldı' : 'Müşteri ayrılıyorsa' }}</h2></div>
                <div class="card">
                    <div class="flex flex-wrap items-center gap-4 p-5">
                        <div class="min-w-0 flex-1">
                            @if ($leave['left'])
                                <p class="text-sm text-gray-900 dark:text-white">Bu müşteri için otomatik iş, veri çekme, AI ve gönderim çalışmıyor; anlaşması kapandı. Veriler ve geçmiş duruyor.</p>
                            @else
                                <p class="text-sm text-gray-900 dark:text-white">Tek adımda: otomatik işler durur, {{ $leave['agreements'] > 0 ? $leave['agreements'].' anlaşma bugün biter' : 'açık anlaşma yok' }}, bırakılacak erişimler listelenir. Hiçbir veri silinmez.</p>
                            @endif
                            @if (count($leave['brands']) > 1)
                                <p class="mt-1 text-[13px] text-gray-500">Müşterinin markaları birlikte: {{ implode(', ', $leave['brands']) }}.</p>
                            @endif
                        </div>
                        @if ($stop['can'])
                            @if ($leave['left'])
                                <button type="button" wire:click="customerBack" class="btn" data-brand-back-button>Geri al</button>
                            @else
                                <button type="button" wire:click="customerLeft" wire:confirm="{{ $brandModel->customer?->name }} ayrıldı olarak işaretlensin mi? Otomatik işler durur, anlaşma bugün biter. Veriler silinmez." class="btn" data-brand-leave-button>Müşteri ayrıldı</button>
                            @endif
                        @endif
                    </div>
                    @if ($leave['left'] && $leave['release'] !== [])
                        <div class="border-t border-gray-100 px-5 py-3 text-[13px] font-medium text-gray-900 dark:border-white/10 dark:text-white">Bırakılacak erişimler</div>
                        <ul class="divide-y divide-gray-100 dark:divide-white/10" data-brand-release>
                            @foreach ($leave['release'] as $r)
                                <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm text-gray-900 dark:text-white">{{ $r['name'] }}@if (count($leave['brands']) > 1) <span class="text-gray-500">({{ $r['brand'] }})</span>@endif</p>
                                        <p class="text-[13px] text-gray-500">{{ $r['how'] }}</p>
                                    </div>
                                    @if ($r['where'])
                                        <a href="{{ $r['where'] }}" target="_blank" rel="noopener" class="link-neutral text-[13px]">Aç</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        </div>
    @endif
</div>
