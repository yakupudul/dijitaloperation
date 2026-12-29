<?php
defined('ABSPATH') || exit;

/** Temayla gelen ilk içerik; panelden kaydedilen değer bunun yerine geçer. */
function b1t_ilk(string $dil): array
{
    static $b = [];
    $dil = $dil === 'tr' ? 'tr' : 'en';

    return $b[$dil] ?? $b[$dil] = (array) require B1T_YOL.'/veri/'.$dil.'.php';
}

function b1t_dil($yazi = null): string
{
    $d = $yazi && function_exists('pll_get_post_language') ? pll_get_post_language((int) $yazi) : '';
    if (! $d && function_exists('pll_current_language')) {
        $d = pll_current_language();
    }
    if (! $d) {
        $d = strpos(get_locale(), 'tr') === 0 ? 'tr' : 'en';
    }

    return $d === 'tr' ? 'tr' : 'en';
}

function b1t_terim_dil(int $terim): string
{
    $d = function_exists('pll_get_term_language') ? pll_get_term_language($terim) : '';

    return $d ? ($d === 'tr' ? 'tr' : 'en') : b1t_dil();
}

/** İki dilden sayfanın dilindekini verir. */
function b1t_sec(string $en, string $tr, string $dil = ''): string
{
    return ($dil ?: b1t_dil()) === 'tr' ? $tr : $en;
}

function b1t_sayfa_ilk(int $id): array
{
    return (array) (b1t_ilk(b1t_dil($id))[b1t_tur($id)] ?? []);
}

/** Önizlemede, kaydedilmemiş değişikliklerin durduğu kayıt */
function b1t_onizleme(int $id): int
{
    static $b = [];
    if (! $id || is_admin() || ! did_action('wp') || ! is_preview() || $id !== (int) get_queried_object_id()) {
        return 0;
    }
    if (! isset($b[$id])) {
        $o = isset($_GET['preview_nonce'], $_GET['preview_id']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['preview_nonce'])), 'post_preview_'.$id) ? wp_get_post_autosave($id, get_current_user_id()) : false;
        $b[$id] = $o ? (int) $o->ID : 0;
    }

    return $b[$id];
}

/** Sayfa alanının değeri: panelden kaydedilmişse o, değilse temayla gelen. */
function b1t_v(string $k, $id = null)
{
    $id = (int) ($id ?: get_queried_object_id());
    if (($o = b1t_onizleme($id)) && metadata_exists('post', $o, '_b1t_'.$k)) {
        return get_post_meta($o, '_b1t_'.$k, true);
    }
    if ($id && metadata_exists('post', $id, '_b1t_'.$k)) {
        return get_post_meta($id, '_b1t_'.$k, true);
    }

    return $id ? (b1t_sayfa_ilk($id)[$k] ?? '') : '';
}

function b1t_vl(string $k, $id = null): array
{
    $d = b1t_v($k, $id);

    return is_array($d) ? $d : [];
}

/** Kategori sayfasının değeri */
function b1t_k(string $k, int $terim)
{
    if (metadata_exists('term', $terim, '_b1t_'.$k)) {
        return get_term_meta($terim, '_b1t_'.$k, true);
    }

    return b1t_ilk(b1t_terim_dil($terim))['kategori'][$terim][$k] ?? '';
}

/** Dile bağlı ayar: üst ve alt bölüm, ürünler sayfası, ortak yazılar */
function b1t_o(string $k, string $dil = '')
{
    static $b = [];
    $dil = $dil ?: b1t_dil();
    if (! isset($b[$dil]) || is_admin()) {
        $b[$dil] = (array) get_option('b1t_ayar_'.$dil, []);
    }

    return array_key_exists($k, $b[$dil]) ? $b[$dil][$k] : (b1t_ilk($dil)['ayar'][$k] ?? '');
}

function b1t_ol(string $k, string $dil = ''): array
{
    $d = b1t_o($k, $dil);

    return is_array($d) ? $d : [];
}

function b1t_firma_ilk(): array
{
    return [
        'marka' => 'B1yangın', 'logo' => 293, 'logo_acik' => 96, 'telefon' => '+90 232 281 12 32',
        'adres1' => 'Yazıbaşı Mah. Gümaksan Sk. No:1', 'adres2' => 'Torbalı / İzmir / Türkiye', 'eposta' => 'info@b1yangin.com',
        'yol' => 'https://www.google.com/maps/place/B1+Yang%C4%B1n/@38.2300224,27.3020143,17z/data=!4m6!3m5!1s0x14b9601d5c455555:0xe3fd84e985ba9edc!8m2!3d38.2300224!4d27.3020143',
        'alan_en' => '12,000 m²', 'alan_tr' => '12.000 m²', 'katalog_en' => 699, 'katalog_tr' => 711,
        'linkedin' => 'https://www.linkedin.com/company/b1-fire-security-systems', 'instagram' => 'https://www.instagram.com/b1_yangin/',
        'youtube' => 'https://www.youtube.com/@b1yangin', 'x' => 'https://x.com/b1yangin',
        'alici_iletisim' => 'info@b1yangin.com', 'alici_kariyer' => 'info@b1yangin.com', 'gonderen' => 'email@kralsoftware.com',
        'paylas' => 761,
    ];
}

