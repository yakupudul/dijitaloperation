<?php
defined('ABSPATH') || exit;

/** Dile bağlı ekranlarda düzenlenen dil adres çubuğundan gelir. */
function b1t_ayar_dili(): string
{
    return sanitize_key(wp_unslash($_REQUEST['dil'] ?? '')) === 'tr' ? 'tr' : 'en';
}

function b1t_ayar_adresi(string $ekran, string $dil = ''): string
{
    return admin_url('admin.php?page=b1t-'.$ekran.($dil !== '' ? '&dil='.$dil : ''));
}

add_action('admin_menu', function () {
    foreach (b1t_ayar_ekranlari() as $k => [$ad]) {
        add_submenu_page('b1t', $ad, $ad, B1T_YETKI, 'b1t-'.$k, function () use ($k) {
            b1t_ayar_ekrani($k);
        });
    }
}, 12);

function b1t_ayar_ekrani(string $ekran): void
{
    [$ad, $dilli, $kutular] = b1t_ayar_ekranlari()[$ekran];
    $dil = $dilli ? b1t_ayar_dili() : '';
    b1t_ekran_dili($dil ?: 'en');
    $kayitli = (array) get_option(b1t_ayar_kaydi($ekran, $dil), []);
    $ilk = b1t_ayar_ilk($ekran, $dil);
    echo '<div class="wrap b1t-ayar"><h1>'.esc_html($ad).'</h1>';
    $durum = sanitize_key(wp_unslash($_GET['durum'] ?? ''));
    if ($durum === 'tamam') {
        echo '<div class="notice notice-success is-dismissible"><p>Kaydedildi.</p></div>';
    } elseif ($durum === 'eksik') {
        echo '<div class="notice notice-error"><p>Ekran tam gelmediği için hiçbir şey kaydedilmedi. Sayfayı yenileyip yeniden deneyin.</p></div>';
    }
    if ($dilli) {
        echo '<nav class="nav-tab-wrapper">';
        foreach (['en' => 'İngilizce', 'tr' => 'Türkçe'] as $d => $e) {
            echo '<a class="nav-tab'.($d === $dil ? ' nav-tab-active' : '').'" href="'.esc_url(b1t_ayar_adresi($ekran, $d)).'">'.$e.'</a>';
        }
        echo '</nav>';
    }
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="b1t-form"><input type="hidden" name="action" value="b1t_ayar"><input type="hidden" name="ekran" value="'.esc_attr($ekran).'"><input type="hidden" name="dil" value="'.esc_attr($dil).'">';
    wp_nonce_field('b1t_ayar_'.$ekran, 'b1t_belge');
    foreach ($kutular as $kod => $kutu) {
        echo '<section class="b1t-kutu"><h2>'.esc_html($kutu['b']).'</h2>';
        b1t_kutu_icerigi($kod, $kutu, function ($a) use ($kayitli, $ilk) {
            return array_key_exists($a['k'], $kayitli) && ! ($a['t'] === 'renk' && $kayitli[$a['k']] === '') ? $kayitli[$a['k']] : ($ilk[$a['k']] ?? '');
        });
        echo '</section>';
    }
    if ($dilli && b1t_kutularda_foto($kutular)) {
        echo '<p><label><input type="checkbox" name="b1t_foto_esle" value="1" checked> Değişen fotoğrafları '.($dil === 'tr' ? 'İngilizce' : 'Türkçe').' sayfada da değiştir</label></p>';
    }
    echo '<div class="b1t-kaydet">';
    submit_button('Kaydet', 'primary', 'submit', false);
    echo '</div></form></div>';
}

function b1t_kutularda_foto(array $kutular): bool
{
    foreach ($kutular as $kutu) {
        foreach ($kutu['a'] as $a) {
            foreach ($a['t'] === 'liste' ? $a['alt'] : [$a] as $x) {
                if (in_array($x['t'], ['gorsel', 'gorseller', 'video'], true)) {
                    return true;
                }
            }
        }
    }

    return false;
}

add_action('admin_post_b1t_ayar', function () {
    $ekran = sanitize_key(wp_unslash($_POST['ekran'] ?? ''));
    $hepsi = b1t_ayar_ekranlari();
    if (! current_user_can(B1T_YETKI) || ! isset($hepsi[$ekran])) {
        wp_die('Bu işlem için yetkiniz yok.', 403);
    }
    check_admin_referer('b1t_ayar_'.$ekran, 'b1t_belge');
    [, $dilli, $kutular] = $hepsi[$ekran];
    $dil = $dilli ? b1t_ayar_dili() : '';
    $gelen = b1t_gelen_alanlar($kutular);
    $beklenen = array_sum(array_map(function ($k) { return count($k['a']); }, $kutular));
    if (count($gelen) !== $beklenen) {
        wp_safe_redirect(b1t_ayar_adresi($ekran, $dil).'&durum=eksik');
        exit;
    }
    $kayit = b1t_ayar_kaydi($ekran, $dil);
    $ilk = b1t_ayar_ilk($ekran, $dil);
    $d = (array) get_option($kayit, []);
    $odil = $dil === 'tr' ? 'en' : 'tr';
    $okayit = b1t_ayar_kaydi($ekran, $odil);
    $o = $dilli && ! empty($_POST['b1t_foto_esle']) ? (array) get_option($okayit, []) : null;
    $oilk = $o === null ? [] : b1t_ayar_ilk($ekran, $odil);
    foreach ($gelen as [$a, $yeni, $sifirla]) {
        $k = $a['k'];
        $eski = array_key_exists($k, $d) ? $d[$k] : ($ilk[$k] ?? '');
        if ($sifirla || b1t_esit($a, $yeni, $ilk[$k] ?? '')) {
            unset($d[$k]);
        } else {
            $d[$k] = $yeni;
        }
        if ($o !== null && ! $sifirla && ($h = b1t_foto_esle($a, $eski, $yeni, array_key_exists($k, $o) ? $o[$k] : ($oilk[$k] ?? ''))) !== null) {
            if (b1t_esit($a, $h, $oilk[$k] ?? '')) {
                unset($o[$k]);
            } else {
                $o[$k] = $h;
            }
        }
    }
    b1t_ayar_yaz($kayit, $d);
    if ($o !== null) {
        b1t_ayar_yaz($okayit, $o);
    }
    b1t_onbellek_bosalt();
    wp_safe_redirect(b1t_ayar_adresi($ekran, $dil).'&durum=tamam');
    exit;
});

function b1t_ayar_yaz(string $kayit, array $d): void
{
    $d ? update_option($kayit, $d) : delete_option($kayit);
}

/** Menü, alt bölüm ve kartlar bütün sayfalarda ortaktır; bir kayıt değişince önbellek boşaltılır. */
function b1t_onbellek_bosalt(): void
{
    static $oldu = false;
    if ($oldu) {
        return;
    }
    $oldu = true;
    do_action('litespeed_purge_all');
    if (! headers_sent() && stripos((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''), 'litespeed') !== false) {
        header('X-LiteSpeed-Purge: *', false);
    }
    foreach (['rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache', 'wpfc_clear_all_cache'] as $f) {
        if (function_exists($f)) {
            $f();
        }
    }
}
add_action('save_post', function ($id, $yazi) {
    if (! wp_is_post_revision($id) && ! wp_is_post_autosave($id) && in_array($yazi->post_type, ['page', 'post', 'product', 'nav_menu_item'], true) && $yazi->post_status !== 'auto-draft') {
        b1t_onbellek_bosalt();
    }
}, 200, 2);
add_action('wp_update_nav_menu', 'b1t_onbellek_bosalt', 200);
