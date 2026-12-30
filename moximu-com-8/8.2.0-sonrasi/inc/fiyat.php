<?php
defined('ABSPATH') || exit;

/*
 * Fiyatlar tek yerde durur: Moximu ayarları › Fiyatlar. Sayfa metninde {fiyat:seo} yazılır, ekranda 12.000 ₺ çıkar.
 * Toplam olan tutarlar (paketler) burada hesaplanır.
 */
function mx_fiyatlar(): array
{
    static $p = null;
    if ($p !== null) {
        return $p;
    }
    $p = ['seo' => 12000, 'harita' => 6000, 'paket' => 14000, 'ads' => 9000, 'ads_paket' => 6000, 'meta' => 9000, 'meta_paket' => 6000,
        'web' => 30000, 'web_dil' => 8000, 'seo_dil' => 4000, 'seo_sonra' => 15000, 'paket_sonra' => 18000, 'yerel_sonra' => 32000];
    foreach (array_keys($p) as $ad) {
        $deger = (int) preg_replace('/\D/', '', mx_ayar('fiyatlar_'.$ad));
        if ($deger > 0) {
            $p[$ad] = $deger;
        }
    }
    $p['harita_ek'] = max(0, $p['paket'] - $p['seo']);
    $p['paket_liste'] = $p['seo'] + $p['harita'];
    $p['yerel'] = $p['paket'] + $p['ads_paket'] + $p['meta_paket'];
    $p['yerel_liste'] = $p['seo'] + $p['harita'] + $p['ads'] + $p['meta'];
    foreach (mx_denetim_fiyatlar() as $ad => $tutar) {
        $p[$ad] = $tutar;
    }

    return $p;
}

function mx_tl(?int $tutar): string
{
    if ($tutar === null) {
        return 'Size özel';
    }

    return $tutar > 0 ? number_format($tutar, 0, ',', '.').'&nbsp;₺' : 'Ücretsiz';
}

