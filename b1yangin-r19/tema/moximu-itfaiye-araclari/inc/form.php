<?php
defined('ABSPATH') || exit;

const B1T_DOSYA_BOYU = 5242880;

add_action('init', function () {
    register_post_type('b1t_kayit', [
        'labels' => ['name' => 'Form kayıtları', 'singular_name' => 'Form kaydı', 'menu_name' => 'Form kayıtları', 'all_items' => 'Form kayıtları', 'edit_item' => 'Form kaydı', 'search_items' => 'Kayıt ara', 'not_found' => 'Henüz form kaydı yok.', 'not_found_in_trash' => 'Çöpte kayıt yok.'],
        'public' => false, 'show_ui' => true, 'show_in_menu' => 'b1t', 'show_in_rest' => false, 'exclude_from_search' => true, 'supports' => ['title'], 'rewrite' => false, 'query_var' => false,
        'map_meta_cap' => true, 'capability_type' => 'page', 'capabilities' => ['create_posts' => 'do_not_allow'],
    ]);
});

function b1t_form_alanlari(int $id): array
{
    $l = [];
    foreach (b1t_vl('f_alanlar', $id) as $i => $a) {
        if (! is_array($a) || trim(wp_strip_all_tags((string) ($a['etiket'] ?? ''))) === '') {
            continue;
        }
        $a += ['kod' => '', 'tur' => 'metin', 'ipucu' => '', 'secenek' => '', 'zorunlu' => '', 'en' => 'tam'];
        $a['kod'] = sanitize_key($a['kod']) ?: 'alan_'.$i;
        $l[$a['kod']] = $a;
    }

    return $l;
}

function b1t_secenekler(string $s): array
{
    return array_values(array_filter(array_map('trim', explode("\n", $s)), 'strlen'));
}

function b1t_form_imza(int $zaman): string
{
    return substr(wp_hash('b1t-form-'.$zaman), 0, 16);
}

/** Tarayıcıda hemen gösterilen uyarı yazıları */
function b1t_form_uyarilari(int $id): array
{
    $l = [];
    foreach (['zorunlu', 'onay', 'eposta', 'telefon', 'tur', 'boyut'] as $k) {
        $l[$k] = wp_strip_all_tags((string) b1t_o('fu_'.$k, b1t_dil($id)));
    }
    $l['hata'] = wp_strip_all_tags(b1t_t(b1t_v('f_hata', $id)));

    return $l;
}

function b1t_form(string $tur, int $id): void
{
    $alanlar = b1t_form_alanlari($id);
    if (! $alanlar) {
        return;
    }
    $gizli = $tur === 'iletisim';
    $durum = isset($_GET['form']) ? sanitize_key(wp_unslash($_GET['form'])) : '';
    $zaman = time();
    $f = 'form-'.$tur;
    echo '<form class="form '.esc_attr($f).'" id="'.esc_attr($f).'" method="post" action="'.esc_url(admin_url('admin-post.php')).'" enctype="multipart/form-data" data-form data-uyari="'.esc_attr((string) wp_json_encode(b1t_form_uyarilari($id), JSON_UNESCAPED_UNICODE)).'">';
    echo '<input type="hidden" name="action" value="b1t_form"><input type="hidden" name="tur" value="'.esc_attr($tur).'"><input type="hidden" name="sayfa" value="'.(int) $id.'"><input type="hidden" name="zaman" value="'.$zaman.'"><input type="hidden" name="imza" value="'.esc_attr(b1t_form_imza($zaman)).'">';
    echo '<div class="form-bal" aria-hidden="true"><label>Web<input type="text" name="web_adresi" value="" tabindex="-1" autocomplete="off"></label></div>';
    echo '<div class="form-alanlar">';
    foreach ($alanlar as $kod => $a) {
        b1t_form_alani($a, $f, $gizli);
    }
    echo '</div><div class="form-son"><button type="submit" class="dugme dugme-ana form-gonder" data-bekle="'.esc_attr(b1t_o('fu_bekle')).'"><span>'.b1t_t(b1t_v('f_gonder', $id)).'</span>'.b1t_simge($gizli ? 'sag' : 'ok', 18).'</button>';
    $yazi = $durum === 'tamam' ? b1t_v('f_tamam', $id) : ($durum === 'hata' ? b1t_v('f_hata', $id) : '');
    echo '<p class="form-durum'.($durum === 'tamam' ? ' form-tamam' : ($durum === 'hata' ? ' form-hata' : '')).'" role="status" aria-live="polite" tabindex="-1">'.b1t_t($yazi).'</p></div></form>';
}

