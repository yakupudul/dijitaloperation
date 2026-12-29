<?php
defined('ABSPATH') || exit;

function b1t_form_adi(string $tur): string
{
    return ['iletisim' => 'İletişim formu', 'kariyer' => 'Kariyer başvurusu'][$tur] ?? '';
}

function b1t_okunmamis(): int
{
    static $n = null;
    if ($n === null) {
        $n = count(get_posts(['post_type' => 'b1t_kayit', 'post_status' => 'private', 'posts_per_page' => 100, 'fields' => 'ids', 'no_found_rows' => true, 'lang' => '', 'meta_query' => [['key' => '_b1t_okundu', 'compare' => 'NOT EXISTS']]]));
    }

    return $n;
}

add_action('admin_menu', function () {
    global $submenu, $menu;
    if (! current_user_can(B1T_YETKI) || ! ($n = b1t_okunmamis())) {
        return;
    }
    $rozet = ' <span class="awaiting-mod"><span>'.$n.'</span></span>';
    foreach ((array) ($submenu['b1t'] ?? []) as $i => $m) {
        if (($m[2] ?? '') === 'edit.php?post_type=b1t_kayit') {
            $submenu['b1t'][$i][0] .= $rozet;
        }
    }
    foreach ((array) $menu as $i => $m) {
        if (($m[2] ?? '') === 'b1t') {
            $menu[$i][0] .= $rozet;
        }
    }
}, 99);

add_action('admin_head', function () {
    echo '<style>#toplevel_page_b1t .wp-menu-name{padding-right:0}</style>';
});

add_filter('manage_b1t_kayit_posts_columns', function () {
    return ['cb' => '<input type="checkbox">', 'title' => 'Ad', 'b1t_tur' => 'Form', 'b1t_eposta' => 'E-posta', 'b1t_dosya' => 'Dosya', 'b1t_posta' => 'Bildirim', 'b1t_tarih' => 'Tarih'];
});
add_filter('manage_edit-b1t_kayit_sortable_columns', function ($l) {
    return $l + ['b1t_tarih' => ['date', true]];
});
add_action('manage_b1t_kayit_posts_custom_column', function ($sutun, $id) {
    if ($sutun === 'b1t_tur') {
        echo esc_html(b1t_form_adi((string) get_post_meta($id, '_b1t_tur', true))).' <span class="b1t-soluk">'.esc_html(strtoupper((string) get_post_meta($id, '_b1t_dil', true))).'</span>';
        echo metadata_exists('post', $id, '_b1t_okundu') ? '' : ' <b class="b1t-yeni">Yeni</b>';
    } elseif ($sutun === 'b1t_eposta' && ($e = (string) get_post_meta($id, '_b1t_eposta', true)) !== '') {
        echo '<a href="'.esc_url('mailto:'.$e).'">'.esc_html($e).'</a>';
    } elseif ($sutun === 'b1t_dosya' && get_post_meta($id, '_b1t_dosya', true)) {
        echo '<a href="'.esc_url(b1t_dosya_adresi($id)).'">İndir</a>';
    } elseif ($sutun === 'b1t_tarih') {
        echo esc_html(get_the_date('d.m.Y H:i', $id));
    } elseif ($sutun === 'b1t_posta') {
        echo get_post_meta($id, '_b1t_posta', true) === '1' ? 'E-posta gönderildi' : '<b class="b1t-hata">E-posta gönderilemedi</b>';
    }
}, 10, 2);
add_filter('post_row_actions', function ($l, $yazi) {
    if ($yazi->post_type !== 'b1t_kayit') {
        return $l;
    }
    unset($l['inline hide-if-no-js'], $l['view']);
    if (isset($l['edit'])) {
        $l['edit'] = '<a href="'.esc_url((string) get_edit_post_link($yazi->ID)).'">Oku</a>';
    }

    return $l;
}, 10, 2);
add_filter('bulk_actions-edit-b1t_kayit', function ($l) {
    unset($l['edit']);

    return $l;
});
add_filter('display_post_states', function ($l, $yazi) {
    return $yazi->post_type === 'b1t_kayit' ? [] : $l;
}, 10, 2);
add_filter('private_title_format', function ($b, $yazi) {
    return is_object($yazi) && $yazi->post_type === 'b1t_kayit' ? '%s' : $b;
}, 10, 2);

/** Türe göre süzme ve Excel'e aktarma */
add_action('restrict_manage_posts', function ($tur) {
    if ($tur !== 'b1t_kayit') {
        return;
    }
    $s = sanitize_key(wp_unslash($_GET['b1t_form'] ?? ''));
    echo '<select name="b1t_form"><option value="">Bütün formlar</option>';
    foreach (['iletisim', 'kariyer'] as $k) {
        echo '<option value="'.$k.'"'.selected($s, $k, false).'>'.esc_html(b1t_form_adi($k)).'</option>';
    }
    echo '</select>';
});
add_action('pre_get_posts', function ($s) {
    if (is_admin() && $s->is_main_query() && $s->get('post_type') === 'b1t_kayit' && ($t = sanitize_key(wp_unslash($_GET['b1t_form'] ?? '')))) {
        $s->set('meta_key', '_b1t_tur');
        $s->set('meta_value', $t);
    }
});
add_action('manage_posts_extra_tablenav', function ($yer) {
    if ($yer === 'top' && (get_current_screen()->post_type ?? '') === 'b1t_kayit' && current_user_can(B1T_YETKI)) {
        foreach (['iletisim', 'kariyer'] as $k) {
            echo ' <a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=b1t_aktar&tur='.$k), 'b1t_aktar')).'">'.esc_html(b1t_form_adi($k)).', Excel’e aktar</a>';
        }
    }
});

