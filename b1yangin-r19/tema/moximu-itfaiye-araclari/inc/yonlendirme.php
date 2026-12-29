<?php
defined('ABSPATH') || exit;

/** Kendi sayfası olmayan üst kategoriler; ürünler sayfasına gider. */
function b1t_ust_terimler(): array
{
    return [6, 34];
}

/** Kullanılmayan eski kategoriler */
function b1t_kapali_terimler(): array
{
    static $b = null;
    if ($b === null) {
        $b = b1t_ust_terimler();
        $acik = array_merge(array_keys(b1t_ilk('en')['kategori']), array_keys(b1t_ilk('tr')['kategori']));
        foreach (get_terms(['taxonomy' => 'product_category', 'hide_empty' => false, 'lang' => '', 'fields' => 'all']) ?: [] as $t) {
            if ($t instanceof WP_Term && ! $t->count && ! in_array($t->term_id, $acik, true) && ! metadata_exists('term', $t->term_id, '_b1t_tablolar') && ! metadata_exists('term', $t->term_id, '_b1t_slayt') && ! metadata_exists('term', $t->term_id, '_b1t_gorsel')) {
                $b[] = $t->term_id;
            }
        }
        $b = array_values(array_unique($b));
    }

    return $b;
}

/** Sayfası olan kategoriler */
function b1t_acik_terimler(): array
{
    $l = get_terms(['taxonomy' => 'product_category', 'hide_empty' => false, 'fields' => 'ids', 'lang' => '']);
    $l = is_array($l) ? array_values(array_diff(array_map('intval', $l), b1t_kapali_terimler())) : [];

    return $l ?: [0];
}

/** Eski adresler ve bugün gittikleri kategori */
function b1t_eski_adresler(): array
{
    return [
        '/products/light-duty-rapid-intervention-trucks' => 17, '/products/pickup-rapid-intervention-trucks' => 17, '/products/rapid-intervention-vehicle' => 17,
        '/products/municipal-fire-trucks' => 19, '/products/municipal-type-fire-trucks' => 19, '/products/pumpers' => 18,
        '/products/aerial-ladders' => 20, '/products/hydraulic-platforms' => 20, '/products/hydraulic-turntable-ladders' => 20,
        '/products/hazmat-response-vehicle' => 121, '/products/industrial-water-tender-4x2' => 125, '/products/industrial-water-tender-6x4' => 125, '/products/industrial-water-tender-8x4' => 125,
        '/products/tanker-type-firefighting-vehicle' => 129, '/products/stratus' => 7, '/products/stratus-pb' => 7, '/products/cumulus' => 7,
        '/products/hose-reel-systems' => 7, '/products/hr1' => 7, '/products/hr1-e' => 7,
        '/tr/products/hafif-sinif-hizli-mudahale-araclari' => 56, '/tr/products/pickup-tipi-hizli-mudahale-araclari' => 56, '/tr/products/hizli-mudahale-araci-riv' => 56,
        '/tr/products/belediye-itfaiye-araclari' => 37, '/tr/products/belediye-tipi-itfaiye-araclari' => 37, '/tr/products/pompali-itfaiye-araclari' => 46,
        '/tr/products/hidrolik-merdivenler' => 51, '/tr/products/hidrolik-platformlu-itfaiye-araclari' => 51, '/tr/products/hidrolik-doner-merdivenli-itfaiye-araclari' => 51,
        '/tr/products/tehlikeli-madde-mudahale-araci-hazmat' => 123, '/tr/products/endustriyel-su-ikmal-araci-4x2' => 127, '/tr/products/endustriyel-su-ikmal-araci-6x4' => 127, '/tr/products/endustriyel-su-ikmal-araci-8x4' => 127,
        '/tr/products/su-tankeri-tipi-itfaiye-araci' => 131, '/tr/products/stratus-tr' => 61, '/tr/products/stratus-pb-tr' => 61, '/tr/products/cumulus-tr' => 61,
        '/tr/products/cikrik-sistemleri' => 61, '/tr/products/hr1-tr' => 61, '/tr/products/hr1-e-tr' => 61,
        '/product-category/fire-trucks/industrial-vehicles/tanker-vehicles' => 129, '/product-category/fire-trucks/industrial-vehicles/fire-tankers' => 129,
        '/services' => 'urunler-en', '/tr/services' => 'urunler-tr',
    ];
}

function b1t_istek_yolu(): string
{
    $y = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $kok = (string) wp_parse_url((string) get_option('home'), PHP_URL_PATH);
    if ($kok !== '' && strpos($y, $kok) === 0) {
        $y = substr($y, strlen($kok));
    }

    return '/'.trim(rawurldecode($y), '/');
}

/** Açılan sayfanın tam adresi */
function b1t_istek_adresi(): string
{
    return untrailingslashit((string) get_option('home')).b1t_istek_yolu();
}

function b1t_yonlendir(string $adres): void
{
    if ($adres !== '' && b1t_yol($adres) !== b1t_yol(b1t_istek_adresi())) {
        wp_safe_redirect($adres, 301);
        exit;
    }
}

function b1t_urunler_adresi(string $dil): string
{
    return untrailingslashit((string) get_option('home')).($dil === 'tr' ? '/tr/products/' : '/products/');
}

add_action('template_redirect', function () {
    if (is_admin() || is_preview() || is_feed()) {
        return;
    }
    $hedef = b1t_eski_adresler()[b1t_istek_yolu()] ?? null;
    if ($hedef !== null && ! is_singular('product')) {
        if (is_string($hedef)) {
            b1t_yonlendir(b1t_urunler_adresi(substr($hedef, -2)));
        } elseif (! is_wp_error($u = get_term_link($hedef, 'product_category'))) {
            b1t_yonlendir($u);
        }
    }
    if (is_tax('product_category')) {
        $t = get_queried_object();
        if ($t instanceof WP_Term) {
            if (in_array($t->term_id, b1t_ust_terimler(), true)) {
                b1t_yonlendir(b1t_urunler_adresi(b1t_terim_dil($t->term_id)));
            } elseif (in_array($t->term_id, b1t_kapali_terimler(), true)) {
                $u = $t->parent && ! in_array($t->parent, b1t_kapali_terimler(), true) ? get_term_link($t->parent, 'product_category') : b1t_urunler_adresi(b1t_terim_dil($t->term_id));
                b1t_yonlendir(is_wp_error($u) ? b1t_urunler_adresi('en') : $u);
            } elseif (! is_wp_error($u = get_term_link($t)) && ! is_paged()) {
                b1t_yonlendir($u);
            }
        }
    }
    if (is_category() || is_tag() || is_date() || is_author() || is_attachment()) {
        $h = (int) get_option('page_for_posts');
        $h = $h && function_exists('pll_get_post') ? (int) (pll_get_post($h) ?: $h) : $h;
        if (is_attachment()) {
            b1t_yonlendir((string) wp_get_attachment_url(get_queried_object_id()));
        }
        b1t_yonlendir($h ? (string) get_permalink($h) : home_url('/'));
    }
}, 0);