function b1t_form_alani(array $a, string $f, bool $gizli): void
{
    $kod = $a['kod'];
    $kimlik = $f.'-'.$kod;
    $ad = 'alan['.$kod.']';
    $zorunlu = (string) $a['zorunlu'] === '1';
    $etiket = b1t_t($a['etiket']);
    $duz = wp_strip_all_tags($etiket);
    $ipucu = trim((string) $a['ipucu']);
    $o = ' id="'.esc_attr($kimlik).'" name="'.esc_attr($ad).'"'.($zorunlu ? ' required' : '').' aria-describedby="'.esc_attr($kimlik).'-u"';
    $tam = ['email' => 'email', 'name' => 'name', 'phone' => 'tel', 'company' => 'organization'][$kod] ?? '';
    $o .= $tam ? ' autocomplete="'.$tam.'"' : '';
    $ph = $ipucu !== '' ? ' placeholder="'.esc_attr($ipucu.($gizli && $zorunlu ? ' *' : '')).'"' : '';
    $isaret = $zorunlu ? '<i aria-hidden="true">*</i>' : '';
    echo '<div class="alan alan-'.esc_attr($a['tur']).($a['en'] === 'yarim' ? ' alan-yarim' : '').'" data-alan="'.esc_attr($kod).'">';
    if ($a['tur'] === 'onay') {
        echo '<label class="secme"><input type="checkbox" value="1"'.$o.'><span>'.$etiket.$isaret.'</span></label>';
    } elseif ($a['tur'] === 'coklu') {
        echo '<fieldset><legend>'.$etiket.$isaret.'</legend><div class="secmeler">';
        foreach (b1t_secenekler((string) $a['secenek']) as $s) {
            echo '<label class="secme"><input type="checkbox" name="'.esc_attr($ad).'[]" value="'.esc_attr($s).'"><span>'.esc_html($s).'</span></label>';
        }
        echo '</div></fieldset>';
    } else {
        echo '<label class="alan-ad'.($gizli ? ' gizli' : '').'" for="'.esc_attr($kimlik).'">'.$etiket.$isaret.'</label>';
        if ($a['tur'] === 'uzun') {
            echo '<textarea rows="'.($gizli ? 6 : 4).'"'.$o.$ph.'></textarea>';
        } elseif ($a['tur'] === 'secim') {
            $l = b1t_secenekler((string) $a['secenek']);
            echo '<span class="secme-kutu"><select'.$o.'>';
            echo $ipucu !== '' || ! $zorunlu ? '<option value="">'.esc_html($ipucu !== '' ? $ipucu : b1t_sec('Select', 'Seçiniz')).'</option>' : '';
            foreach ($l as $s) {
                echo '<option value="'.esc_attr($s).'">'.esc_html($s).'</option>';
            }
            echo '</select>'.b1t_simge('asagi', 18).'</span>';
        } elseif ($a['tur'] === 'dosya') {
            echo '<span class="dosya">'.b1t_simge('atac', 18).'<b>'.esc_html(b1t_o('fu_sec')).'</b><em data-dosya-adi>PDF, DOC, DOCX</em><input type="file" accept=".pdf,.doc,.docx"'.str_replace('name="'.esc_attr($ad).'"', 'name="dosya_'.esc_attr($kod).'"', $o).' data-boy="'.B1T_DOSYA_BOYU.'"></span>';
        } else {
            $tip = ['eposta' => 'email', 'telefon' => 'tel'][$a['tur']] ?? 'text';
            echo '<input type="'.$tip.'"'.$o.$ph.' maxlength="200">';
        }
    }
    echo '<span class="alan-uyari" id="'.esc_attr($kimlik).'-u" hidden></span></div>';
}

