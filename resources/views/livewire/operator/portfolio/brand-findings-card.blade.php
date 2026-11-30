@php
    use App\Models\BrandFinding;

    $live = $page['live'];
    $waiting = $live->where('status', 'waiting')->count();
    $inHand = $live->where('status', 'requested')->count();
    $short = \Illuminate\Support\Str::of($brand->name)->replaceMatches('/^(Özel|Dr\.?|Dt\.?|Op\.?|Uzm\.?)\s+/u', '')->explode(' ')->first();
    // Turkish locative by the last vowel and last letter: Panorama'da, Demiderm'de, Dentocare'de, Moximu'da, Avrupadent'te.
    preg_match_all('/[aıouAIOUeiöüEİÖÜ]/u', (string) $short, $vowels);
    $lastVowel = (string) (end($vowels[0]) ?: 'e');
    $in = (preg_match('/[çfhkpsştÇFHKPSŞT]$/u', (string) $short) === 1 ? 't' : 'd').(preg_match('/[aıouAIOU]/u', $lastVowel) === 1 ? 'a' : 'e');
    $day = fn ($at): string => $at ? $at->timezone('Europe/Istanbul')->locale('tr')->isoFormat('D MMMM') : '';
    $languageNames = ['tr' => 'Türkçe', 'en' => 'İngilizce', 'de' => 'Almanca', 'ar' => 'Arapça', 'ru' => 'Rusça', 'fr' => 'Fransızca'];
