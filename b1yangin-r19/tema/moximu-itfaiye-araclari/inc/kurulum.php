<?php
defined('ABSPATH') || exit;

/** Tema açılınca: sayfa şablonları, üst menü ve kategori bağlantıları yerine oturur. Eski değerler saklanır. */
add_action('after_switch_theme', function ($ad = '', $eski = null) {
    b1t_kur($eski instanceof WP_Theme ? $eski->get_stylesheet() : (string) get_option('theme_switched'));
}, 20, 2);

function b1t_kur(string $eski = ''): void
{
    foreach (get_posts(['post_type' => 'page', 'post_status' => ['publish', 'draft', 'private'], 'posts_per_page' => -1, 'fields' => 'ids', 'lang' => '', 'suppress_filters' => true, 'no_found_rows' => true]) as $id) {
        $id = (int) $id;
        $simdi = (string) get_post_meta($id, '_wp_page_template', true);
        if (strpos($simdi, 'sablon-') !== 0) {
            $tur = b1t_tur($id);
            $yeni = is_file(B1T_YOL.'/sablon-'.$tur.'.php') ? 'sablon-'.$tur.'.php' : 'default';
            if ($yeni !== $simdi) {
                if (! metadata_exists('post', $id, '_b1t_eski_sablon')) {
                    update_post_meta($id, '_b1t_eski_sablon', $simdi !== '' ? $simdi : 'default');
                }
                update_post_meta($id, '_wp_page_template', $yeni);
            }
        }
        $aciklama = (string) get_post_meta($id, '_moxdop_seo_description', true);
        if (strpos($aciklama, '[b1_') !== false) {
            update_post_meta($id, '_b1t_eski_aciklama', wp_slash($aciklama));
            update_post_meta($id, '_moxdop_seo_description', wp_slash(b1t_yaz($aciklama, b1t_dil($id))));
        }
    }
    b1t_menu_kur($eski);
    flush_rewrite_rules(false);
}

/** Eski temada seçili menüler iki dilde de üst menüye bağlanır. */
function b1t_menu_kur(string $eski): void
{
    $tema = get_option('stylesheet');
    $menuler = [];
    $pll = function_exists('PLL') && is_object(PLL()) && isset(PLL()->options) ? PLL()->options : null;
    $kayit = $pll ? (array) $pll['nav_menus'] : [];
    if (! empty($kayit[$tema]['ust'])) {
        return;
    }
    foreach (array_unique(array_merge([$eski], array_keys($kayit))) as $t) {
        foreach ((array) ($kayit[$t] ?? []) as $diller) {
            $diller = array_filter(array_map('intval', (array) $diller));
            if ($diller) {
                $menuler = $diller;
                break 2;
            }
        }
    }
    if ($menuler && $pll) {
        $kayit[$tema]['ust'] = $menuler;
        if (is_object($pll) && method_exists($pll, 'set')) {
            $pll->set('nav_menus', $kayit);
            method_exists($pll, 'save') && $pll->save();
        } else {
            $pll['nav_menus'] = $kayit;
            update_option('polylang', $pll);
        }
    }
    if (! $menuler && $eski !== '') {
        $menuler = array_filter(array_map('intval', (array) ((array) get_option('theme_mods_'.$eski, []))['nav_menu_locations'] ?? []));
    }
    if ($menuler) {
        $varsayilan = function_exists('pll_default_language') ? (string) pll_default_language() : '';
        $yerler = (array) get_theme_mod('nav_menu_locations', []);
        $yerler['ust'] = (int) ($menuler[$varsayilan] ?? reset($menuler));
        set_theme_mod('nav_menu_locations', $yerler);
    }
    b1t_menu_baglantilari($menuler);
}

/** Menüdeki kategori bağlantıları kategorinin bugünkü adresine çevrilir. */
function b1t_menu_baglantilari(array $menuler): void
{
    $adlar = ['Fire Tankers' => 'Tankers', 'Tanker Tipi İtfaiye Araçları' => 'İtfaiye Tankerleri'];
    $eskiler = (array) get_option('b1t_eski_menu', []);
    foreach (array_unique(array_filter($menuler)) as $menu) {
        foreach ((array) wp_get_nav_menu_items($menu) as $oge) {
            if ($oge->type !== 'custom') {
                continue;
            }
            $u = (string) $oge->url;
            $yeni = $u;
            if (preg_match('#(/(?:[a-z]{2}/)?product-category/.+?)/?$#', $u, $m)) {
                $t = b1t_eski_adresler()[$m[1]] ?? null;
                $t = is_int($t) ? $t : (get_terms(['taxonomy' => 'product_category', 'slug' => basename($m[1]), 'hide_empty' => false, 'lang' => '', 'fields' => 'ids', 'number' => 1])[0] ?? 0);
                $adres = $t ? get_term_link((int) $t, 'product_category') : '';
                $yeni = is_string($adres) && $adres !== '' ? $adres : $u;
            }
            $ad = $adlar[$oge->title] ?? $oge->title;
            if ($yeni === $u && $ad === $oge->title) {
                continue;
            }
            $eskiler[$oge->ID] ??= [$oge->title, $u];
            update_post_meta($oge->ID, '_menu_item_url', esc_url_raw($yeni));
            if ($ad !== $oge->title) {
                wp_update_post(['ID' => $oge->ID, 'post_title' => wp_slash($ad)]);
            }
        }
    }
    update_option('b1t_eski_menu', $eskiler, false);
}

/** Başka temaya geçilince eski değerler geri gelir. */
add_action('switch_theme', function () {
    global $wpdb;
    foreach (['_b1t_eski_sablon' => '_wp_page_template', '_b1t_eski_aciklama' => '_moxdop_seo_description'] as $yedek => $asil) {
        foreach ($wpdb->get_col($wpdb->prepare("SELECT m.post_id FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id AND p.post_type <> 'revision' WHERE m.meta_key = %s", $yedek)) as $id) {
            update_post_meta((int) $id, $asil, wp_slash((string) get_post_meta((int) $id, $yedek, true)));
            delete_post_meta((int) $id, $yedek);
        }
    }
    foreach ((array) get_option('b1t_eski_menu', []) as $id => $e) {
        if (get_post_type((int) $id) === 'nav_menu_item') {
            update_post_meta((int) $id, '_menu_item_url', esc_url_raw((string) $e[1]));
            wp_update_post(['ID' => (int) $id, 'post_title' => wp_slash((string) $e[0])]);
        }
    }
    delete_option('b1t_eski_menu');
    delete_option('rewrite_rules');
});
