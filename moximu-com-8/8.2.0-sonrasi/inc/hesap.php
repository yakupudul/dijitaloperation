<?php
defined('ABSPATH') || exit;

/*
 * hesap.moximu.com bağlantısı: denetim fiyatları oradaki ürünlerden okunur (1 saat saklanır), ücretsiz ön değerlendirme
 * başvurusu orada tamamlanır, müşteri girişi oraya gider.
 */
const MX_HESAP = 'https://www.hesap.moximu.com';

function mx_hesap_url(string $yol, string $kaynak = ''): string
{
    return MX_HESAP.$yol.($kaynak !== '' ? '?kaynak='.rawurlencode($kaynak) : '');
}

/** Ziyaretçinin bulunduğu sayfa, hesap tarafında kaynağı göstermek için. */
function mx_kaynak(): string
{
    $yol = trim((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');

    return mb_substr((string) preg_replace('/[^a-z0-9\/_-]/i', '', $yol), 0, 100) ?: 'ana-sayfa';
}

/** Denetim fiyatları (TL, KDV hariç). Hesap sitesine ulaşılamazsa son bilinen değerler kullanılır. */
function mx_denetim_fiyatlar(): array
{
    static $v = null;
    if ($v !== null) {
        return $v;
    }
    $v = ['mevzuat' => 3000, 'denetim' => 9000, 'sube' => 18000];
    $c = get_transient('mx_denetim_fiyat_2027');
    if (is_array($c)) {
        return $v = array_intersect_key($c, $v) + $v;
    }
    $tamam = false;
    $r = wp_remote_get(MX_HESAP.'/wp-json/wc/store/v1/products?per_page=20', ['timeout' => 4]);
    if (! is_wp_error($r) && (int) wp_remote_retrieve_response_code($r) === 200) {
        foreach ((array) json_decode((string) wp_remote_retrieve_body($r), true) as $urun) {
            $sku = is_array($urun) ? (string) ($urun['sku'] ?? '') : '';
            $tutar = is_array($urun) ? (int) ($urun['prices']['price'] ?? 0) : 0;
            if (isset($v[$sku]) && $tutar > 0) {
                $v[$sku] = (int) round($tutar / (10 ** (int) ($urun['prices']['currency_minor_unit'] ?? 0)));
                $tamam = true;
            }
        }
    }
    set_transient('mx_denetim_fiyat_2027', $v, $tamam ? HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS);

    return $v;
}
