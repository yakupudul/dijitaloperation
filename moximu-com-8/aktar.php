<?php
defined('ABSPATH') || exit;

/* Hazırlanan sayfa metinlerini yerine koyar. Var olan sayfada metin "_mx_yeni" alanında bekler, yeni sayfa taslak açılır; mx_yayina_al() ikisini de yayına geçirir. */

function mx_sayfa_bul(string $yol): int
{
    global $wpdb;
    $ust = 0;
    foreach (explode('/', trim($yol, '/')) as $s) {
        $ust = (int) $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_name = %s AND post_parent = %d AND post_status IN ('publish', 'draft') ORDER BY post_status = 'publish' DESC LIMIT 1", $s, $ust));
        if (! $ust) {
            return 0;
        }
    }

    return $ust;
}

function mx_paketi_yerlestir(array $P): array
{
    kses_remove_filters();
    $sonuc = ['yeni' => 0, 'var' => 0, 'hata' => []];
    foreach ($P as $p) {
        $tur = $p['tur'] ?? 'page';
        if ($tur === 'musteri') {
            $id = (int) (get_page_by_path($p['slug'], OBJECT, 'musteri')->ID ?? 0) ?: (int) (get_posts(['post_type' => 'musteri', 'name' => $p['slug'], 'post_status' => 'any', 'fields' => 'ids'])[0] ?? 0);
        } else {
            $id = $p['yol'] === '/' ? (int) get_option('page_on_front') : mx_sayfa_bul($p['yol']);
        }
        $eski = $id && get_post_status($id) === 'publish' && ! get_post_meta($id, '_mx_acildi', true);
        if (! $id) {
            $parca = explode('/', trim($p['yol'], '/'));
            $slug = array_pop($parca);
            $ust = $tur === 'musteri' || ! $parca ? 0 : mx_sayfa_bul(implode('/', $parca));
            if ($tur !== 'musteri' && $parca && ! $ust) {
                $sonuc['hata'][] = 'üst sayfa yok: '.$p['yol'];
                continue;
            }
            $id = wp_insert_post(wp_slash(['post_type' => $tur, 'post_status' => 'draft', 'post_title' => $p['ad'], 'post_name' => $slug, 'post_parent' => $ust, 'post_content' => $p['icerik'] ?? '', 'comment_status' => 'closed', 'ping_status' => 'closed']), true);
            if (is_wp_error($id)) {
                $sonuc['hata'][] = $p['yol'].' '.$id->get_error_message();
                continue;
            }
            update_post_meta($id, '_mx_acildi', '1');
            $sonuc['yeni']++;
        } elseif (! $eski) {
            wp_update_post(wp_slash(['ID' => $id, 'post_title' => $p['ad'], 'post_content' => $p['icerik'] ?? '']));
            $sonuc['yeni']++;
        } else {
            if (isset($p['icerik']) && $p['icerik'] !== '') {
                update_post_meta($id, '_mx_yeni', wp_slash($p['icerik']));
            }
            if (! empty($p['ek'])) {
                update_post_meta($id, '_mx_yeni', wp_slash(rtrim((string) (get_post_meta($id, '_mx_eski_icerik', true) ?: get_post_field('post_content', $id)))."\n".$p['ek']));
            }
            $sonuc['var']++;
        }
        foreach (['ad' => '_mx_ad', 'h1' => '_mx_h1', 'giris' => '_mx_giris', 'gorsel' => '_mx_gorsel', 'st' => '_mx_st', 'sd' => '_mx_sd'] as $k => $alan) {
            if (isset($p[$k]) && $p[$k] !== '') {
                update_post_meta($id, $alan, wp_slash($p[$k]));
            }
        }
        if (! empty($p['sayfa'])) {
            update_post_meta($id, '_mx_sayfa', wp_slash(wp_json_encode($p['sayfa'], JSON_UNESCAPED_UNICODE)));
        }
    }

    return $sonuc;
}

/** Taslakları yayımlar, arama başlıklarını yazar; $metin ise bekleyen metinleri sayfa içeriğine taşır (eski içerik "_mx_eski_icerik" alanında kalır). */
function mx_yayina_al(bool $metin = false): array
{
    kses_remove_filters();
    $n = ['yayin' => 0, 'baslik' => 0, 'metin' => 0];
    foreach (get_posts(['post_type' => ['page', 'musteri'], 'post_status' => 'draft', 'meta_key' => '_mx_acildi', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC']) as $p) {
        wp_update_post(['ID' => $p->ID, 'post_status' => 'publish', 'post_date' => current_time('mysql'), 'post_date_gmt' => current_time('mysql', true)]);
        $n['yayin']++;
    }
    foreach (['_mx_st' => '_seopress_titles_title', '_mx_sd' => '_seopress_titles_desc'] as $k => $alan) {
        foreach (get_posts(['post_type' => ['page', 'musteri'], 'post_status' => 'any', 'meta_key' => $k, 'posts_per_page' => -1, 'fields' => 'ids']) as $id) {
            $v = (string) get_post_meta($id, $k, true);
            $e = (string) get_post_meta($id, $alan, true);
            if ($e !== '' && $e !== $v && get_post_meta($id, $k.'_eski', true) === '') {
                update_post_meta($id, $k.'_eski', wp_slash($e));
            }
            update_post_meta($id, $alan, wp_slash($v));
            $n['baslik']++;
        }
    }
    if ($metin) {
        foreach (get_posts(['post_type' => ['page', 'musteri'], 'post_status' => 'any', 'meta_key' => '_mx_yeni', 'posts_per_page' => -1]) as $p) {
            $yeni = (string) get_post_meta($p->ID, '_mx_yeni', true);
            if (get_post_meta($p->ID, '_mx_eski_icerik', true) === '') {
                update_post_meta($p->ID, '_mx_eski_icerik', wp_slash($p->post_content));
            }
            wp_update_post(wp_slash(['ID' => $p->ID, 'post_content' => $yeni]));
            delete_post_meta($p->ID, '_mx_yeni');
            $n['metin']++;
        }
    }

    return $n;
}
