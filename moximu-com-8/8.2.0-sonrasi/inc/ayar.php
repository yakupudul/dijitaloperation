<?php
defined('ABSPATH') || exit;

/*
 * Moximu ayarları: telefon, talep e-postası, adres, ölçüm kodları, fiyatlar ve kampanya. Değerler seçenek tablosunda
 * "options_<alan>" adıyla durur; temanın kendi ayar ekranı (Ayarlar menüsünün altında) bunları okur ve yazar.
 */
function mx_ayar(string $ad, string $yoksa = ''): string
{
    static $hazir = false;
    if (! $hazir && function_exists('wp_prime_option_caches')) {
        $hazir = true;
        $adlar = [];
        foreach (mx_ayar_alanlari() as $alanlar) {
            foreach (array_keys($alanlar) as $alan) {
                $adlar[] = 'options_'.$alan;
            }
        }
        wp_prime_option_caches($adlar);
    }
    $deger = get_option('options_'.$ad, '');

    return is_scalar($deger) && trim((string) $deger) !== '' ? trim((string) $deger) : $yoksa;
}

function mx_telefon(): string
{
    return mx_ayar('telefon', '+90 538 861 02 88');
}

function mx_talep_eposta(): string
{
    return mx_ayar('talep_eposta', 'info@moximu.com');
}

function mx_ayar_alanlari(): array
{
    return [
        'İletişim' => [
            'telefon' => ['Telefon', 'text', '+90 538 861 02 88'],
            'talep_eposta' => ['Taleplerin geleceği e-posta', 'email', 'info@moximu.com'],
            'adres' => ['Adres', 'text', ''],
        ],
        'Aylık hizmet fiyatları (TL, KDV hariç)' => [
            'fiyatlar_seo' => ['Klinik SEO', 'number', '12000'],
            'fiyatlar_harita' => ['Google Harita kaydı, tek başına', 'number', '6000'],
            'fiyatlar_paket' => ['SEO ve harita kaydı birlikte', 'number', '14000'],
            'fiyatlar_ads' => ['Google Ads, tek başına', 'number', '9000'],
            'fiyatlar_ads_paket' => ['Google Ads, SEO ile birlikte', 'number', '6000'],
            'fiyatlar_meta' => ['Instagram ve Facebook reklamı, tek başına', 'number', '9000'],
            'fiyatlar_meta_paket' => ['Instagram ve Facebook reklamı, SEO ile birlikte', 'number', '6000'],
            'fiyatlar_seo_dil' => ['Ek dil için SEO', 'number', '4000'],
        ],
        'Tek seferlik fiyatlar (TL, KDV hariç)' => [
            'fiyatlar_web' => ['Klinik web sitesi', 'number', '30000'],
            'fiyatlar_web_dil' => ['Siteye ek dil', 'number', '8000'],
        ],
        'Kampanya sonrası fiyatlar' => [
            'fiyatlar_seo_sonra' => ['Klinik SEO', 'number', '15000'],
            'fiyatlar_paket_sonra' => ['SEO ve harita kaydı', 'number', '18000'],
            'fiyatlar_yerel_sonra' => ['SEO, harita ve reklam paketi', 'number', '32000'],
        ],
        'Kampanya' => [
            'kampanya_aktif' => ['Kampanya yayında', 'checkbox', ''],
            'kampanya_etiket' => ['Kısa etiket', 'text', ''],
            'kampanya_baslik' => ['Başlık', 'text', ''],
            'kampanya_metin' => ['Metin', 'textarea', ''],
            'kampanya_buton' => ['Düğme yazısı', 'text', ''],
            'kampanya_baglanti' => ['Bağlantı', 'text', '/fiyatlar/'],
            'kampanya_bitis' => ['Bitiş (yıl-ay-gün saat:dakika:saniye)', 'text', '2026-12-31 23:59:59'],
            'hediye_bitis' => ['Site hediyesinin son günü; kampanya bitse de o güne kadar sürer, boşsa kampanyayla biter', 'text', '2027-12-31 23:59:59'],
        ],
        'Google İş Ortağı' => [
            'partner_rozeti' => ['Rozet sitede görünsün (statü düşerse işareti kaldırın)', 'checkbox', '1'],
        ],
        'Ölçüm' => [
            'gtm_id' => ['Google Tag Manager', 'text', 'GTM-XXXXXXX'],
            'clarity_id' => ['Microsoft Clarity', 'text', ''],
            'meta_pixel_id' => ['Meta piksel', 'text', ''],
        ],
    ];
}

add_action('admin_menu', static function (): void {
    add_menu_page('Moximu ayarları', 'Moximu ayarları', 'manage_options', 'moximu-ayarlari', 'mx_ayar_ekrani', 'dashicons-admin-settings', 59);
});

function mx_ayar_ekrani(): void
{
    if (! current_user_can('manage_options')) {
        return;
    }
    if (isset($_POST['mx_ayar_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mx_ayar_nonce'])), 'mx_ayar')) {
        $gelen = isset($_POST['mx']) && is_array($_POST['mx']) ? wp_unslash($_POST['mx']) : [];
        foreach (mx_ayar_alanlari() as $alanlar) {
            foreach ($alanlar as $ad => [, $tur]) {
                $deger = isset($gelen[$ad]) && is_scalar($gelen[$ad]) ? (string) $gelen[$ad] : '';
                $deger = match ($tur) {
                    'number' => preg_replace('/\D/', '', $deger),
                    'checkbox' => $deger === '1' ? '1' : '0',
                    'email' => sanitize_email($deger),
                    'textarea' => sanitize_textarea_field($deger),
                    default => sanitize_text_field($deger),
                };
                update_option('options_'.$ad, $deger, false);
            }
        }
        echo '<div class="notice notice-success"><p>Ayarlar kaydedildi.</p></div>';
    }
    echo '<div class="wrap"><h1>Moximu ayarları</h1><form method="post">';
    wp_nonce_field('mx_ayar', 'mx_ayar_nonce');
    foreach (mx_ayar_alanlari() as $grup => $alanlar) {
        echo '<h2>'.esc_html($grup).'</h2><table class="form-table" role="presentation"><tbody>';
        foreach ($alanlar as $ad => [$yazi, $tur, $ornek]) {
            $deger = (string) get_option('options_'.$ad, $tur === 'checkbox' ? $ornek : '');
            $id = 'mx_'.$ad;
            echo '<tr><th scope="row"><label for="'.esc_attr($id).'">'.esc_html($yazi).'</label></th><td>';
            if ($tur === 'textarea') {
                echo '<textarea class="large-text" rows="3" id="'.esc_attr($id).'" name="mx['.esc_attr($ad).']">'.esc_textarea($deger).'</textarea>';
            } elseif ($tur === 'checkbox') {
                echo '<input type="checkbox" id="'.esc_attr($id).'" name="mx['.esc_attr($ad).']" value="1"'.checked($deger, '1', false).'>';
            } else {
                echo '<input class="regular-text" type="'.esc_attr($tur).'" id="'.esc_attr($id).'" name="mx['.esc_attr($ad).']" value="'.esc_attr($deger).'" placeholder="'.esc_attr($ornek).'">';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
    submit_button('Kaydet');
    echo '</form></div>';
}
