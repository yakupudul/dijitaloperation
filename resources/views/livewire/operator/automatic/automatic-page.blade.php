<div class="space-y-10 text-sm dark:text-gray-200" data-automatic>
    <header>
        <h1 class="page-title">Kendiliğinden olanlar</h1>
        <p class="page-sub">Sen bir şey yapmadan olan her şey burada yazılı: ne olur, ne zaman olur, nereden kapatılır. Sitelere ve profillere yazılan her iş <a href="{{ route('operator.flow') }}" wire:navigate class="link-neutral">Akış</a> ekranında durur ve oradan geri alınır.</p>
    </header>

    @foreach ($page['groups'] as $group)
        <section>
            <div class="section-head"><h2 class="section-title">{{ $group['title'] }}</h2></div>
            <div class="card">
                @foreach ($group['rules'] as $rule)
                    <div class="flex flex-col gap-2 border-t border-gray-200 px-4 py-4 first:border-t-0 md:flex-row md:items-start md:gap-6 dark:border-gray-800" data-automatic-rule="{{ $rule['key'] }}" data-state="{{ $rule['state'] }}">
                        <div class="min-w-0 flex-1">
                            <p class="text-[15px] text-gray-900 dark:text-white">{{ $rule['what'] }}</p>
                            <p class="mt-1 text-[13px] text-gray-500">{{ $rule['when'] }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-3 md:w-64 md:justify-end">
                            <span @class(['text-[13px] font-medium', 'text-gray-900 dark:text-white' => $rule['state'] !== 'off', 'text-gray-500' => $rule['state'] === 'off'])>{{ $rule['state_label'] }}</span>
                            @if ($rule['url'] !== null)<a href="{{ $rule['url'] }}" wire:navigate class="link-neutral text-[13px]">{{ $rule['link'] }}</a>@endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach

    <section data-automatic-never>
        <div class="section-head"><h2 class="section-title">Hiçbir zaman kendiliğinden olmayanlar</h2></div>
        <div class="card">
            @foreach ($page['never'] as $line)
                <p class="border-t border-gray-200 px-4 py-3.5 text-[15px] text-gray-800 first:border-t-0 dark:border-gray-800 dark:text-gray-200">{{ $line }}</p>
            @endforeach
        </div>
    </section>
</div>
