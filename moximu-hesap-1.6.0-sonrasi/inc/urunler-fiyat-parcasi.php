<?php
/** moximu.com'daki hizmet fiyatları (TL, KDV hariç), bir saat saklanır. Ulaşılamazsa son okunan değerler kullanılır. */
function mx_moximu_fiyatlar()
{
    static $v = null;
    if ($v !== null) {
        return $v;
    }
    $ilk = ['paket' => 14000, 'seo' => 12000, 'seo_dil' => 4000, 'harita' => 6000, 'ads' => 9000, 'ads_paket' => 6000,
        'meta' => 9000, 'meta_paket' => 6000, 'web' => 30000, 'web_dil' => 8000];
    $v = get_transient('mx_moximu_fiyat');
    if (is_array($v)) {
        return $v = array_intersect_key($v, $ilk) + $ilk;
    }
    $v = array_intersect_key((array) get_option('mx_moximu_fiyat_son', []), $ilk) + $ilk;
    $tamam = false;
    $r = wp_remote_get('https://www.moximu.com/wp-json/moximu/v1/vitrin', ['timeout' => 4]);
    if (! is_wp_error($r) && (int) wp_remote_retrieve_response_code($r) === 200) {
        $y = json_decode((string) wp_remote_retrieve_body($r), true);
        foreach (array_keys($ilk) as $ad) {
            $tutar = (int) ($y['fiyatlar'][$ad] ?? 0);
            if ($tutar > 0) {
                $v[$ad] = $tutar;
                $tamam = true;
            }
        }
    }
    if ($tamam) {
        update_option('mx_moximu_fiyat_son', $v, false);
    }
    set_transient('mx_moximu_fiyat', $v, $tamam ? HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS);

    return $v;
}

/** Aylık hizmetler: talep paneldeki "Bu planı Moximu uygulasın" kutusundan gelir, sepete girmez. */
function mx_ayliklar()
{
    $f = array_map('mx_tl', mx_moximu_fiyatlar());

    return [
        ['Klinik SEO ve Google İşletme Profili yönetimi', 'Aylık, taahhütsüz', $f['paket'], '/ ay'],
        ['Klinik SEO', 'Ek dil '.$f['seo_dil'].' / ay', $f['seo'], '/ ay'],
        ['Google İşletme Profili yönetimi', 'Tek şube', $f['harita'], '/ ay'],
        ['Google Ads yönetimi', 'Paketle birlikte '.$f['ads_paket'].'. Reklam bütçesi klinik tarafından ödenir.', $f['ads'], '/ ay'],
        ['Meta reklam yönetimi', 'Paketle birlikte '.$f['meta_paket'].'. Reklam bütçesi klinik tarafından ödenir.', $f['meta'], '/ ay'],
        ['Web sitesi', 'Tek dil. Ek dil '.$f['web_dil'].'.', $f['web'], ''],
    ];
}
