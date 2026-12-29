<?php
defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    add_menu_page('Site düzenleme', 'Site düzenleme', B1T_YETKI, 'b1t', 'b1t_genel_ekran', 'dashicons-edit-page', 3);
    add_submenu_page('b1t', 'Site düzenleme', 'Bütün sayfalar', B1T_YETKI, 'b1t', 'b1t_genel_ekran');
}, 8);

/** Kaydın iki dildeki düzenleme ve görme bağlantıları */
function b1t_iki_dil(int $id, string $tur = 'page'): array
{
    $l = [];
    foreach (['en', 'tr'] as $dil) {
        if ($tur === 'term') {
            $b = function_exists('pll_get_term') ? (int) pll_get_term($id, $dil) : (b1t_terim_dil($id) === $dil ? $id : 0);
            $u = $b ? get_term_link($b, 'product_category') : '';
            $l[$dil] = $b ? [(string) get_edit_term_link($b, 'product_category'), is_string($u) ? $u : ''] : ['', ''];
        } else {
            $b = function_exists('pll_get_post') ? (int) pll_get_post($id, $dil) : (b1t_dil($id) === $dil ? $id : 0);
            $l[$dil] = $b ? [(string) get_edit_post_link($b, 'raw'), get_post_status($b) === 'publish' ? (string) get_permalink($b) : ''] : ['', ''];
        }
    }

    return $l;
}

function b1t_genel_satir(string $ad, array $diller, string $not = ''): string
{
    $h = '<tr><th scope="row">'.esc_html($ad).($not !== '' ? '<span>'.esc_html($not).'</span>' : '').'</th>';
    foreach ($diller as [$duzenle, $gor]) {
        $h .= '<td>'.($duzenle !== '' ? '<a class="button" href="'.esc_url($duzenle).'">Düzenle</a>' : '').($gor !== '' ? ' <a href="'.esc_url($gor).'" target="_blank">Gör</a>' : '').'</td>';
    }

    return $h.'</tr>';
}