@endphp
{{-- Bulgular (Marka Düzeni 2.1 / 2.2): the approved brand page prototype. Nothing is drawn until the brand has had its first look. --}}
<div data-brand-findings>
    {{-- İlk 30 gün: the setup of a new customer as one dated list, read from what is recorded. Leaves the page by itself. --}}
    @if (($first ?? null) !== null)
        <section class="mb-10" id="ilk-30-gun" data-first-month>
            <div class="section-head">
                <h3 class="section-title">İlk 30 gün <span class="ml-1 font-normal tabular-nums text-gray-400">{{ $first['done'] }}/{{ $first['total'] }}</span></h3>
                <span class="text-[13px] text-gray-500">{{ $first['day'] }}. gün{{ $first['late'] > 0 ? ', '.$first['late'].' adım gecikti' : '' }}</span>
            </div>
            <div class="card divide-y divide-gray-200 dark:divide-gray-800">
                @foreach ($first['steps'] as $step)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3" data-first-step="{{ $step['key'] }}" data-done="{{ $step['done'] ? '1' : '0' }}">
                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border {{ $step['done'] ? 'border-primary bg-primary text-white' : 'border-gray-300 dark:border-gray-600' }}" aria-hidden="true">
                            @if ($step['done'])<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" class="h-3 w-3"><path d="M5 10.5l3.2 3.2L15 7" stroke-linecap="round" stroke-linejoin="round"/></svg>@endif
                        </span>
                        <span class="min-w-0 flex-1 text-sm {{ $step['done'] ? 'text-gray-500' : 'font-medium text-gray-900 dark:text-white' }}">{{ $step['label'] }}
                            @if ($step['note'] !== '')<span class="block text-[13px] font-normal text-gray-500">{{ $step['note'] }}</span>@endif
                        </span>
                        @unless ($step['done'])
                            <span class="chip {{ $step['owner'] === 'operator' ? 'chip-accent' : 'chip-flat' }}">{{ $step['owner_label'] }}</span>
                            <span class="w-24 text-right text-[13px] tabular-nums {{ $step['late'] ? 'font-medium text-red-700 dark:text-red-400' : 'text-gray-500' }}">{{ $step['due']->locale('tr')->isoFormat('D MMMM') }}{{ $step['late'] ? ', gecikti' : '' }}</span>
                        @endunless
                    </div>
                @endforeach
            </div>
        </section>
    @endif
    {{-- Yorum sesi: what the reviews talked about in the last three full months. Shown only when a low-star topic exists. --}}
    @if (($voice ?? null) !== null && collect($voice['topics'])->contains(fn ($t) => array_sum($t['low']) > 0))
        <section class="mb-10" data-review-voice>
            <div class="section-head">
                <h3 class="section-title">Yorumlarda konular</h3>
                <span class="text-[13px] text-gray-500">son üç ay, {{ $voice['reviews'] }} yorum</span>
            </div>
            @foreach ($voice['warnings'] as $warning)
                <p class="mb-3 border-l-4 border-l-red-600 pl-3 text-sm text-gray-900 dark:text-white" data-review-voice-warning>{{ $warning }}</p>
            @endforeach
            <div class="card overflow-x-auto">
                <table class="data-table w-full">
                    <thead><tr><th class="text-left">Konu</th>@foreach ($voice['months'] as $m)<th class="text-right">{{ \Carbon\CarbonImmutable::parse($m.'-01')->locale('tr')->isoFormat('MMMM') }}</th>@endforeach<th class="text-right">Diğer yorumlarda</th></tr></thead>
                    <tbody>
                        @foreach ($voice['topics'] as $t)
                            <tr>
                                <td class="{{ $t['rising'] ? 'font-medium text-gray-900 dark:text-white' : '' }}">{{ $t['topic'] }}</td>
                                @foreach ($t['low'] as $n)<td class="text-right tabular-nums {{ $n > 0 ? 'text-gray-900 dark:text-white' : 'text-gray-400' }}">{{ $n }}</td>@endforeach
                                <td class="text-right tabular-nums text-gray-500">{{ array_sum($t['rest']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-[13px] text-gray-500">Ay sütunları üç yıldız ve altındaki yorumları sayar.</p>
        </section>
    @endif

    {{-- Aylık oturum (Marka Düzeni 2.6): one summary, at most five jobs, one approval; then the customer's one page. --}}
    @if ($session !== null)
        @php($jobs = collect((array) $session->jobs))
        <section class="mb-10" data-brand-session="{{ $session->status }}">
            <div class="section-head">
                <h3 class="section-title">{{ $session->monthLabel() }} {{ $session->auto ? 'rapor taslağı' : 'oturumu' }}</h3>
                @if ($session->isApproved())<span class="chip chip-flat">Onaylandı · {{ $day($session->approved_at) }}</span>@else<span class="chip chip-down">Tek onayını bekliyor</span>@endif
            </div>
            <div class="card">
                <p class="whitespace-pre-line px-4 py-4 text-sm leading-relaxed text-gray-700 dark:text-gray-300" data-brand-session-summary>{{ $session->summary }}</p>
                @if ($jobs->isNotEmpty())
                    <ol class="divide-y divide-gray-100 border-t border-gray-200 dark:divide-gray-800 dark:border-gray-800">
                        @foreach ($jobs as $i => $job)
                            <li class="flex flex-col gap-x-4 gap-y-1 px-4 py-3 sm:flex-row sm:items-center" x-data="{ open: false }">
                                <button type="button" x-on:click="open = !open" class="min-w-0 flex-1 text-left">
                                    <span class="block text-[12px] text-gray-500">{{ $job['area'] ?? 'Diğer' }}</span>
                                    <span class="block text-[15px] font-semibold text-gray-900 dark:text-white">{{ $job['title'] }}</span>
                                    <span class="mt-0.5 block text-[13px] text-gray-500">{{ $job['evidence'] ?? '' }}</span>
                                    <span x-show="open" x-cloak class="mt-2 block whitespace-pre-line text-[13px] leading-relaxed text-gray-600 dark:text-gray-300">{{ ($job['plan'] ?? '') ?: 'Plan yazılmadı.' }}@if (filled($job['needs'] ?? null))

Senden: {{ $job['needs'] }}@endif</span>
                                </button>
                                <span class="chip chip-flat shrink-0 self-start sm:self-center">{{ \App\Models\BrandFinding::APPROVALS[$job['approval'] ?? 'none'] ?? '' }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-gray-200 px-4 py-3 dark:border-gray-800" x-data="{ copied: false }">
                    @if (! $session->isApproved())
                        <button type="button" wire:click="approveSession({{ $session->id }})" wire:loading.attr="disabled" class="btn-dark" data-brand-session-approve>{{ $jobs->isNotEmpty() ? $jobs->count().' işi onayla' : 'Oturumu onayla' }}</button>
                        <a href="{{ route('brand-report', ['token' => $session->token]) }}" target="_blank" rel="noopener" class="btn-quiet">Müşteri raporuna bak</a>
                        <p class="basis-full text-[13px] text-gray-500">Onaylayınca işler Claude'a gider; yayın ve yönlendirme isteyen iş yine sana sorulur. Rapor müşteriye kendiliğinden gitmez.</p>
                    @else
                        <a href="{{ route('brand-report', ['token' => $session->token]) }}" target="_blank" rel="noopener" class="btn" data-brand-session-report>Müşteri raporunu aç</a>
                        @if ($quarterReady ?? false)<a href="{{ route('brand-report.quarter', ['token' => $session->token]) }}" target="_blank" rel="noopener" class="btn-quiet" data-brand-session-quarter>Son 3 ay sayfası</a>@endif
                        <button type="button" class="btn-quiet" x-on:click="navigator.clipboard.writeText(@js(route('brand-report', ['token' => $session->token]))).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"><span x-show="!copied">Bağlantıyı kopyala</span><span x-show="copied" x-cloak>Kopyalandı</span></button>
                        @if ($reportSent)
                            <span class="text-[13px] text-gray-500">Müşteriye gönderildi · {{ $day($reportSent) }}</span>
                            <button type="button" wire:click="reportSent({{ $session->id }}, false)" class="text-[12px] text-gray-400 underline decoration-gray-300 underline-offset-2 hover:text-gray-700">geri al</button>
                            @if ($referralAsk)
                                {{-- Referans isteme anı (Satış Düzeni 4.5): the first report has gone; the ready text, sent by the operator himself. --}}
                                @php($ask = "Merhaba, bu ayın raporunu ilettim. Sonuçlardan memnunsanız bir ricam olacak: çevrenizde aynı desteğe ihtiyacı olan bir meslektaşınız varsa beni önerebilir misiniz? Sizin önerinizle başlayan her yeni çalışma için bir aylık hizmetiniz bizden.")
                                <div class="basis-full rounded-lg bg-gray-50 px-3 py-3 dark:bg-white/[0.03]" x-data="{ asked: false }" data-brand-referral-ask>
                                    <p class="text-[13px] font-medium text-gray-900 dark:text-white">Referans istemek için iyi an</p>
                                    <p class="mt-1 text-[13px] leading-relaxed text-gray-600 dark:text-gray-300">{{ $ask }}</p>
                                    <button type="button" class="btn mt-2 h-8" x-on:click="navigator.clipboard.writeText(@js($ask)).then(() => { asked = true; setTimeout(() => asked = false, 2000) })"><span x-show="!asked">Metni kopyala</span><span x-show="asked" x-cloak>Kopyalandı</span></button>
                                    <span class="ml-2 text-[12px] text-gray-400">Raporu beğendiyse gönder; mesajı sen gönderirsin.</span>
                                </div>
                            @endif
                        @else
                            <button type="button" wire:click="reportSent({{ $session->id }}, true)" class="btn-quiet" data-brand-session-sent>Gönderdim</button>
                        @endif
                    @endif
                </div>
            </div>
            @if (! $page['any'] && $message !== '')<p role="status" class="mt-3 text-[13px] text-gray-600 dark:text-gray-300">{{ $message }}</p>@endif
        </section>
    @endif
    @if ($page['any'])
        <section class="space-y-8">
            <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
                <div class="min-w-0">
                    <h2 class="text-2xl font-semibold tracking-tight text-gray-900 sm:text-[28px] dark:text-white" data-brand-findings-head>
                        @if ($page['open'] > 0)
                            {{ $short }}'{{ $in }} <span class="tabular-nums">{{ $page['open'] }}</span> bulgu çözülmeyi bekliyor
                        @elseif ($waiting > 0)
                            {{ $short }}'{{ $in }} <span class="tabular-nums">{{ $waiting }}</span> iş onayını bekliyor
                        @elseif ($inHand > 0)
                            {{ $short }}'{{ $in }} <span class="tabular-nums">{{ $inHand }}</span> bulgu Claude'da
                        @else
                            {{ $short }}'{{ $in }} açık bulgu yok
                        @endif
                    </h2>
                    <p class="mt-1 text-sm text-gray-500">
                        @if ($page['open'] > 0) Satıra tıkla: ne gördüm, ne yapacağım, senden ne gerekiyor. @else Çözülen her bulgu aşağıda kalır, bir ay sonraki etkisi yanına yazılır. @endif
                        @if ($inHand > 0 && $page['open'] > 0) {{ $inHand }} bulgu Claude'da. @endif
                    </p>
                </div>
                @if ($page['open'] > 1)
                    <button type="button" wire:click="solveAll" wire:loading.attr="disabled" wire:confirm="{{ $page['open'] }} bulgunun hepsi Claude'a iletilsin mi? Onay isteyen işler yine sana sorulur." class="btn-dark" data-brand-findings-all>Hepsini çöz</button>
                @endif
            </div>
            @if ($message !== '')
                <p role="status" class="-mt-4 text-[13px] text-gray-600 dark:text-gray-300" data-brand-findings-message>{{ $message }}</p>
            @endif

            @if ($page['costly'] !== null)
                <a href="#finding-{{ $page['costly']->id }}" class="card flex flex-col gap-x-4 gap-y-1 border-l-4 border-l-red-600 px-4 py-3.5 sm:flex-row sm:items-center" data-brand-finding-costly>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[12px] font-medium text-red-700 dark:text-red-400">Para kaybettiren bulgu</span>
                        <span class="block text-[15px] font-semibold text-gray-900 dark:text-white">{{ $page['costly']->title }}</span>
                        @if ($page['costly']->evidence)<span class="mt-0.5 block text-[13px] text-gray-500">{{ $page['costly']->evidence }}</span>@endif
                    </span>
                    <span class="shrink-0 text-lg font-semibold tabular-nums text-red-700 dark:text-red-400">{{ $page['costly']->costLabel() }}</span>
                </a>
            @endif
            @if ($live->isNotEmpty())
                <div class="card divide-y divide-gray-200 dark:divide-gray-800" data-brand-findings-list>
                    @foreach ($live as $row)
                        <div wire:key="finding-{{ $row->id }}" id="finding-{{ $row->id }}" x-data="{ open: false }" data-brand-finding="{{ $row->id }}" data-status="{{ $row->status }}">
                            <div class="flex flex-col gap-x-4 gap-y-2 px-4 py-3.5 sm:flex-row sm:items-center">
                                <button type="button" x-on:click="open = !open" :aria-expanded="open" class="min-w-0 flex-1 text-left">
                                    <span class="block text-[12px] text-gray-500">{{ $row->area }}</span>
                                    <span class="block text-[15px] font-semibold text-gray-900 dark:text-white">{{ $row->title }}</span>
                                    @if ($row->evidence)<span class="mt-0.5 block text-[13px] text-gray-500">{{ $row->evidence }}</span>@endif
                                </button>
                                <div class="flex shrink-0 flex-wrap items-center gap-2">
                                    @if ($row->costLabel())<span class="chip chip-down" data-brand-finding-cost>{{ $row->costLabel() }}</span>@endif
                                    <span class="chip chip-flat" title="Bu iş canlıya çıkmadan önce senden ne ister">{{ $row->approvalLabel() }}</span>
                                    @if ($row->status === 'open')
                                        <button type="button" wire:click="solve({{ $row->id }})" wire:loading.attr="disabled" class="btn-dark h-8 px-3.5 text-[13px]" data-brand-finding-solve>Çöz</button>
                                    @elseif ($row->status === 'requested')
                                        <span class="chip chip-accent" data-brand-finding-state>Claude'da</span>
                                        <button type="button" wire:click="mark({{ $row->id }}, 'open')" class="btn-quiet h-8 px-2 text-[13px] text-gray-500">Geri al</button>
                                    @else
                                        <span class="chip chip-down" data-brand-finding-state>Onayını bekliyor</span>
                                        <button type="button" wire:click="mark({{ $row->id }}, 'done')" class="btn h-8 px-3 text-[13px]" data-brand-finding-approve>Tamam</button>
                                    @endif
                                </div>
                            </div>
                            @if ($row->status === 'waiting' && $row->result)
                                <p class="border-t border-gray-100 bg-gray-50 px-4 py-2.5 text-[13px] text-gray-700 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-300" data-brand-finding-result>
                                    {{ $row->result }}
                                    @if ($row->result_url)<a href="{{ $row->result_url }}" target="_blank" rel="noopener" class="ml-1 font-semibold text-gray-900 underline decoration-gray-300 underline-offset-2 dark:text-white">Aç</a>@endif
                                </p>
                            @endif
                            <div x-show="open" x-cloak class="grid gap-x-8 gap-y-4 border-t border-gray-100 px-4 py-4 text-[13px] leading-relaxed sm:grid-cols-3 dark:border-gray-800">
                                <div><p class="font-semibold text-gray-900 dark:text-white">Ne gördüm</p><p class="mt-1 whitespace-pre-line text-gray-600 dark:text-gray-300">{{ $row->saw ?: '—' }}</p></div>
                                <div><p class="font-semibold text-gray-900 dark:text-white">Ne yapacağım</p><p class="mt-1 whitespace-pre-line text-gray-600 dark:text-gray-300">{{ $row->plan ?: '—' }}</p></div>
                                <div>
                                    <p class="font-semibold text-gray-900 dark:text-white">Senden</p><p class="mt-1 whitespace-pre-line text-gray-600 dark:text-gray-300">{{ $row->needs ?: 'Bir şey gerekmiyor.' }}</p>
                                    @if ($row->status === 'open')
                                        <button type="button" wire:click="mark({{ $row->id }}, 'closed')" wire:confirm="Bu bulgu kapatılsın mı? İstediğinde yeniden açılır." class="mt-3 text-[12px] text-gray-400 underline decoration-gray-300 underline-offset-2 hover:text-gray-700" data-brand-finding-close>Bu bulguyu kapat</button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($page['tasks']->isNotEmpty())
                <div data-brand-findings-tasks>
                    <div class="section-head"><h3 class="section-title">Senin işlerin <span class="ml-1 font-normal tabular-nums text-gray-400">{{ $page['tasks']->count() }}</span></h3></div>
                    <ul class="card divide-y divide-gray-200 dark:divide-gray-800">
                        @foreach ($page['tasks'] as $row)
                            <li wire:key="task-{{ $row->id }}" class="flex items-start gap-3 px-4 py-3">
                                <button type="button" wire:click="mark({{ $row->id }}, 'done')" class="mt-0.5 h-5 w-5 shrink-0 rounded-md border border-gray-300 hover:border-gray-900 dark:border-gray-600 dark:hover:border-white" aria-label="Yapıldı: {{ $row->title }}" data-brand-task-done></button>
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium text-gray-900 dark:text-white">{{ $row->title }}</span>
                                    @if ($row->evidence || $row->saw)<span class="block text-[13px] text-gray-500">{{ $row->evidence ?: $row->saw }}</span>@endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($page['untouched']->isNotEmpty() || $page['unseen']->isNotEmpty())
                <div class="grid gap-6 lg:grid-cols-2" data-brand-findings-looked>
                    @foreach (['untouched' => 'Baktım, dokunmuyorum', 'unseen' => 'Göremedim'] as $key => $label)
                        @continue($page[$key]->isEmpty())
                        <div>
                            <div class="section-head"><h3 class="section-title">{{ $label }} <span class="ml-1 font-normal tabular-nums text-gray-400">{{ $page[$key]->count() }}</span></h3></div>
                            <ul class="card divide-y divide-gray-200 dark:divide-gray-800">
                                @foreach ($page[$key] as $row)
                                    <li class="px-4 py-3">
                                        <span class="block text-[12px] text-gray-500">{{ $row->area }}</span>
                                        <span class="block text-sm font-medium text-gray-900 dark:text-white">{{ $row->title }}</span>
                                        @if ($row->evidence || $row->saw)<span class="block text-[13px] text-gray-500">{{ $row->evidence ?: $row->saw }}</span>@endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($page['done']->isNotEmpty())
                <div data-brand-findings-done>
                    <div class="section-head">
                        <h3 class="section-title">Yapılanlar ve sonuçları <span class="ml-1 font-normal tabular-nums text-gray-400">{{ $page['done']->count() }}</span></h3>
                    </div>
                    <div class="card divide-y divide-gray-200 dark:divide-gray-800">
                        @foreach ($page['done'] as $row)
                            <div wire:key="done-{{ $row->id }}" class="grid gap-x-6 gap-y-1 px-4 py-3 text-[13px] sm:grid-cols-[minmax(0,2fr)_6rem_minmax(0,2fr)]">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $row->title }}</p>
                                    @if ($row->result)<p class="text-gray-500">{{ $row->result }} @if ($row->result_url)<a href="{{ $row->result_url }}" target="_blank" rel="noopener" class="underline decoration-gray-300 underline-offset-2">Aç</a>@endif</p>@endif
                                </div>
                                <p class="tabular-nums text-gray-500">{{ $day($row->resolved_at) }}</p>
                                <p @class(['whitespace-pre-line', 'text-gray-900 dark:text-white' => filled($row->effect), 'text-gray-400' => ! filled($row->effect)])>{{ $row->effect ?: 'Etkisi bir ay sonra ölçülür.' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Marka kuralları kapısı: what binds this brand and what the rules turned away. --}}
            <div class="border-t border-gray-100 pt-5 text-[13px] text-gray-500 dark:border-gray-800 dark:text-gray-400" data-brand-rules x-data="{ open: false }">
                <p>
                    <span class="font-medium text-gray-900 dark:text-white">Bu markanın kuralları.</span>
                    @if ($page['rules']['languages'] !== []) Site dili {{ implode(', ', array_map(fn ($l) => $languageNames[$l] ?? $l, $page['rules']['languages'])) }}. @endif
                    {{ count($page['rules']['forbidden']) > 0 ? count($page['rules']['forbidden']).' yasak ifade var.' : 'Yasak ifade tanımlı değil.' }}
                    Kurala uymayan bulgu, iş, rapor satırı ve yazı fikri sana gelmeden elenir.
                    @if ($page['rules']['refused']['count'] > 0)
                        <button type="button" class="font-medium text-gray-900 underline decoration-gray-300 underline-offset-2 dark:text-white" x-on:click="open = !open" data-brand-rules-refused>Son 30 günde {{ $page['rules']['refused']['count'] }} öneri elendi</button>
                    @endif
                </p>
                @if ($page['rules']['refused']['count'] > 0)
                    <ul x-show="open" x-cloak class="mt-3 space-y-2">
                        @foreach ($page['rules']['refused']['rows'] as $r)
                            <li><span class="text-gray-900 dark:text-white">{{ $r['place'] }}, {{ $r['at']->timezone('Europe/Istanbul')->translatedFormat('j F') }}:</span> {{ \Illuminate\Support\Str::limit($r['subject'], 120) }} <span class="block">{{ $r['reason'] }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Marka Düzeni 2.5: the brand's switch between the old row-producing order and the new one (findings + monthly session). --}}
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-gray-100 pt-5 dark:border-gray-800" data-new-order="{{ $brand->new_order_at ? '1' : '0' }}">
                <p class="min-w-0 flex-1 basis-72 text-[13px] text-gray-500 dark:text-gray-400">
                    @if ($brand->new_order_at)
                        <span class="font-medium text-gray-900 dark:text-white">Yeni düzen açık</span> ({{ $day($brand->new_order_at) }}). Bu markada gece denetimlerinin satırları, haftalık yazı fikirleri ve "senin elinle" listesi sana düşmüyor; iş bu sayfadaki bulgulardan yürüyor.@if ($held > 0) {{ $held }} eski satır kenarda duruyor, eski düzene dönersen geri gelir.@endif
                    @else
                        <span class="font-medium text-gray-900 dark:text-white">Bu marka eski düzende.</span> Yeni düzene alırsan gece denetimlerinin satırları, haftalık yazı fikirleri ve "senin elinle" listesi bu marka için sana düşmez; açık satırlar silinmez, kenara alınır. Veri toplama, sorgular ve kümeler çalışmaya devam eder.
                    @endif
                </p>
                @if ($brand->new_order_at)
                    <button type="button" wire:click="newOrder(false)" wire:loading.attr="disabled" class="btn-quiet" data-new-order-off>Eski düzene dön</button>
                @else
                    <button type="button" wire:click="newOrder(true)" wire:loading.attr="disabled" class="btn" data-new-order-on>Yeni düzene al</button>
                @endif
            </div>
        </section>
    @endif
</div>
