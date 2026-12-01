@php
    $n = fn (int $v): string => number_format($v, 0, ',', '.');
    $since = function ($at): string {
        $m = (int) $at->diffInMinutes(now());

        return $m < 60 ? $m.' dakikadır' : ($m < 2880 ? intdiv($m, 60).' saattir' : intdiv($m, 1440).' gündür');
    };
    $tabs = ['cevapla' => ['Cevapla', $waiting->count()], 'onayla' => ['Onayla', $approvals->count()], 'para' => ['Para', $late->count()]];
    $big = 'inline-flex h-12 flex-1 items-center justify-center rounded-[10px] px-4 text-[15px] font-medium';
@endphp
<div class="mx-auto max-w-xl pb-28" data-pocket="{{ $tab }}">
    <header class="mb-5">
        <h1 class="page-title">{{ $tabs[$tab][0] }}</h1>
        <p class="page-sub">
            @if ($tab === 'cevapla') {{ $waiting->isEmpty() ? 'Cevap bekleyen kimse yok.' : $waiting->count().' kişi senden cevap bekliyor, en uzun bekleyen üstte.' }}
            @elseif ($tab === 'onayla') Hazır işler ve onayını bekleyenler.
            @else {{ $late->isEmpty() ? 'Geciken ödeme yok.' : $n($lateTotal).' ₺ gecikti, en eskisi üstte.' }} @endif
        </p>
    </header>

    @if ($message !== '')
        <p role="status" class="mb-4 rounded-[10px] border border-gray-200 px-4 py-3 text-sm text-gray-800 dark:border-gray-800 dark:text-gray-200" data-pocket-message>{{ $message }}</p>
    @endif

    @if ($tab === 'cevapla')
        <ul class="space-y-4">
            @foreach ($waiting as $lead)
                @php $phone = $lead->waNumber(); @endphp
                <li class="card p-4" wire:key="pocket-lead-{{ $lead->id }}" data-pocket-lead="{{ $lead->id }}" x-data="{ copied: false, called: false }">
                    <div class="flex items-baseline justify-between gap-3">
                        <a href="{{ $lead->workUrl() }}" wire:navigate class="min-w-0 truncate text-[17px] font-semibold text-gray-900 dark:text-white">{{ $lead->title() }}</a>
                        <span class="shrink-0 text-[13px] {{ $lead->last_incoming_at->lt(now()->subMinutes(15)) ? 'text-error-600 dark:text-error-400' : 'text-gray-500' }}">{{ $since($lead->last_incoming_at) }}</span>
                    </div>
                    @if (filled($lead->draft))
                        <p class="mt-3 whitespace-pre-line text-[15px] leading-relaxed text-gray-800 dark:text-gray-200" x-ref="text">{{ $lead->draft }}</p>
                        <div class="mt-4 flex gap-2">
                            @if ($phone)
                                <a href="https://wa.me/{{ $phone }}?text={{ rawurlencode((string) $lead->draft) }}" target="_blank" rel="noopener" class="{{ $big }} bg-primary text-white">WhatsApp'ta aç</a>
                            @else
                                <button type="button" class="{{ $big }} bg-primary text-white" x-on:click="navigator.clipboard.writeText($refs.text.innerText); copied = true; setTimeout(() => copied = false, 1500)"><span x-show="!copied">Metni kopyala</span><span x-show="copied" x-cloak>Kopyalandı</span></button>
                            @endif
                            <button type="button" wire:click="sent({{ $lead->id }})" wire:loading.attr="disabled" class="{{ $big }} border border-gray-300 text-gray-900 dark:border-gray-700 dark:text-white" data-pocket-sent>Gönderdim</button>
                        </div>
                    @else
                        <p class="mt-3 text-[15px] text-gray-500">Hazır cevap henüz yazılmadı.</p>
                        <div class="mt-4 flex gap-2">
                            <a href="{{ $lead->workUrl() }}" wire:navigate class="{{ $big }} bg-primary text-white">Konuşmayı aç</a>
                        </div>
                    @endif
                    <div class="mt-2 flex items-center justify-between">
                        <button type="button" wire:click="later({{ $lead->id }})" class="h-11 px-1 text-sm text-gray-500 underline decoration-gray-300 underline-offset-2">Yarına bırak</button>
                        @if ($phone)<a href="tel:+{{ $phone }}" x-on:click="called = true" class="h-11 px-1 text-sm leading-[44px] text-gray-700 underline decoration-gray-300 underline-offset-2 dark:text-gray-300" data-pocket-call>Ara</a>@endif
                    </div>
                    @if ($phone)
                        <div class="mt-2 border-t border-gray-200 pt-3 dark:border-gray-800" x-show="called" x-cloak data-pocket-called>
                            <p class="text-[13px] text-gray-500">Arama nasıl geçti?</p>
                            <div class="mt-2 flex gap-2">
                                <button type="button" wire:click="called({{ $lead->id }}, 'reached')" class="{{ $big }} border border-gray-300 text-gray-900 dark:border-gray-700 dark:text-white">Görüştük</button>
                                <button type="button" wire:click="called({{ $lead->id }}, 'missed')" class="{{ $big }} border border-gray-300 text-gray-900 dark:border-gray-700 dark:text-white">Ulaşamadım</button>
                            </div>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @elseif ($tab === 'onayla')
        <section class="card p-4" data-pocket-daily>
            <p class="text-[17px] font-semibold text-gray-900 dark:text-white">{{ $ready > 0 ? $n($ready).' hazır iş gönderilmeyi bekliyor' : 'Gönderilecek hazır iş yok' }}</p>
            <p class="mt-1 text-sm text-gray-500">{{ $n($summary['content']) }} yazı, {{ $n($summary['posts']) }} profil gönderisi, {{ $n($summary['repair']) }} site onarımı. Hepsi kontrolden geçti.</p>
            @if ($ready > 0)
                <div class="mt-4 flex"><button type="button" wire:click="sendDaily" wire:loading.attr="disabled" @disabled($running) class="{{ $big }} bg-primary text-white disabled:opacity-60" data-pocket-send>{{ $running ? 'Gönderim sürüyor' : 'Hepsini gönder' }}</button></div>
            @endif
        </section>
        <ul class="mt-4 space-y-4">
            @foreach ($approvals as $row)
                <li class="card p-4" wire:key="pocket-finding-{{ $row->id }}" data-pocket-finding="{{ $row->id }}">
                    <p class="text-[13px] text-gray-500">{{ $row->brand?->name }}, {{ $row->area }}</p>
                    <p class="mt-0.5 text-[17px] font-semibold text-gray-900 dark:text-white">{{ $row->title }}</p>
                    @if ($row->result)<p class="mt-2 whitespace-pre-line text-[15px] leading-relaxed text-gray-700 dark:text-gray-300">{{ \Illuminate\Support\Str::limit($row->result, 420) }}</p>@endif
                    <div class="mt-4 flex gap-2">
                        <button type="button" wire:click="accept({{ $row->id }})" wire:loading.attr="disabled" class="{{ $big }} bg-primary text-white">Tamam</button>
                        <a href="{{ $row->result_url ?: route('operator.brand', ['brand' => $row->brand_id]) }}" class="{{ $big }} border border-gray-300 text-gray-900 dark:border-gray-700 dark:text-white">Aç</a>
                    </div>
                </li>
            @endforeach
        </ul>
        <p class="mt-5 text-sm text-gray-500"><a href="{{ route('operator.komuta') }}" wire:navigate class="underline decoration-gray-300 underline-offset-2">Bütün onaylar</a></p>
    @else
        <ul class="space-y-4">
            @foreach ($money as $row)
                @php $p = $row['payment']; @endphp
                <li class="card p-4" wire:key="pocket-pay-{{ $p->id }}" data-pocket-payment="{{ $p->id }}" x-data="{ open: false, copied: false }">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="min-w-0 truncate text-[17px] font-semibold text-gray-900 dark:text-white">{{ $p->agreement->payer() }}</p>
                        <p class="shrink-0 text-[17px] font-semibold tabular-nums text-gray-900 dark:text-white">{{ $n($p->open()) }} ₺</p>
                    </div>
                    <p class="mt-0.5 text-sm text-error-600 dark:text-error-400">{{ $p->daysLate() }} gündür açık{{ $p->nudges > 0 ? ', '.$p->nudges.' kez hatırlatıldı' : '' }}</p>
                    <button type="button" class="mt-2 h-11 text-sm text-gray-700 underline decoration-gray-300 underline-offset-2 dark:text-gray-300" x-on:click="open = !open">{{ ['', 'Nazik hatırlatma', 'Net hatırlatma', 'Son hatırlatma'][$row['step']] }} metnini göster</button>
                    <p x-show="open" x-cloak class="mt-1 whitespace-pre-line text-[15px] leading-relaxed text-gray-800 dark:text-gray-200" x-ref="text">{{ $row['text'] }}</p>
                    <div class="mt-3 flex gap-2">
                        @if ($row['phone'])
                            <a href="https://wa.me/{{ $row['phone'] }}?text={{ rawurlencode($row['text']) }}" target="_blank" rel="noopener" class="{{ $big }} bg-primary text-white">Hatırlat</a>
                        @else
                            <button type="button" class="{{ $big }} bg-primary text-white" x-on:click="navigator.clipboard.writeText(@js($row['text'])); copied = true; setTimeout(() => copied = false, 1500)"><span x-show="!copied">Metni kopyala</span><span x-show="copied" x-cloak>Kopyalandı</span></button>
                        @endif
                        <button type="button" wire:click="paid({{ $p->id }})" wire:confirm="{{ $p->agreement->payer() }}, {{ $n($p->open()) }} ₺ ödendi olarak işlensin mi?" class="{{ $big }} border border-gray-300 text-gray-900 dark:border-gray-700 dark:text-white" data-pocket-paid>Bankada gördüm</button>
                    </div>
                    <button type="button" wire:click="nudged({{ $p->id }})" class="mt-2 h-11 px-1 text-sm text-gray-500 underline decoration-gray-300 underline-offset-2">Hatırlatmayı gönderdim</button>
                </li>
            @endforeach
        </ul>
        <p class="mt-5 text-sm text-gray-500"><a href="{{ route('operator.finance') }}" wire:navigate class="underline decoration-gray-300 underline-offset-2">Finans</a></p>
    @endif

    <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white pb-[env(safe-area-inset-bottom)] dark:border-gray-800 dark:bg-gray-950" aria-label="Cep sekmeleri" data-pocket-tabs>
        <div class="mx-auto flex max-w-xl">
            @foreach ($tabs as $key => [$label, $count])
                <button type="button" wire:click="show('{{ $key }}')" @class(['flex h-14 flex-1 items-center justify-center gap-2 text-[15px]', 'font-semibold text-primary' => $tab === $key, 'text-gray-600 dark:text-gray-400' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>
                    {{ $label }}
                    @if ($count > 0)<span class="rounded-full bg-[#fdcf3c] px-1.5 text-[12px] font-semibold tabular-nums text-gray-900">{{ $count }}</span>@endif
                </button>
            @endforeach
        </div>
    </nav>
    <style>@media (max-width: 640px) { .mx-root { bottom: calc(64px + env(safe-area-inset-bottom, 0px)) !important; } }</style>
</div>