function b1t_genel_ekran(): void
{
    $sira = ['ana' => ['Ana sayfa', ''], 'kurumsal' => ['Kurumsal', 'Alt sayfalardaki yönlendirme kartları da buradan'], 'hakkimizda' => ['Hakkımızda', ''], 'misyon' => ['Misyon ve Vizyon', ''], 'kariyer' => ['Kariyer', 'Başvuru formunun soruları dahil'], 'haberler' => ['Haberler sayfası', 'Sayfanın başı; haberlerin kendisi aşağıda'], 'iletisim' => ['İletişim', 'Form soruları ve harita dahil'], 'kvkk' => ['KVKK', 'Belgeler'], 'sade' => ['', '']];
    $sayfa = [];
    $gorulen = [];
    foreach (get_posts(['post_type' => 'page', 'post_status' => ['publish', 'draft', 'private'], 'posts_per_page' => 200, 'orderby' => 'ID', 'order' => 'ASC', 'lang' => '', 'no_found_rows' => true]) as $y) {
        if (isset($gorulen[$y->ID])) {
            continue;
        }
        $l = b1t_iki_dil($y->ID);
        foreach (function_exists('pll_get_post_translations') ? pll_get_post_translations($y->ID) : [$y->ID] as $p) {
            $gorulen[(int) $p] = 1;
        }
        $tur = b1t_tur($y);
        $sayfa[$tur][] = b1t_genel_satir($sira[$tur][0] ?? '' ?: $y->post_title, $l, $sira[$tur][1] ?? '');
    }
    $h = '';
    foreach ($sira as $tur => $x) {
        $h .= implode('', $sayfa[$tur] ?? []);
    }
    $kat = '';
    foreach (b1t_acik_terimler() as $t) {
        if (b1t_terim_dil($t) === 'en' || ! function_exists('pll_get_term') || ! pll_get_term($t, 'en')) {
            $terim = get_term($t, 'product_category');
            $trt = function_exists('pll_get_term') ? (int) pll_get_term($t, 'tr') : 0;
            $tr = $trt ? get_term($trt, 'product_category') : null;
            $kat .= b1t_genel_satir($tr instanceof WP_Term ? $tr->name : $terim->name, b1t_iki_dil($t, 'term'), $tr instanceof WP_Term ? $terim->name : '');
        }
    }
    $haber = '';
    foreach (get_posts(['post_type' => 'post', 'post_status' => ['publish', 'draft', 'future'], 'posts_per_page' => 12, 'lang' => 'en', 'no_found_rows' => true]) as $y) {
        $haber .= b1t_genel_satir($y->post_title.($y->post_status === 'publish' ? '' : ' (yayında değil)'), b1t_iki_dil($y->ID));
    }
    $ortak = '';
    foreach (b1t_ayar_ekranlari() as $k => [$ad, $dilli]) {
        $not = ['firma' => 'Telefon, adres, e-posta, kataloglar, sosyal medya, formların gideceği adres', 'ust-alt' => 'Üstteki düğme ve sayfaların altındaki bölüm', 'urunler' => 'Ürün kartları ve kategorilerin ortak düğmeleri', 'ortak' => 'Kuruluş yazısı, haber ve form yazıları, sayfa bulunamadı ekranı', 'arama' => 'Ürünler sayfasının Google’daki başlığı ve açıklaması', 'renk' => 'Kırmızı, koyu zemin, yazı ve çizgi renkleri'][$k] ?? '';
        $ortak .= $dilli ? b1t_genel_satir($ad, [[b1t_ayar_adresi($k, 'en'), ''], [b1t_ayar_adresi($k, 'tr'), '']], $not)
            : '<tr><th scope="row">'.esc_html($ad).'<span>'.esc_html($not).'</span></th><td colspan="2"><a class="button" href="'.esc_url(b1t_ayar_adresi($k)).'">Düzenle</a></td></tr>';
    }
    $menu = get_theme_mod('nav_menu_locations', []);
    $pll = function_exists('PLL') && is_object(PLL()) && isset(PLL()->options) ? (array) (PLL()->options['nav_menus'][get_option('stylesheet')]['ust'] ?? []) : [];
    $ortak .= b1t_genel_satir('Üst menü', array_map(function ($d) use ($pll, $menu) {
        $m = (int) ($pll[$d] ?? ($d === 'en' ? ($menu['ust'] ?? 0) : 0));

        return $m && current_user_can('edit_theme_options') ? [admin_url('nav-menus.php?action=edit&menu='.$m), ''] : ['', ''];
    }, ['en', 'tr']), 'Menüdeki sayfalar ve sırası');
    $tablo = function (string $ad, string $ic, string $ek = '') {
        echo '<section class="b1t-kutu"><h2>'.esc_html($ad).'</h2><table class="b1t-genel"><thead><tr><td></td><th scope="col">İngilizce</th><th scope="col">Türkçe</th></tr></thead><tbody>'.$ic.'</tbody></table>'.$ek.'</section>';
    };
    echo '<div class="wrap b1t-ayar"><h1>Site düzenleme</h1><p class="b1t-giris">Sitedeki her yazı, fotoğraf, tablo, düğme ve form buradan değişir. Değiştirmek istediğiniz sayfanın dilini seçin, alanı değiştirin ve kaydedin.</p><div class="b1t-iki">';
    echo '<div>';
    $tablo('Sayfalar', $h);
    $tablo('Haberler', $haber, '<p><a class="button button-primary" href="'.esc_url(admin_url('post-new.php')).'">Yeni haber ekle</a> <a class="button" href="'.esc_url(admin_url('edit.php')).'">Bütün haberler</a></p>');
    echo '</div><div>';
    $tablo('Ürün kategorileri', $kat);
    $tablo('Bütün sitede ortak olanlar', $ortak);
    echo '<section class="b1t-kutu"><h2>Kısa bilgiler</h2><ul class="b1t-bilgi"><li>Her kutunun altındaki “ilk haline getir” kutusunu işaretleyip kaydederseniz o bölüm temanın ilk haline döner.</li><li>Sayfa ve haberlerde sağdaki “Sürümler” bağlantısından eski bir kayda dönebilirsiniz.</li><li>Bir alanı boşaltıp kaydederseniz o yazı ya da düğme sitede görünmez.</li><li>Metinlerin içine {tesis alanı}, {telefon}, {e-posta} ya da {yıl} yazarsanız sitede güncel bilgi çıkar.</li><li>Fotoğraflar kırpılmadan gösterilir. Sayfa başındaki geniş fotoğraf için en az 1600 piksel genişlik önerilir.</li></ul></section>';
    echo '</div></div></div>';
}

/** Başlangıç ekranında kısa yollar */
add_action('wp_dashboard_setup', function () {
    if (! current_user_can(B1T_YETKI)) {
        return;
    }
    wp_add_dashboard_widget('b1t-kisayollar', 'Site düzenleme', function () {
        echo '<ul>';
        foreach ([[admin_url('admin.php?page=b1t'), 'Bütün sayfalar ve bölümler'], [b1t_ayar_adresi('firma'), 'Telefon, adres, e-posta ve kataloglar'], [admin_url('edit-tags.php?taxonomy=product_category&post_type=product'), 'Ürün kategorileri, tablolar ve fotoğraflar'], [admin_url('post-new.php'), 'Yeni haber ekle'], [admin_url('edit.php?post_type=b1t_kayit'), 'Form kayıtları']] as [$u, $t]) {
            echo '<li><a href="'.esc_url($u).'">'.esc_html($t).'</a></li>';
        }
        echo '</ul>';
    });
});

/** Yönetici çubuğunda, açık olan sayfanın düzenleme bağlantısı */
add_action('admin_bar_menu', function ($cubuk) {
    if (is_admin() || ! current_user_can(B1T_YETKI)) {
        return;
    }
    $u = is_post_type_archive('product') ? b1t_ayar_adresi('urunler', b1t_dil()) : (is_404() ? b1t_ayar_adresi('ortak', b1t_dil()) : '');
    if ($u !== '') {
        $cubuk->add_node(['id' => 'edit', 'title' => 'Sayfayı düzenle', 'href' => $u]);
    }
    $cubuk->add_node(['id' => 'b1t', 'title' => 'Site düzenleme', 'href' => admin_url('admin.php?page=b1t')]);
}, 81);