/** Ayardaki tarih, saniye olarak; boşsa ya da okunamıyorsa 0. */
function mx_ayar_zaman(string $ad): int
{
    $deger = mx_ayar($ad);
    if ($deger === '') {
        return 0;
    }
    try {
        return (new DateTimeImmutable($deger, wp_timezone()))->getTimestamp();
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Yayındaki kampanya; kapalıysa ya da süresi dolduysa null. Kampanya bitince 6 aylık paketteki site hediyesi kendi
 * son gününe kadar sürer: o dönemde dizide 'yil' de bulunur ve sayfada bitiş günü yazılmaz.
 */
function mx_kampanya(): ?array
{
    static $k = false;
    if ($k !== false) {
        return $k;
    }
    $k = null;
    $ts = mx_ayar('kampanya_aktif') === '1' ? mx_ayar_zaman('kampanya_bitis') : 0;
    if ($ts > time()) {
        $k = ['ts' => $ts];
        foreach (['etiket', 'baslik', 'metin', 'buton', 'baglanti'] as $ad) {
            $k[$ad] = mx_ayar('kampanya_'.$ad);
        }

        return $k;
    }
    $ts = mx_ayar_zaman('hediye_bitis');
    if ($ts > time()) {
        $yil = (string) wp_date('Y', $ts);
        $k = ['ts' => $ts, 'yil' => $yil, 'etiket' => $yil, 'baslik' => '6 aylık pakete klinik web sitesi hediye',
            'metin' => $yil.' boyunca SEO ve harita kaydı paketiyle başlayan kliniklere; web sitesinin değeri {fiyat:web}.', 'buton' => 'Planları inceleyin', 'baglanti' => '/fiyatlar/'];
    }

    return $k;
}

/** Kampanyanın bitiş günü: "31 Aralık"; $ek ile "31 Aralık’a". */
function mx_kampanya_tarih(bool $ek = false): string
{
    $k = mx_kampanya();
    if (! $k) {
        return '';
    }
    $aylar = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    $gun = (new DateTimeImmutable('@'.$k['ts']))->setTimezone(wp_timezone());
    $ay = $aylar[(int) $gun->format('n') - 1];

    return $gun->format('j').' '.($ek ? mx_ek($ay, 'e') : $ay);
}

/** Üst şeritteki cümle: "31 Aralık’a kadar 6 aylık pakete web sitesi hediye"; kampanya bittikten sonra "2027 boyunca …". */
function mx_kampanya_cumle(): string
{
    $k = mx_kampanya();
    if (! $k) {
        return '';
    }

    return (isset($k['yil']) ? $k['yil'].' boyunca' : mx_kampanya_tarih(true).' kadar').' 6 aylık pakete web sitesi hediye';
}

/** Metindeki {fiyat:…} ve {kampanya:…} yazımlarını güncel değerle değiştirir. */
function mx_fiyat_tokens(string $metin): string
{
    if (! str_contains($metin, '{')) {
        return $metin;
    }
    $metin = str_replace(['{tema}', '{wa}'], [MX_URI.'/assets', 'https://wa.me/'.preg_replace('~\D~', '', mx_telefon())], $metin);
    if (! str_contains($metin, '{fiyat:') && ! str_contains($metin, '{kampanya:')) {
        return $metin;
    }
    $p = mx_fiyatlar();

    return (string) preg_replace_callback('~\{(fiyat|kampanya):([a-z_]+)(?:\*([0-9]+(?:\.[0-9]+)?))?\}~', static function (array $m) use ($p): string {
        if ($m[1] === 'kampanya') {
            return match ($m[2]) {
                'tarih' => mx_kampanya_tarih(),
                'hediye' => mx_kampanya() ? 'SEO ve harita kaydı paketi 6 aylık planla alınırsa '.(isset(mx_kampanya()['yil']) ? '' : mx_kampanya_tarih(true).' kadar ').'hediye edilir.' : '',
                default => $m[0],
            };
        }

        return isset($p[$m[2]]) ? mx_tl((int) round($p[$m[2]] * (float) (($m[3] ?? '') !== '' ? $m[3] : 1))) : $m[0];
    }, $metin);
}
add_filter('the_content', 'mx_fiyat_tokens', 9);
add_filter('the_excerpt', 'mx_fiyat_tokens', 9);

/* Hizmet tutarı: $plan içinde SEO varsa birlikte alma fiyatı, $hediye ise web sitesi 0. */
function mx_tutar(string $k, array $plan = [], bool $hediye = false): ?int
{
    $p = mx_fiyatlar();
    $seo = in_array('seo', $plan, true);

    return match ($k) {
        'seo', 'geo' => $p['seo'],
        'gbp' => $seo ? $p['harita_ek'] : $p['harita'],
        'ads' => $seo ? $p['ads_paket'] : $p['ads'],
        'meta' => $seo ? $p['meta_paket'] : $p['meta'],
        'seodil' => $p['seo_dil'],
        'p1' => $p['paket'],
        'p2' => $p['yerel'],
        'web' => $hediye ? 0 : $p['web'],
        'dil' => $p['web_dil'],
        'mev' => $p['mevzuat'],
        'dd' => $p['denetim'],
        'cok' => $p['sube'],
        'on' => 0,
        default => null,
    };
}

/** Planın toplamı: [aylık, tek sefer]. */
function mx_toplam(array $plan, bool $hediye = false): array
{
    $ay = $tek = 0;
    foreach ($plan as $k) {
        if ((mx_veri('hizmet')[$k]['bi'] ?? '') === '/ay') {
            $ay += (int) mx_tutar($k, $plan, $hediye);
        } else {
            $tek += (int) mx_tutar($k, $plan, $hediye);
        }
    }

    return [$ay, $tek];
}

/** Fiyat satırı: tutar ve birim. */
function mx_fiyat_satir(string $k): array
{
    $h = mx_veri('hizmet')[$k] ?? ['bi' => ''];
    $t = mx_tutar($k);

    return ['f' => mx_tl($t), 'b' => $t === null ? '' : ($h['bi'] === '/ay' ? 'aylık, + KDV' : ($t > 0 ? 'tek sefer, + KDV' : '1 iş günü içinde'))];
}
