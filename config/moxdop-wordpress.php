<?php

return [
    'connector_version' => '1.42.3',
    // 1.42.3 (2026-12-30): a scheduled post whose WordPress event was lost still opens on time (within 15 minutes).
    // 1.42.2 (2026-12-28): a theme file written over the connection no longer empties the code cache of the whole site.
    // 1.42.1 (yakup 2026-12-26): a pairing that fails says why, the MoxDOP address is filled in.
    // 1.42.0 (yakup 2026-12-24): a calendar on the Analiz screen, any two days can be asked.
    // 1.40.0 (yakup 2026-12-24): "Ziyaretler" on the Analiz screen, pages report whether the browser came before.
    // 1.39.0 (yakup 2026-12-22): own visit and contact measurement, "Analiz" tab in the site's MoxDOP menu.
    'analytics_min_plugin_version' => '1.39.0',
    // 1.38.2 (yakup 2026-12-15): plugin list description cut to one short sentence.
    // 1.38.1 (yakup 2026-11-18): Akıllı tarih warns only for a real amount or offer, not for the words fiyat / kampanya.
    // 1.38.0 (yakup 2026-11-18): apply_setup "seopress" and the SEOPress site map index date fix.
    // 1.37.0 (yakup 2026-11-05): "Hız turu" — site fix `speed` switches the speed recipe parts on the site.
    'speed_min_plugin_version' => '1.37.0',
    // 1.6.0: sayfa önbelleği dışa aktarımı (/page-cache) — önbellek eklentisinin diske yazdığı HTML okunur, sayfa işlenmez.
    'page_cache_min_plugin_version' => '1.6.0',
    // 1.7.0: rendered content of published pages (/content-export) replaces most page reads over HTTP.
    'content_export_min_plugin_version' => '1.7.0',
    // Sağlık raporu, tek tık giriş ve onaylı güncelleme: 1.3.0 bu yanıtları imzasız döndürüyordu (MoxDOP reddeder); 1.4.0 imzalar.
    'management_min_plugin_version' => '1.4.0',
    // ADR-070: onaylı SEO düzeltmeleri ve içerik güncelleme.
    'fixes_min_plugin_version' => '1.4.0',
    // 1.4.1: MoxDOP'tan tek tık eklenti güncellemesi (/self-update). 1.4.0 ve öncesi bir kez elle güncellenir.
    'self_update_min_plugin_version' => '1.4.1',
    // ADR-076 (1.5.0): zengin taslak (kategori, SEO alanları, Polylang dili ve çeviri bağlantısı).
    'rich_drafts_min_plugin_version' => '1.5.0',
    // 1.8.0: site kurulumu (/build) — ACF, sayfa, Elementor şablonu, medya, menü. Sitede "Site building" ve MoxDOP'ta
    // sitenin "Claude site kurulumu" anahtarı açık olmalı.
    'build_min_plugin_version' => '1.8.0',
    'build_timeout_seconds' => 55,
    // 1.12.0 (yakup 2026-10-09): "301 ile birleştir" ve her 301 yalnızca MoxDOP eklentisinin kendi listesine yazılır
    // (WP › Araçlar › MoxDOP yönlendirmeleri), SEO eklentisine yazılmaz; sayfa silinmez, taslağa alınır. Geri alınabilir.
    'merge_redirect_min_plugin_version' => '1.12.0',
    // 1.13.0: hosting MoxDOP'un isteklerini reddediyorsa site işi kendisi alır; çağıran en çok bu kadar saniye bekler
    // (yazma işinin 120 sn zaman aşımının altında: 150 iken iş beklerken öldürülüyordu).
    'pull_wait_seconds' => (int) env('MOXDOP_WORDPRESS_PULL_WAIT_SECONDS', 100),
    // Kendini güncelleme için paket bağlantısı bu kadar dakika geçerli.
    'package_link_minutes' => 15,
    'pairing_ttl_minutes' => 15,
    'signature_clock_skew_seconds' => 300,
    'request_timeout_seconds' => 30,
    'update_timeout_seconds' => 300,
    'max_response_bytes' => 5 * 1024 * 1024,
    'per_page' => 50,
    // 1.5.1 "nazik mod": içerik / medya sayfaları küçük (site her yazının bloklarını işler); iki sayfa arası kısa ara;
    // site 429 / 503 / veritabanı hatası verirse Retry-After, sonra 5 → 15 → 60 dk beklenir.
    'content_per_page' => 25,
    'page_delay_seconds' => (int) env('MOXDOP_WORDPRESS_PAGE_DELAY_SECONDS', 2),
    'max_busy_retries' => 8,
    // Eklenti boş outbox'ta en geç 6 saatte bir sinyal gönderir; bu süreden uzun sessizlik "sessiz site" sayılır.
    'delivery_stale_hours' => 24,
];