/** Bütün sayfalarda ortak firma bilgisi */
function b1t_f(string $k)
{
    static $b = null;
    if ($b === null || is_admin()) {
        $b = (array) get_option('b1t_ayar', []);
    }

    return array_key_exists($k, $b) ? $b[$k] : (b1t_firma_ilk()[$k] ?? '');
}

function b1t_renk_ilk(): array
{
    return ['ana' => '#ed1c24', 'koyu' => '#1c1c1c', 'koyu2' => '#2b2b2b', 'soluk' => '#6e6e6e', 'cizgi' => '#dadada', 'zemin' => '#f6f6f6'];
}

function b1t_renk(string $k): string
{
    $d = sanitize_hex_color((string) (((array) get_option('b1t_renk', []))[$k] ?? ''));

    return $d ?: b1t_renk_ilk()[$k];
}

function b1t_renk_css(): string
{
    $h = '';
    foreach (b1t_renk_ilk() as $k => $ilk) {
        if (($r = b1t_renk($k)) !== $ilk) {
            $h .= '--'.$k.':'.$r.';';
        }
    }

    return $h ? ':root{'.$h.'}' : '';
}

/* ---------------------------------------------------------------- yazı ve bağlantı */

/** Yazının içindeki kısa adlar firma bilgisiyle değişir. */
function b1t_yaz($s, string $dil = ''): string
{
    $s = is_scalar($s) ? (string) $s : '';
    if (strpos($s, '{') === false && strpos($s, '[b1_') === false) {
        return $s;
    }
    $dil = $dil ?: b1t_dil();

    return strtr($s, [
        '{tesis alanı}' => (string) b1t_f('alan_'.$dil), '[b1_tesis_alani]' => (string) b1t_f('alan_'.$dil),
        '{e-posta}' => (string) b1t_f('eposta'), '[b1_eposta]' => (string) b1t_f('eposta'),
        '{telefon}' => (string) b1t_f('telefon'), '{yıl}' => wp_date('Y'),
    ]);
}

function b1t_etiketler(): array
{
    return ['a' => ['href' => true, 'target' => true, 'rel' => true], 'b' => [], 'strong' => [], 'em' => [], 'i' => [], 'br' => [], 'sup' => [], 'sub' => []];
}

/** Tek satırlık yazı: vurgu ve bağlantı dışında etiket kalmaz, satır sonları korunur. */
function b1t_t($s, string $dil = ''): string
{
    $s = wp_kses(b1t_yaz($s, $dil), b1t_etiketler());
    $s = preg_replace_callback('/<a\s[^>]*href="([^"]*)"/i', function ($m) {
        return str_replace('"'.$m[1].'"', '"'.esc_url(b1t_link(html_entity_decode($m[1]))).'"', $m[0]);
    }, $s);
    $s = str_replace('target="_blank"', 'target="_blank" rel="noopener"', preg_replace('/\srel="[^"]*"/', '', (string) $s));

    return nl2br(trim((string) $s), false);
}

/** Çok paragraflı yazı */
function b1t_zengin($s, string $dil = ''): string
{
    $s = wp_kses_post(b1t_yaz($s, $dil));

    return (string) preg_replace_callback('/href="(\/[^"]*)"/', function ($m) {
        return 'href="'.esc_url(b1t_link($m[1])).'"';
    }, wpautop($s));
}

/** Panelde yazılan bağlantıyı tam adrese çevirir. */
function b1t_link($s, string $dil = ''): string
{
    $s = trim(is_scalar($s) ? (string) $s : '');
    if ($s === '') {
        return '';
    }
    $dil = $dil ?: b1t_dil();
    if ($s === '{katalog}') {
        return (string) wp_get_attachment_url((int) b1t_f('katalog_'.$dil));
    }
    if ($s === '{telefon}') {
        return b1t_tel();
    }
    if ($s === '{e-posta}') {
        return 'mailto:'.antispambot((string) b1t_f('eposta'));
    }
    if ($s[0] === '/' && ($s[1] ?? '') !== '/') {
        return untrailingslashit((string) get_option('home')).$s;
    }

    return $s;
}

function b1t_tel(string $no = ''): string
{
    return 'tel:'.preg_replace('/[^0-9+]/', '', $no ?: (string) b1t_f('telefon'));
}

/** Bağlantının açılış bilgisi: site dışı adresler ve belgeler yeni sekmede açılır. */
function b1t_hedef(string $u): string
{
    $dis = preg_match('#^https?://#i', $u) && strcasecmp((string) wp_parse_url($u, PHP_URL_HOST), (string) wp_parse_url(home_url(), PHP_URL_HOST)) !== 0;

    return $dis || preg_match('/\.(pdf|docx?|xlsx?)(\?|$)/i', $u) ? ' target="_blank" rel="noopener"' : '';
}

/** Adresin yolu: iki bağlantının aynı sayfayı gösterip göstermediği bununla karşılaştırılır. */
function b1t_yol(string $u): string
{
    $y = (string) wp_parse_url($u, PHP_URL_PATH);

    return '/'.trim(rawurldecode($y), '/');
}

add_shortcode('b1_tesis_alani', function () {
    return esc_html((string) b1t_f('alan_'.b1t_dil()));
});
add_shortcode('b1_eposta', function () {
    return esc_html((string) b1t_f('eposta'));
});