/* ---------------------------------------------------------------- gönderim */

add_action('admin_post_nopriv_b1t_form', 'b1t_form_al');
add_action('admin_post_b1t_form', 'b1t_form_al');

function b1t_form_al(): void
{
    $tur = sanitize_key(wp_unslash($_POST['tur'] ?? ''));
    $id = absint($_POST['sayfa'] ?? 0);
    $tur = in_array($tur, ['iletisim', 'kariyer'], true) ? $tur : '';
    if ($tur === '' || ! $id || get_post_status($id) !== 'publish' || b1t_tur($id) !== $tur) {
        b1t_form_cevap(false, $id, [], 400);
    }
    $kendi = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
    $gelen = strtolower((string) wp_parse_url((string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
    $zaman = absint($_POST['zaman'] ?? 0);
    $imza = sanitize_text_field(wp_unslash($_POST['imza'] ?? ''));
    if (($gelen !== '' && $gelen !== $kendi) || ! hash_equals(b1t_form_imza($zaman), $imza) || time() - $zaman < 3) {
        b1t_form_cevap(false, $id, [], 403);
    }
    if (trim((string) ($_POST['web_adresi'] ?? '')) !== '') {
        b1t_form_cevap(true, $id);
    }
    $sayac = 'b1t_f_'.md5(wp_salt().($_SERVER['REMOTE_ADDR'] ?? '').$tur);
    $adet = (int) get_transient($sayac);
    if ($adet >= 6) {
        b1t_form_cevap(false, $id, [], 429);
    }

    $dil = b1t_dil($id);
    $gelenler = (array) wp_unslash($_POST['alan'] ?? []);
    $hatalar = [];
    $degerler = [];
    $dosya = null;
    $ad = $eposta = '';
    foreach (b1t_form_alanlari($id) as $kod => $a) {
        $zorunlu = (string) $a['zorunlu'] === '1';
        $h = $gelenler[$kod] ?? '';
        $etiket = b1t_kisalt((string) $a['etiket'], 90);
        if ($a['tur'] === 'dosya') {
            $g = $_FILES['dosya_'.$kod] ?? null;
            $var = is_array($g) && is_string($g['name'] ?? null) && $g['name'] !== '' && (int) $g['error'] !== UPLOAD_ERR_NO_FILE;
            if (! $var) {
                if ($zorunlu) {
                    $hatalar[$kod] = b1t_o('fu_zorunlu', $dil);
                }
                continue;
            }
            if ((int) $g['error'] !== UPLOAD_ERR_OK || (int) $g['size'] > B1T_DOSYA_BOYU || (int) $g['size'] < 1) {
                $hatalar[$kod] = b1t_o('fu_boyut', $dil);
            } elseif (! ($uz = b1t_belge_turu((string) $g['tmp_name'], (string) $g['name']))) {
                $hatalar[$kod] = b1t_o('fu_tur', $dil);
            } else {
                $dosya = [$g, $uz];
                $degerler[$kod] = [$etiket, sanitize_text_field((string) $g['name'])];
            }
            continue;
        }
        if ($a['tur'] === 'coklu') {
            $h = array_values(array_intersect(b1t_secenekler((string) $a['secenek']), array_map('strval', array_filter((array) $h, 'is_scalar'))));
            $h = implode(', ', $h);
        } elseif (! is_scalar($h)) {
            $h = '';
        }
        $h = $a['tur'] === 'uzun' ? mb_substr(sanitize_textarea_field((string) $h), 0, 5000) : mb_substr(sanitize_text_field((string) $h), 0, 200);
        if ($h === '') {
            if ($zorunlu) {
                $hatalar[$kod] = b1t_o($a['tur'] === 'onay' ? 'fu_onay' : 'fu_zorunlu', $dil);
            }
            continue;
        }
        if ($a['tur'] === 'secim' && ! in_array($h, b1t_secenekler((string) $a['secenek']), true)) {
            $hatalar[$kod] = b1t_o('fu_zorunlu', $dil);
        } elseif ($a['tur'] === 'eposta' && ! is_email($h)) {
            $hatalar[$kod] = b1t_o('fu_eposta', $dil);
        } elseif ($a['tur'] === 'telefon' && (! preg_match('/^[0-9+()\/.\-\s]+$/', $h) || strlen(preg_replace('/\D/', '', $h)) < 7 || strlen(preg_replace('/\D/', '', $h)) > 16)) {
            $hatalar[$kod] = b1t_o('fu_telefon', $dil);
        }
        if ($a['tur'] === 'eposta' && $eposta === '') {
            $eposta = $h;
        }
        if (($kod === 'name' || $a['tur'] === 'metin') && ($ad === '' || $kod === 'name')) {
            $ad = $h;
        }
        $degerler[$kod] = [$etiket, $a['tur'] === 'onay' ? ($dil === 'tr' ? 'Evet' : 'Yes') : $h];
    }
    if ($hatalar) {
        b1t_form_cevap(false, $id, $hatalar, 422);
    }
    set_transient($sayac, $adet + 1, 15 * MINUTE_IN_SECONDS);

    $yol = $dosya ? b1t_belge_sakla($dosya[0], $dosya[1]) : '';
    if ($dosya && $yol === '') {
        b1t_form_cevap(false, $id, [], 500);
    }
    $kayit = wp_insert_post(['post_type' => 'b1t_kayit', 'post_status' => 'private', 'post_title' => $ad !== '' ? $ad : $eposta], true);
    if (! is_wp_error($kayit) && $kayit) {
        foreach (['tur' => $tur, 'dil' => $dil, 'degerler' => $degerler, 'dosya' => $yol, 'eposta' => $eposta] as $k => $v) {
            update_post_meta($kayit, '_b1t_'.$k, wp_slash($v));
        }
    }
    $gitti = b1t_form_postala($tur, $id, $ad, $eposta, $degerler, $yol);
    if (! is_wp_error($kayit) && $kayit) {
        update_post_meta($kayit, '_b1t_posta', $gitti ? '1' : '0');
    }
    b1t_form_cevap($gitti || (! is_wp_error($kayit) && $kayit), $id);
}

function b1t_form_postala(string $tur, int $id, string $ad, string $eposta, array $degerler, string $yol): bool
{
    $alici = array_filter(array_map('trim', explode(',', (string) b1t_f($tur === 'kariyer' ? 'alici_kariyer' : 'alici_iletisim'))), 'is_email');
    if (! $alici) {
        $alici = [(string) get_option('admin_email')];
    }
    $govde = '';
    foreach ($degerler as [$etiket, $deger]) {
        $govde .= rtrim($etiket, ' :').': '.(strpos($deger, "\n") !== false ? "\n".$deger : $deger)."\n\n";
    }
    $govde .= "--\n".html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8').': '.get_permalink($id)."\n".wp_date('d.m.Y H:i')."\n";
    $basliklar = ['Content-Type: text/plain; charset=UTF-8'];
    $gonderen = (string) b1t_f('gonderen');
    if (is_email($gonderen)) {
        $basliklar[] = 'From: '.str_replace(['"', "\n", "\r"], '', (string) b1t_f('marka')).' <'.$gonderen.'>';
    }
    if (is_email($eposta)) {
        $basliklar[] = 'Reply-To: '.str_replace(['"', '<', '>', ',', "\n", "\r"], '', $ad).' <'.$eposta.'>';
    }
    $tam = $yol !== '' ? b1t_belge_klasoru().'/'.$yol : '';
    try {
        return (bool) wp_mail($alici, trim((string) b1t_v('f_konu', $id)).($ad !== '' ? ': '.$ad : ''), $govde, $basliklar, $tam !== '' && is_file($tam) ? [b1t_belge_adi($ad, $yol) => $tam] : []);
    } catch (Throwable $h) {
        return false;
    }
}

/** PHP'nin mail() işlevi kapalı sunucuda iletiler sunucunun kendi posta servisine verilir. */
add_action('phpmailer_init', function ($p) {
    if (function_exists('mail') || $p->Mailer !== 'mail') {
        return;
    }
    $p->isSMTP();
    $p->Host = 'localhost';
    $p->Port = 25;
    $p->SMTPAuth = false;
    $p->SMTPAutoTLS = false;
    $p->Timeout = 15;
    $p->Helo = (string) wp_parse_url(home_url(), PHP_URL_HOST);
}, 99);

/** Dosya, başvuranın adıyla indirilir ve gönderilir. */
function b1t_belge_adi(string $kisi, string $yol): string
{
    return (sanitize_file_name(remove_accents($kisi)) ?: 'basvuru').'.'.pathinfo($yol, PATHINFO_EXTENSION);
}

function b1t_form_cevap(bool $tamam, int $id, array $hatalar = [], int $kod = 200): void
{
    $json = strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    if ($json) {
        wp_send_json(['tamam' => $tamam, 'mesaj' => $hatalar ? '' : ($id ? b1t_t(b1t_v($tamam ? 'f_tamam' : 'f_hata', $id), b1t_dil($id)) : ''), 'hatalar' => (object) $hatalar], $tamam ? 200 : $kod);
    }
    $u = $id ? (string) get_permalink($id) : home_url('/');
    wp_safe_redirect(add_query_arg('form', $tamam ? 'tamam' : 'hata', $u).'#form-'.($id ? b1t_tur($id) : ''));
    exit;
}

/* ---------------------------------------------------------------- başvuru dosyaları */

/** Dosyanın gerçek türü ilk baytlarından okunur. */
function b1t_belge_turu(string $yol, string $ad): string
{
    $uz = strtolower(pathinfo($ad, PATHINFO_EXTENSION));
    $bas = (string) @file_get_contents($yol, false, null, 0, 8);
    $imza = ['pdf' => '%PDF', 'doc' => "\xD0\xCF\x11\xE0", 'docx' => "PK\x03\x04"];

    return isset($imza[$uz]) && strncmp($bas, $imza[$uz], 4) === 0 && is_uploaded_file($yol) ? $uz : '';
}

/** Başvuru dosyaları web'den açılamayan, adı tahmin edilemeyen bir klasörde durur. */
function b1t_belge_klasoru(): string
{
    $ad = (string) get_option('b1t_belge_klasoru', '');
    if ($ad === '') {
        $ad = 'b1-basvuru-'.strtolower(wp_generate_password(18, false));
        update_option('b1t_belge_klasoru', $ad, false);
    }
    $yol = wp_upload_dir(null, false)['basedir'].'/'.$ad;
    if (! is_dir($yol) && wp_mkdir_p($yol)) {
        file_put_contents($yol.'/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        file_put_contents($yol.'/index.php', "<?php\n");
    }

    return $yol;
}

function b1t_belge_sakla(array $g, string $uz): string
{
    $ad = wp_date('Ymd-His').'-'.strtolower(wp_generate_password(10, false)).'.'.$uz;
    $hedef = b1t_belge_klasoru().'/'.$ad;
    if (! move_uploaded_file((string) $g['tmp_name'], $hedef)) {
        return '';
    }
    @chmod($hedef, 0640);

    return $ad;
}

/** Kayıt kalıcı silinince dosyası da silinir. */
add_action('before_delete_post', function ($id) {
    if (get_post_type($id) !== 'b1t_kayit') {
        return;
    }
    $ad = basename((string) get_post_meta($id, '_b1t_dosya', true));
    $yol = $ad !== '' ? b1t_belge_klasoru().'/'.$ad : '';
    if ($yol !== '' && is_file($yol)) {
        wp_delete_file($yol);
    }
});
