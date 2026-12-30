<?php
defined('ABSPATH') || exit;

/*
 * Vitrin: hizmetler, fiyatlar ve kampanya diğer sitelere buradan verilir. Kaynak Moximu ayarları, adres
 * /wp-json/moximu/v1/vitrin. Yalnız okunur ve herkese açıktır.
 */
function mx_vitrin(): array
{
    $p = mx_fiyatlar();
    $duz = static fn (string $v): string => str_replace("\u{00A0}", ' ', html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $txt = static fn ($v): string => trim($duz(wp_strip_all_tags(mx_fiyat_tokens((string) $v))));
    $abs = static function ($v): string {
        $v = trim((string) $v);
        if ($v === '') {
            return home_url('/');
        }

        return str_starts_with($v, 'http') ? $v : home_url($v[0] === '/' ? $v : '/'.$v);
    };

    $kampanya = null;
    $k = mx_kampanya();
    if ($k) {
        $kampanya = [
            'etiket' => $txt($k['etiket'] ?? ''),
            'baslik' => $txt($k['baslik'] ?? ''),
            'metin' => $txt($k['metin'] ?? ''),
            'buton' => $txt($k['buton'] ?? '') ?: 'İnceleyin',
            'url' => $abs($k['baglanti'] ?? '/fiyatlar/'),
            'bitis' => gmdate('c', (int) $k['ts']),
            'bitis_metin' => mx_kampanya_tarih(),
        ];
    }

    $row = static fn (string $kod, string $ad, string $metin, ?int $fiyat, string $birim, string $url, ?int $sonra = null): array => [
        'kod' => $kod,
        'ad' => $ad,
        'metin' => $metin,
        'fiyat' => $fiyat,
        'fiyat_metin' => $fiyat ? $duz(mx_tl($fiyat)) : '',
        'sonra' => $kampanya && ! isset($k['yil']) && $sonra && $sonra > (int) $fiyat ? $sonra : null,
        'birim' => $birim,
        'url' => home_url($url),
    ];

    return [
        'marka' => 'Moximu',
        'kdv' => 'Fiyatlara KDV eklenir.',
        'kampanya' => $kampanya,
        'hizmetler' => [
            $row('paket', 'SEO + Google İşletme Profili', 'Hem Google aramasında hem haritada. Çoğu klinik için doğru başlangıç.', $p['paket'], 'ay', '/fiyatlar/', $p['paket_sonra']),
            $row('saglik_turizmi', 'Sağlık turizmi paketi', 'Yurt dışından hasta için çok dilli sayfalar, arama ve reklam.', null, '', '/fiyatlar/saglik-turizmi-paketi/'),
            $row('yerel', 'SEO, harita ve reklam paketi', 'Dört kanal birlikte: arama, harita, Google ve Instagram reklamı.', $p['yerel'], 'ay', '/fiyatlar/yerel-klinik-paketi/', $p['yerel_sonra']),
            $row('seo', 'Klinik SEO', 'Google aramalarında tedavi ve ilçe sayfalarıyla görünürlük.', $p['seo'], 'ay', '/hizmetlerimiz/klinik-seo/', $p['seo_sonra']),
            $row('harita', 'Google İşletme Profili', 'Haritadaki işletme kaydınızın düzenli bakımı, şube başına.', $p['harita'], 'ay', '/hizmetlerimiz/google-isletme-profili/'),
            $row('ads', 'Google Ads yönetimi', 'Reklam bütçesi ayrıdır.', $p['ads'], 'ay', '/hizmetlerimiz/google-ads/'),
            $row('meta', 'Instagram ve Facebook reklamı', 'Reklam bütçesi ayrıdır.', $p['meta'], 'ay', '/hizmetlerimiz/instagram-facebook-reklamlari/'),
            $row('web', 'Klinik web sitesi', 'Hekim ve tedavi sayfaları, randevu formu, WhatsApp ve ölçüm kurulumu dahil.', $p['web'], 'tek sefer', '/hizmetlerimiz/klinik-web-sitesi/'),
        ],
        'fiyatlar' => array_map('intval', array_intersect_key($p, array_flip(['paket', 'seo', 'seo_dil', 'harita', 'ads', 'ads_paket', 'meta', 'meta_paket', 'web', 'web_dil']))),
        'analiz' => [
            'baslik' => 'Ücretsiz klinik analizi',
            'metin' => 'Sitenizi ve Google İşletme Profilinizi inceleyip bulguları WhatsApp’tan iletiyoruz.',
            'url' => home_url('/ucretsiz-klinik-analizi/'),
        ],
        'iletisim' => [
            'telefon' => '0538 861 02 88',
            'whatsapp' => '905388610288',
            'whatsapp_url' => mx_wa_url(),
            'site' => home_url('/'),
            'fiyatlar' => home_url('/fiyatlar/'),
        ],
        'guncel' => gmdate('c'),
    ];
}

add_action('rest_api_init', static function (): void {
    register_rest_route('moximu/v1', '/vitrin', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => static function () {
            $res = new WP_REST_Response(mx_vitrin());
            $res->header('Cache-Control', 'public, max-age=600');
            $res->header('Access-Control-Allow-Origin', '*');

            return $res;
        },
    ]);
});
