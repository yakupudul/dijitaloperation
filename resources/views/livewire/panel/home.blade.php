@php
    use App\Panel\Support\PhoneKey;
    $tz = 'Europe/Istanbul';
    $day = function ($at) use ($tz) {
        $at = $at->timezone($tz);
        $today = now($tz)->startOfDay();

        return match ((int) $today->diffInDays($at->copy()->startOfDay(), false)) {
            0 => 'Bugün '.$at->format('H:i'),
            1 => 'Yarın '.$at->format('H:i'),
            -1 => 'Dün '.$at->format('H:i'),
            default => $at->translatedFormat('j F, H:i'),
        };
    };
@endphp
<div class="space-y-8">
    {{-- Phones only, and only in the browser: once the panel sits on the home screen (or the user closes the card) it is gone. --}}
    <div x-data="{
            show: false, offer: null, ios: false,
            init() {
                const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
                let closed = false;
                try { closed = localStorage.getItem('panel-install-closed') === '1'; } catch (_) {}
                if (standalone || closed || window.innerWidth >= 1024) return;
                this.ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
                this.offer = window.__panelInstall || null;
                window.addEventListener('panel-installable', () => { this.offer = window.__panelInstall; this.show = true; });
                this.show = this.ios || this.offer !== null;
            },
            async install() { if (! this.offer) return; this.offer.prompt(); await this.offer.userChoice; this.offer = null; this.show = false; },
            close() { this.show = false; try { localStorage.setItem('panel-install-closed', '1'); } catch (_) {} },
        }" x-show="show" x-cloak class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-line px-4 py-3 text-sm text-gray-800 lg:hidden" data-panel-install>
        <span class="min-w-0 flex-1 basis-56">
            <span class="block font-medium text-gray-900">Paneli telefonunuzun ana ekranına ekleyin</span>
            <span class="block text-[13px] text-gray-500" x-show="! ios">Uygulama gibi tek dokunuşla açılır.</span>
            <span class="block text-[13px] text-gray-500" x-show="ios">Safari'de alttaki Paylaş düğmesine, sonra “Ana Ekrana Ekle”ye dokunun.</span>
        </span>
        <button type="button" class="btn-primary" x-show="offer" @click="install()">Ekle</button>
        <button type="button" class="btn" @click="close()">Kapat</button>
    </div>
    <section class="metric-strip grid-cols-2 lg:grid-cols-4" data-panel-numbers>
        @foreach ($numbers as [$label, $value, $stage])
            <a @if ($canOpenLeads) href="{{ route('panel.leads', array_filter(['asama' => $stage])) }}" wire:navigate @endif class="block bg-white px-5 py-4 hover:bg-gray-50">
                <span class="block text-[13px] text-gray-500">{{ $label }}</span>
                <span class="mt-1.5 block text-[30px] leading-none font-semibold tracking-[-0.03em] tabular-nums text-gray-900">{{ $value }}</span>
            </a>
        @endforeach
    </section>

    @if ($firstSteps !== [])
        <section data-panel-first-steps>
            <div class="section-head">
                <h2 class="section-title">Başlarken</h2>
                <span class="section-count">{{ collect($firstSteps)->where('done', true)->count() }} / {{ count($firstSteps) }}</span>
            </div>
            <div class="card">
                @foreach ($firstSteps as $step)
                    <div class="card-row flex-wrap" wire:key="step-{{ $loop->index }}">
                        <span @class(['flex size-6 shrink-0 items-center justify-center rounded-full text-[13px] font-semibold', 'bg-primary text-white' => $step['done'], 'border border-line text-gray-500' => ! $step['done']]) aria-hidden="true">
                            @if ($step['done'])
                                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="size-3.5"><path d="m5 10.5 3.2 3.2L15 7"/></svg>
                            @else
                                {{ $loop->iteration }}
                            @endif
                        </span>
                        <span class="min-w-0 flex-1 basis-56">
                            <span @class(['block text-sm font-medium', 'text-gray-500 line-through' => $step['done'], 'text-gray-900' => ! $step['done']])>{{ $step['title'] }}</span>
                            @unless ($step['done'])<span class="block text-[13px] text-gray-500">{{ $step['hint'] }}</span>@endunless
                        </span>
                        @unless ($step['done'])<a href="{{ $step['url'] }}" wire:navigate class="btn shrink-0">{{ $step['action'] }}</a>@endunless
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section data-panel-today>
        <div class="section-head">
            <h2 class="section-title">Bugün sizi bekleyenler</h2>
            <span class="section-count">{{ array_sum(array_column($today, 'count')) }}</span>
        </div>
        <div class="card">
            @forelse ($today as $row)
                <a href="{{ $row['url'] }}" @if (! str_starts_with($row['url'], '#')) wire:navigate @endif class="card-row hover:bg-soft" wire:key="today-{{ $loop->index }}">
                    <span class="w-9 shrink-0 text-[17px] font-semibold tabular-nums text-gray-900">{{ $row['count'] }}</span>
                    <span class="min-w-0 flex-1 text-sm text-gray-800">{{ $row['label'] }}</span>
                    <span class="shrink-0 text-[13px] font-medium text-primary">Aç</span>
                </a>
            @empty
                <x-ta.empty-state size="sm" title="Bugün bekleyen iş yok." message="Yeni bir aday ya da mesaj gelince burada görünür." />
            @endforelse
        </div>
    </section>

    @if ($stale > 0)
        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-gray-200 px-4 py-3 text-sm text-gray-800" data-panel-stale>
            <span class="min-w-0 flex-1">{{ $stale }} aday {{ \App\Panel\Services\PanelWatch::STALE_DAYS }} gündür aranmadı, not da yazılmadı.</span>
            @if ($canOpenLeads)<a href="{{ route('panel.leads', ['durgun' => 1]) }}" wire:navigate class="-my-2 py-2 font-medium text-gray-900 underline">Listeyi aç</a>@endif
        </p>
    @endif

    @if ($winback > 0)
        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-gray-200 px-4 py-3 text-sm text-gray-800" data-panel-winback>
            <span class="min-w-0 flex-1">{{ $winback }} aday fiyat ya da ulaşılamama nedeniyle kapanmıştı, üzerinden {{ \App\Panel\Services\PanelWatch::WINBACK_DAYS }} gün geçti. Bir kez daha aramaya değer.</span>
            @if ($canOpenLeads)<a href="{{ route('panel.leads', ['geri' => 1]) }}" wire:navigate class="-my-2 py-2 font-medium text-gray-900 underline">Listeyi aç</a>@endif
        </p>
    @endif

    @if ($unasked > 0)
        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-gray-200 px-4 py-3 text-sm text-gray-800" data-panel-unasked>
            <span class="min-w-0 flex-1">{{ $unasked }} müşterinizden henüz Google yorumu istenmedi. Sayfasını açıp “Yorum iste” ile hazır mesajı WhatsApp'tan gönderebilirsiniz.</span>
            @if ($canOpenLeads)<a href="{{ route('panel.leads', ['yorum' => 1]) }}" wire:navigate class="-my-2 py-2 font-medium text-gray-900 underline">Listeyi aç</a>@endif
        </p>
    @endif

    <div class="grid gap-10 xl:grid-cols-2">
        <section id="hatirlatmalar" class="scroll-mt-20" data-panel-reminders>
            <div class="section-head">
                <h2 class="section-title">Hatırlatmalar</h2>
                <span class="section-count">{{ $reminders->count() }}</span>
                @if ($later > 0)<span class="ml-auto text-[13px] text-gray-500">Sonraki günlerde {{ $later }} hatırlatma daha var</span>@endif
            </div>
            <div class="card">
                @forelse ($reminders as $reminder)
                    @php($late = $reminder->due_at->lt(now($tz)->startOfDay()))
                    <div class="card-row" wire:key="reminder-{{ $reminder->id }}">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('panel.person', ['person' => $reminder->person_id, 'sekme' => 'reminders']) }}" wire:navigate class="block truncate text-sm font-medium text-gray-900 hover:underline">{{ $reminder->title }}</a>
                            <p class="truncate text-[13px] text-gray-500">
                                {{ $reminder->person?->name }}, <span @class(['text-error-700' => $late])>{{ $late ? $reminder->due_at->timezone($tz)->translatedFormat('j F').' gününden kaldı' : $reminder->due_at->timezone($tz)->format('H:i') }}</span>@if ($reminder->user && $reminder->panel_user_id !== auth('client')->id()), {{ $reminder->user->name }}@endif
                            </p>
                        </div>
                        @if ($canClose)
                            <button type="button" wire:click="done({{ $reminder->id }})" class="btn">Yapıldı</button>
                        @endif
                    </div>
                @empty
                    <x-ta.empty-state size="sm" title="Bugün için hatırlatma yok." message="Bir adayın sayfasından “Hatırlatma kur” ile ekleyebilirsiniz." />
                @endforelse
            </div>
        </section>

        <section id="aranacaklar" class="scroll-mt-20" data-panel-waiting>
            <div class="section-head">
                <h2 class="section-title">Aranmayı bekleyenler</h2>
                @if ($canOpenLeads && $waiting->isNotEmpty())<a href="{{ route('panel.leads', ['asama' => 'new']) }}" wire:navigate class="link-neutral ml-auto text-[13px]">Hepsini gör</a>@endif
            </div>
            <div class="card">
                @forelse ($waiting as $person)
                    <div class="card-row gap-3" wire:key="waiting-{{ $person->id }}">
                        <a href="{{ route('panel.person', $person->id) }}" wire:navigate class="flex min-w-0 flex-1 items-center gap-3 hover:opacity-80">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-gray-900">{{ $person->name }}</span>
                                <span class="block truncate text-[13px] text-gray-500">{{ collect([\App\Panel\Support\PanelSources::label($person->source), $person->interest])->filter()->implode(', ') }}</span>
                            </span>
                            <span class="shrink-0 text-right text-[13px] tabular-nums text-gray-500">
                                <span class="block text-gray-900">{{ $showPhone ? $person->phone : PhoneKey::mask($person->phone) }}</span>
                                {{ $person->created_at->timezone($tz)->diffForHumans() }}
                            </span>
                        </a>
                        @if ($showPhone && $person->phone)
                            <a href="tel:{{ $person->phone }}" x-data @click="$wire.contacted({{ $person->id }}, 'call')" class="btn-primary h-9! shrink-0 px-4!" aria-label="{{ $person->name }} adlı adayı ara" data-panel-call>Ara</a>
                        @endif
                    </div>
                @empty
                    <x-ta.empty-state size="sm" title="Aranmayı bekleyen yok." />
                @endforelse
            </div>
        </section>
    </div>

    @if ($pending->isNotEmpty())
        <section id="randevusu-gecenler" class="scroll-mt-20" data-panel-pending>
            <div class="section-head">
                <h2 class="section-title">Randevusu geçenler</h2>
                <span class="section-count">{{ $pending->count() }}</span>
                <span class="ml-auto hidden text-[13px] text-gray-500 sm:block">Geldi mi, gelmedi mi? Tek dokunuşla işleyin.</span>
            </div>
            <div class="card">
                @foreach ($pending as $person)
                    <div class="card-row flex-wrap" wire:key="pending-{{ $person->id }}">
                        <a href="{{ route('panel.person', $person->id) }}" wire:navigate class="min-w-0 flex-1 basis-48">
                            <span class="block truncate text-sm font-medium text-gray-900 hover:underline">{{ $person->name }}</span>
                            <span class="block truncate text-[13px] text-gray-500">{{ collect([$day($person->appointment_at), $person->interest])->filter()->implode(', ') }}</span>
                        </a>
                        @if ($canStage)
                            <span class="flex shrink-0 gap-2">
                                <button type="button" wire:click="came({{ $person->id }})" class="btn-primary">Geldi</button>
                                <button type="button" wire:click="missed({{ $person->id }})" class="btn">Gelmedi</button>
                            </span>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if ($appointments->isNotEmpty())
        @php($tomorrow = $appointments->filter(fn ($person) => $person->appointment_at->timezone($tz)->isSameDay(now($tz)->addDay()))->count())
        <section id="randevular" class="scroll-mt-20" data-panel-appointments>
            <div class="section-head">
                <h2 class="section-title">Yaklaşan randevular</h2>
                @if ($tomorrow > 0)<span class="ml-auto text-[13px] text-gray-500">Yarın {{ $tomorrow }} randevu var</span>@endif
            </div>
            <div class="card">
                @foreach ($appointments as $person)
                    <div class="card-row gap-3" wire:key="appointment-{{ $person->id }}">
                        <a href="{{ route('panel.person', $person->id) }}" wire:navigate class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 hover:opacity-80">
                            <span class="w-28 shrink-0 text-sm tabular-nums text-gray-900 sm:w-36">{{ $day($person->appointment_at) }}</span>
                            <span class="min-w-0 flex-1 truncate text-sm font-medium text-gray-900">{{ $person->name }}</span>
                            <span class="hidden truncate text-[13px] text-gray-500 sm:block">{{ $person->interest }}</span>
                        </a>
                        @isset($nudges[$person->id])
                            <a href="{{ $nudges[$person->id]['url'] }}" target="_blank" rel="noopener" x-data @click="$wire.contacted({{ $person->id }}, 'remind')" class="btn h-9! shrink-0 px-3!" aria-label="{{ $person->name }} adlı kişiye randevusunu hatırlat" data-panel-nudge>{{ $nudges[$person->id]['sent'] ? 'Hatırlatıldı' : 'Hatırlat' }}</a>
                        @endisset
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
