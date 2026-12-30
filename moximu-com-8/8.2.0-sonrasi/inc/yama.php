<?php
defined('ABSPATH') || exit;

// Mesaj kutusu olan sayfalarda alttaki çubuk.
add_action('wp_footer', static function (): void {
    $yol = MX_DIR.'/assets/alt-cubuk.js';
    if (is_file($yol)) {
        echo '<script src="'.esc_url(MX_URI.'/assets/alt-cubuk.js?ver='.filemtime($yol)).'" defer></script>';
    }
}, 30);

// Sağlık reklam ajansı sayfasının ilk ekran cümlesi.
add_action('init', static function (): void {
    $giris = 'Klinikler, hastaneler ve hekimler için tanıtım yönetmeliğine uygun reklam. Google, Instagram, Google İşletme Profili ve web sitesi tek planda yürür.';
    if (get_post_type(3103) === 'page' && get_post_meta(3103, '_mx_giris', true) !== $giris) {
        update_post_meta(3103, '_mx_giris', $giris);
    }
}, 20);

// [mx_ikon ad="ok"]: sayfa metnindeki çizgi ikon. Düzenleyici çizimi sildiği için metinde kısa kod durur.
add_shortcode('mx_ikon', static function ($atts): string {
    $ad = sanitize_key((string) (((array) $atts)['ad'] ?? ''));

    return isset(mx_veri('ikon')[$ad]) ? mx_ic($ad) : '';
});

/*
 * Klinik SEO sayfasının ilk ekranı. Bir kez yazılır; sonrası sayfanın "İlk ekran" kutusundan düzenlenir.
 * Önceki başlık ve cümle _mx_ilk_ekran_onceki alanında durur.
 */
add_action('init', static function (): void {
    if (get_option('mx_klinik_seo_ilk_ekran') === '1' || get_post_type(64) !== 'page') {
        return;
    }
    update_post_meta(64, '_mx_ilk_ekran_onceki', ['_mx_h1' => get_post_meta(64, '_mx_h1', true), '_mx_giris' => get_post_meta(64, '_mx_giris', true)]);
    update_post_meta(64, '_mx_h1', 'Klinik SEO ve GEO ajansı');
    update_post_meta(64, '_mx_giris', 'Moximu; klinik, poliklinik, muayenehane ve diş hekimlerine özel SEO hizmeti veren bir ajanstır. Hastanın Google’da ve yapay zekâ yanıtlarında kliniğinizi görmesi için çalışır.');
    update_option('mx_klinik_seo_ilk_ekran', '1');
}, 20);

// Klinik SEO sayfasının hizmet kaydı: açıklama ve aynı hizmetin öteki adları.
add_filter('seopress_schemas_graph', static function ($L) {
    if (! is_array($L) || ! is_page(64)) {
        return $L;
    }
    foreach ($L as $i => $d) {
        if (($d['@type'] ?? '') === 'Service') {
            $L[$i] = array_merge($d, [
                'name' => 'Klinik SEO ve GEO hizmeti',
                'alternateName' => ['Medikal SEO', 'Sağlık SEO', 'Kliniklere özel SEO hizmeti'],
                'description' => mx_duz((string) get_post_meta(64, '_mx_giris', true)),
            ]);
        }
    }

    return $L;
}, 20);

// Telefonun alt menüsü: sütunlar yazının enine göre açılır, "SEO ve GEO" dar ekranda da tek satırda kalır.
add_action('wp_enqueue_scripts', static function (): void {
    wp_add_inline_style('moximu', '@media(max-width:680px){.ab{display:flex;align-items:flex-end}.ab>a{flex:1 1 auto;white-space:nowrap}}@media(max-width:340px){.ab>a{letter-spacing:-.03em}}');
}, 110);
