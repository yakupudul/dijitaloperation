@php
    $tl = fn (int $v): string => number_format($v, 0, ',', '.');
@endphp
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $page->name }} için teklif</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&display=swap">
    <style>
        :root { --ink: #14201f; --soft: #5b6665; --line: #e3e7e6; --teal: #0e5a57; --mark: #FDCF3C; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #fff; color: var(--ink); font: 400 17px/1.65 Inter, system-ui, -apple-system, "Segoe UI", sans-serif; -webkit-font-smoothing: antialiased; }
        main { max-width: 720px; margin: 0 auto; padding: 56px 20px 72px; }
        .from { margin: 0; font-size: 15px; color: var(--soft); }
        h1 { margin: 6px 0 0; font-size: clamp(30px, 6vw, 42px); line-height: 1.15; font-weight: 300; letter-spacing: -0.02em; text-wrap: balance; }
        h1 span { box-shadow: inset 0 -0.38em 0 var(--mark); }
        h2 { margin: 52px 0 0; padding-bottom: 12px; border-bottom: 1px solid var(--ink); font-size: 20px; font-weight: 500; letter-spacing: -0.01em; }
        ol { margin: 0; padding: 0; list-style: none; counter-reset: f; }
        ol li { counter-increment: f; display: grid; grid-template-columns: 2rem 1fr; padding: 16px 0; border-top: 1px solid var(--line); }
        ol li:first-child { border-top: 0; }
        ol li::before { content: counter(f); color: var(--soft); font-variant-numeric: tabular-nums; }
        .offer { margin-top: 18px; display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px 24px; }
        .offer strong { font-size: 19px; font-weight: 500; }
        .price { font-size: 30px; font-weight: 300; letter-spacing: -0.02em; font-variant-numeric: tabular-nums; }
        .price small { font-size: 16px; color: var(--soft); }
        .go { margin-top: 36px; display: inline-flex; align-items: center; min-height: 52px; padding: 0 28px; border-radius: 10px; background: var(--teal); color: #fff; font-weight: 500; text-decoration: none; }
        .go:focus-visible { outline: 3px solid var(--mark); outline-offset: 3px; }
        .hint { margin: 12px 0 0; font-size: 15px; color: var(--soft); }
        footer { margin-top: 64px; padding-top: 18px; border-top: 1px solid var(--line); font-size: 14px; color: var(--soft); display: flex; flex-wrap: wrap; gap: 6px 24px; justify-content: space-between; }
        @media (max-width: 520px) { main { padding-top: 36px; } .go { width: 100%; justify-content: center; } }
    </style>
</head>
<body>
<main>
    <p class="from">{{ $agency }} teklifi</p>
    <h1><span>{{ $page->name }}</span> için gördüklerimiz ve önerimiz</h1>

    <section data-offer-findings>
        <h2>İncelemede gördüklerimiz</h2>
        <ol>
            @foreach ((array) $page->findings as $finding)
                <li><span>{{ $finding }}</span></li>
            @endforeach
        </ol>
    </section>

    <section data-offer-terms>
        <h2>Önerimiz</h2>
        <div class="offer">
            <strong>{{ $page->service ?: 'Aylık çalışma' }}</strong>
            <span class="price">{{ $tl($page->amount) }} TL <small>+ KDV / ay</small></span>
        </div>
        <a class="go" href="{{ route('offer-page.start', ['token' => $page->token]) }}" rel="nofollow" data-offer-start>WhatsApp'tan başlayalım</a>
        <p class="hint">Düğme WhatsApp'ı açar; sorunuz varsa oradan yazabilirsiniz.</p>
    </section>

    <footer><span>{{ $agency }}</span><span>Bu sayfa yalnız size gönderilen bağlantıyla açılır.</span></footer>
</main>
</body>
</html>
