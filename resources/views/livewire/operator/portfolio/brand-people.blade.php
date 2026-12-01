{{-- Marka › Ayarlar › İnsanlar: the customer's people and what each is talked to about. --}}
@php($input = 'h-9 w-full rounded-lg border border-gray-200 bg-white px-3 text-sm text-gray-900 placeholder:text-gray-400 focus:border-gray-400 focus:outline-none dark:border-gray-700 dark:bg-transparent dark:text-white')
<section data-brand-people>
    <div class="section-head">
        <h2 class="section-title" title="Bu numaralardan gelen mesaj satış hattına düşmez, markanın müşteri mesajı olur. Ödeme hatırlatması 'Ödeme' kişisine gider.">İnsanlar <span class="section-count">{{ count($people) }}</span></h2>
    </div>
    <ul class="card text-sm">
        @forelse ($people as $person)
            <li class="card-row flex-wrap gap-y-2" wire:key="person-{{ $person->id }}" data-person="{{ $person->id }}">
                <div class="min-w-0 flex-1">
                    <p class="font-medium text-gray-900 dark:text-white">{{ $person->name }}@if ($person->title) <span class="font-normal text-gray-500">{{ $person->title }}</span>@endif</p>
                    <p class="mt-0.5 text-[13px] text-gray-500">{{ $person->phone ?: 'Telefon yok' }}</p>
                </div>
                <span class="flex items-center gap-2">
                    @if ($person->about !== null)<x-ta.pill tone="info">{{ $abouts[$person->about] ?? $person->about }}</x-ta.pill>@endif
                    @if ($isAdmin)
                        <button type="button" wire:click="remove({{ $person->id }})" wire:confirm="{{ $person->name }} listeden çıkarılsın mı?" class="btn-quiet h-7! px-2! hover:text-error-600!">Çıkar</button>
                    @endif
                </span>
            </li>
        @empty
            <li class="card-row text-[13px] text-gray-500">Kimse eklenmedi. Asistanı, muhasebeciyi ya da web firmasını eklersen mesajları bu markaya bağlanır.</li>
        @endforelse
        @if ($isAdmin)
            <li class="border-t border-gray-200 bg-gray-50/60 px-4 py-3 dark:border-gray-800 dark:bg-white/[0.02]">
                <form wire:submit="add" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_10rem_auto]">
                    <div><input type="text" wire:model="name" placeholder="Ad soyad" aria-label="Ad soyad" class="{{ $input }}" />@error('name')<p class="mt-1 text-xs text-error-600">{{ $message }}</p>@enderror</div>
                    <div><input type="text" wire:model="title" placeholder="Görev (asistan, muhasebe, web firması)" aria-label="Görev" class="{{ $input }}" /></div>
                    <div><input type="tel" wire:model="phone" placeholder="Telefon" aria-label="Telefon" class="{{ $input }}" />@error('phone')<p class="mt-1 text-xs text-error-600">{{ $message }}</p>@enderror</div>
                    <div><select wire:model="about" aria-label="Neyle ilgili" class="{{ $input }}">@foreach ($abouts as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                    <button type="submit" class="btn h-9!">Ekle</button>
                </form>
            </li>
        @endif
    </ul>
</section>