add_action('admin_post_b1t_aktar', function () {
    if (! current_user_can(B1T_YETKI)) {
        wp_die('Bu işlem için yetkiniz yok.', 403);
    }
    check_admin_referer('b1t_aktar');
    $tur = sanitize_key(wp_unslash($_GET['tur'] ?? ''));
    $kayitlar = get_posts(['post_type' => 'b1t_kayit', 'post_status' => 'private', 'posts_per_page' => -1, 'lang' => '', 'no_found_rows' => true, 'meta_key' => '_b1t_tur', 'meta_value' => $tur]);
    $sutun = [];
    $satir = [];
    foreach ($kayitlar as $y) {
        $d = (array) get_post_meta($y->ID, '_b1t_degerler', true);
        foreach ($d as $k => $x) {
            $sutun[$k] ??= (string) ($x[0] ?? $k);
        }
        $satir[] = [get_the_date('d.m.Y H:i', $y), strtoupper((string) get_post_meta($y->ID, '_b1t_dil', true)), $d];
    }
    nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'.($tur ?: 'form').'-'.wp_date('Y-m-d').'.csv"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF");
    $guvenli = function ($x) {
        $x = (string) $x;

        return preg_match('/^[=+\-@\t\r]/', $x) && ! preg_match('/^\+?[0-9 ()\/.\-]+$/', $x) ? "'".$x : $x;
    };
    fputcsv($f, array_merge(['Tarih', 'Dil'], array_values($sutun)), ';', '"', '');
    foreach ($satir as [$t, $dil, $d]) {
        fputcsv($f, array_merge([$t, $dil], array_map(function ($k) use ($d, $guvenli) { return $guvenli($d[$k][1] ?? ''); }, array_keys($sutun))), ';', '"', '');
    }
    fclose($f);
    exit;
});

/** Kaydın içi yalnız okunur. */
add_action('add_meta_boxes_b1t_kayit', function ($yazi) {
    remove_meta_box('submitdiv', 'b1t_kayit', 'side');
    remove_meta_box('slugdiv', 'b1t_kayit', 'normal');
    add_meta_box('b1t-kayit', b1t_form_adi((string) get_post_meta($yazi->ID, '_b1t_tur', true)) ?: 'Form kaydı', function ($yazi) {
        $e = (string) get_post_meta($yazi->ID, '_b1t_eposta', true);
        echo '<table class="b1t-kayit"><tbody><tr><th scope="row">Tarih</th><td>'.esc_html(get_the_date('d.m.Y H:i', $yazi)).'</td></tr>';
        foreach ((array) get_post_meta($yazi->ID, '_b1t_degerler', true) as $x) {
            if (is_array($x) && isset($x[1])) {
                echo '<tr><th scope="row">'.esc_html((string) $x[0]).'</th><td>'.nl2br(esc_html((string) $x[1])).'</td></tr>';
            }
        }
        echo '</tbody></table><p>';
        echo $e !== '' ? '<a class="button button-primary" href="'.esc_url('mailto:'.$e).'">E-postayla yanıtla</a> ' : '';
        echo get_post_meta($yazi->ID, '_b1t_dosya', true) ? '<a class="button" href="'.esc_url(b1t_dosya_adresi($yazi->ID)).'">Dosyayı indir</a> ' : '';
        echo '<a class="button" href="'.esc_url(admin_url('edit.php?post_type=b1t_kayit')).'">Listeye dön</a> <a class="submitdelete" href="'.esc_url((string) get_delete_post_link($yazi->ID)).'">Çöpe taşı</a></p>';
    }, 'b1t_kayit', 'normal', 'high');
    if (! metadata_exists('post', $yazi->ID, '_b1t_okundu')) {
        update_post_meta($yazi->ID, '_b1t_okundu', '1');
    }
});
add_action('admin_head-post.php', function () {
    if ((get_current_screen()->post_type ?? '') === 'b1t_kayit') {
        remove_post_type_support('b1t_kayit', 'title');
    }
});

function b1t_dosya_adresi(int $id): string
{
    return wp_nonce_url(admin_url('admin-post.php?action=b1t_dosya&kayit='.$id), 'b1t_dosya_'.$id);
}

/** Başvuru dosyası yalnız yetkili kullanıcıya verilir. */
add_action('admin_post_b1t_dosya', function () {
    $id = absint($_GET['kayit'] ?? 0);
    if (! current_user_can(B1T_YETKI) || get_post_type($id) !== 'b1t_kayit') {
        wp_die('Bu işlem için yetkiniz yok.', 403);
    }
    check_admin_referer('b1t_dosya_'.$id);
    $ad = basename((string) get_post_meta($id, '_b1t_dosya', true));
    $yol = b1t_belge_klasoru().'/'.$ad;
    if ($ad === '' || ! is_file($yol)) {
        wp_die('Dosya bulunamadı.', 404);
    }
    $uz = pathinfo($ad, PATHINFO_EXTENSION);
    nocache_headers();
    header('Content-Type: '.(['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'][$uz] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="'.b1t_belge_adi((string) get_post_field('post_title', $id), $ad).'"');
    header('Content-Length: '.filesize($yol));
    header('X-Content-Type-Options: nosniff');
    readfile($yol);
    exit;
});
