<?php
defined('ABSPATH') || exit;

const B1T_YETKI = 'edit_others_pages';

/* ---------------------------------------------------------------- değer okuma ve yazma */

/** Kaydın düzenleme kutuları */
function b1t_kayit_kutulari($yazi): array
{
    $yazi = get_post($yazi);
    if (! $yazi || ! in_array($yazi->post_type, ['page', 'post', 'product'], true)) {
        return [];
    }

    return b1t_kutular(b1t_tur($yazi) ?: 'sade') + ['seo' => b1t_arama_kutusu()];
}

/** Ekranda görünen değer: kaydedilmişse o, değilse temayla gelen */
function b1t_alan_oku(array $a, int $id)
{
    $m = $a['m'] ?? '_b1t_'.$a['k'];
    if (metadata_exists('post', $id, $m)) {
        $d = get_post_meta($id, $m, true);
        if (! isset($a['m']) || $d !== '') {
            return $d;
        }
    }

    return b1t_sayfa_ilk($id)[$a['k']] ?? '';
}

/** Temayla gelen değerin aynısı kaydedilmez; böylece tema metni ile kayıt ayrı durmaz. */
function b1t_alan_yaz(array $a, int $id, $d): void
{
    $m = $a['m'] ?? '_b1t_'.$a['k'];
    $ilk = b1t_sayfa_ilk($id)[$a['k']] ?? '';
    if (isset($a['m'])) {
        $d = b1t_yaz($d, b1t_dil($id));
        $ilk = b1t_yaz($ilk, b1t_dil($id));
    }
    if (b1t_esit($a, $d, $ilk) || (isset($a['m']) && $d === '')) {
        delete_post_meta($id, $m);
    } else {
        update_post_meta($id, $m, wp_slash($d));
    }
}

function b1t_terim_ilk(int $terim): array
{
    return (array) (b1t_ilk(b1t_terim_dil($terim))['kategori'][$terim] ?? []);
}

function b1t_terim_oku(array $a, int $terim)
{
    return b1t_k($a['k'], $terim);
}

function b1t_terim_yaz(array $a, int $terim, $d): void
{
    if (b1t_esit($a, $d, b1t_terim_ilk($terim)[$a['k']] ?? '')) {
        delete_term_meta($terim, '_b1t_'.$a['k']);
    } else {
        update_term_meta($terim, '_b1t_'.$a['k'], wp_slash($d));
    }
}

function b1t_esit(array $a, $x, $y): bool
{
    $x = b1t_suz($a, $x);
    $y = b1t_suz($a, $y);
    if ($a['t'] === 'zengin') {
        $sade = function ($s) {
            $s = strtr(html_entity_decode((string) $s, ENT_QUOTES, 'UTF-8'), ['<b>' => '<strong>', '</b>' => '</strong>', "\u{a0}" => ' ']);

            return preg_replace('/\s+|<\/?p[^>]*>|<br\s*\/?>/u', '', $s);
        };

        return $sade($x) === $sade($y);
    }

    return wp_json_encode($x) === wp_json_encode($y);
}

/* ---------------------------------------------------------------- süzme */

function b1t_suz(array $alan, $d)
{
    $s = is_scalar($d) ? (string) $d : '';
    switch ($alan['t']) {
        case 'uzun':
            $s = str_replace(["\r\n", "\r"], "\n", $s);

            return trim(! empty($alan['duz']) ? b1t_duz($s) : str_replace('&amp;', '&', wp_kses($s, b1t_etiketler())));
        case 'zengin':
            return trim(wp_kses_post(str_replace(["\r\n", "\r"], "\n", $s)));
        case 'sayi':
            $s = str_replace(',', '.', trim($s));

            return is_numeric($s) ? $s : '';
        case 'gorsel':
        case 'video':
        case 'belge':
            return absint($s) ?: '';
        case 'gorseller':
            return array_values(array_unique(array_filter(array_map('absint', (array) $d))));
        case 'secim':
            return isset($alan['s'][$s]) ? $s : (string) array_key_first($alan['s']);
        case 'isaret':
            return $s === '1' ? '1' : '';
        case 'renk':
            return strtolower((string) sanitize_hex_color(trim($s)));
        case 'adres':
            return esc_url_raw(trim($s));
        case 'link':
            return b1t_link_suz($s);
        case 'gizli':
            return sanitize_key($s);
        case 'izgara':
            return b1t_izgara_suz($d);
        case 'liste':
            $l = [];
            foreach ((array) $d as $satir) {
                if (! is_array($satir)) {
                    continue;
                }
                $y = [];
                $dolu = false;
                foreach ($alan['alt'] as $a) {
                    $y[$a['k']] = b1t_suz($a, $satir[$a['k']] ?? '');
                    $dolu = $dolu || (! in_array($a['t'], ['secim', 'isaret', 'gizli'], true) && $y[$a['k']] !== '' && $y[$a['k']] !== []);
                }
                if ($dolu) {
                    $l[] = $y;
                }
            }

            return $l;
        default:
            $s = (string) preg_replace('/\s*\n\s*/', ' ', str_replace("\r", '', $s));

            return trim(! empty($alan['duz']) ? b1t_duz($s) : str_replace('&amp;', '&', wp_kses($s, b1t_etiketler())));
    }
}

/** Arama başlığı, telefon ve konu gibi yerlerde etiket kalmaz. */
function b1t_duz(string $s): string
{
    return str_replace(['&amp;', '&lt;', '&gt;', '&quot;'], ['&', '<', '>', '"'], wp_strip_all_tags($s));
}

/** Site içi adresler alan adı olmadan saklanır; site taşınınca da çalışır. */
function b1t_link_suz(string $s): string
{
    $s = trim($s);
    if ($s === '' || in_array($s, ['{katalog}', '{telefon}', '{e-posta}'], true)) {
        return $s;
    }
    $kok = untrailingslashit((string) get_option('home'));
    foreach ([$kok, preg_replace('#^https?:#', 'http:', $kok), preg_replace('#^https?:#', 'https:', $kok)] as $k) {
        if (stripos($s, $k.'/') === 0 || strcasecmp($s, $k) === 0) {
            $s = '/'.ltrim(substr($s, strlen($k)), '/');
            break;
        }
    }
    if ($s[0] === '/' && ($s[1] ?? '') !== '/') {
        return '/'.ltrim(esc_url_raw('http://a'.$s) ? substr(esc_url_raw('http://a'.$s), 8) : '', '/');
    }
    if ($s[0] !== '#' && ! preg_match('#^(https?:|mailto:|tel:)#i', $s) && preg_match('/^[^\s:]+\.[a-z]{2,}(\/|$)/i', $s)) {
        $s = 'https://'.$s;
    }

    return esc_url_raw($s, ['http', 'https', 'mailto', 'tel']);
}

function b1t_izgara_suz($d): array
{
    if (is_string($d)) {
        $d = json_decode($d, true);
    }
    $l = [];
    foreach ((array) $d as $satir) {
        if (is_array($satir)) {
            $l[] = array_map(function ($x) {
                return trim(str_replace(['&lt;', '&amp;'], ['<', '&'], sanitize_textarea_field(str_replace("\r", '', is_scalar($x) ? (string) $x : ''))));
            }, array_values($satir));
        }
    }
    while ($l && trim(implode('', end($l))) === '') {
        array_pop($l);
    }
    $en = $l ? max(array_map('count', $l)) : 0;
    while ($en > 1 && ! array_filter($l, function ($s) use ($en) { return ($s[$en - 1] ?? '') !== ''; })) {
        $en--;
    }

    return array_map(function ($s) use ($en) {
        return array_slice(array_pad($s, $en, ''), 0, $en);
    }, $l);
}

/** Yeni form sorularına kalıcı bir kod verilir. */
function b1t_kodla(array $alan, $d)
{
    if ($alan['k'] !== 'f_alanlar' || ! is_array($d)) {
        return $d;
    }
    $var = array_filter(array_column($d, 'kod'));
    foreach ($d as $i => $s) {
        if (($s['kod'] ?? '') === '') {
            $kok = substr(str_replace('-', '_', sanitize_title(remove_accents(wp_strip_all_tags((string) $s['etiket'])))), 0, 30) ?: 'alan';
            $kod = $kok;
            for ($n = 2; in_array($kod, $var, true); $n++) {
                $kod = $kok.'_'.$n;
            }
            $d[$i]['kod'] = $var[] = $kod;
        }
    }

    return $d;
}

/* ---------------------------------------------------------------- çizim */

/** Kutular: her alanın değeri $oku ile alınır, adları $on[...] olur. */
function b1t_kutu_icerigi(string $kod, array $kutu, callable $oku, string $on = 'b1t', bool $sifirla = true): void
{
    if (! empty($kutu['y'])) {
        echo '<p class="b1t-kutu-yardim">'.esc_html($kutu['y']).'</p>';
    }
    echo '<div class="b1t-alanlar">';
    foreach ($kutu['a'] as $a) {
        b1t_alan_ciz($a, $on.'['.$a['k'].']', $oku($a));
    }
    echo '</div>';
    if ($sifirla) {
        echo '<p class="b1t-sifirla"><label><input type="checkbox" name="'.esc_attr($on).'_ilk['.esc_attr($kod).']" value="1"> Kaydedince bu bölümü temanın ilk haline getir</label></p>';
    }
    echo '<input type="hidden" name="'.esc_attr($on).'_tam['.esc_attr($kod).']" value="1">';
}

function b1t_alan_ciz(array $alan, string $ad, $d): void
{
    $kimlik = 'b1t_'.trim((string) preg_replace('/[^a-z0-9_]+/i', '_', $ad), '_');
    if ($alan['t'] === 'gizli') {
        echo '<input type="hidden" name="'.esc_attr($ad).'" value="'.esc_attr(is_scalar($d) ? (string) $d : '').'">';

        return;
    }
    $ek = ! empty($alan['yalniz']) ? ' data-yalniz="'.esc_attr($alan['yalniz']).'"' : '';
    echo '<div class="b1t-alan b1t-t-'.esc_attr($alan['t']).' b1t-g'.(int) ($alan['g'] ?? 12).'"'.$ek.'>';
    if ($alan['t'] === 'isaret') {
        echo '<label class="b1t-isaret"><input type="hidden" name="'.esc_attr($ad).'" value=""><input type="checkbox" name="'.esc_attr($ad).'" id="'.esc_attr($kimlik).'" value="1"'.checked((string) (is_scalar($d) ? $d : ''), '1', false).'> '.esc_html($alan['e']).'</label></div>';

        return;
    }
    if (in_array($alan['t'], ['liste', 'gorseller', 'izgara', 'gorsel', 'video', 'belge', 'zengin'], true)) {
        echo '<p class="b1t-ad">'.esc_html($alan['e']).'</p>';
    } else {
        echo '<label class="b1t-ad" for="'.esc_attr($kimlik).'">'.esc_html($alan['e']).'</label>';
    }
    b1t_girdi($alan, $ad, $kimlik, $d);
    if (! empty($alan['y'])) {
        echo '<p class="b1t-yardim">'.esc_html($alan['y']).'</p>';
    }
    echo '</div>';
}

function b1t_girdi(array $alan, string $ad, string $kimlik, $d): void
{
    $n = 'name="'.esc_attr($ad).'" id="'.esc_attr($kimlik).'" data-k="'.esc_attr($alan['k']).'"'.(! empty($alan['say']) ? ' data-say="'.(int) $alan['say'].'"' : '');
    $m = is_scalar($d) ? (string) $d : '';
    switch ($alan['t']) {
        case 'uzun':
            echo '<textarea '.$n.' rows="'.(int) ($alan['r'] ?? 3).'">'.esc_textarea($m).'</textarea>';
            break;
        case 'zengin':
            wp_editor($m, $kimlik, ['textarea_name' => $ad, 'textarea_rows' => (int) ($alan['r'] ?? 12), 'media_buttons' => false, 'quicktags' => false, 'tinymce' => ['toolbar1' => 'formatselect,bold,italic,bullist,numlist,link,unlink,removeformat,undo,redo', 'toolbar2' => '', 'block_formats' => 'Paragraf=p;Başlık=h2;Alt başlık=h3']]);
            break;
        case 'sayi':
            echo '<input type="text" inputmode="decimal" class="b1t-kisa" '.$n.' value="'.esc_attr($m).'">';
            break;
        case 'adres':
            echo '<input type="url" '.$n.' value="'.esc_attr($m).'" placeholder="https://">';
            break;
        case 'renk':
            echo '<span class="b1t-renk"><input type="color" value="'.esc_attr($m ?: '#000000').'" aria-label="'.esc_attr($alan['e']).'"><input type="text" '.$n.' value="'.esc_attr($m).'" maxlength="7"></span>';
            break;
        case 'secim':
            echo '<select '.$n.'>';
            foreach ($alan['s'] as $k => $e) {
                echo '<option value="'.esc_attr((string) $k).'"'.selected($m, (string) $k, false).'>'.esc_html($e).'</option>';
            }
            echo '</select>';
            break;
        case 'link':
            b1t_link_girdisi($n, $m);
            break;
        case 'gorsel':
        case 'video':
        case 'belge':
            b1t_medya_girdisi($alan, $n, absint($m));
            break;
        case 'gorseller':
            echo '<div class="b1t-galeri" data-ad="'.esc_attr($ad).'[]"><input type="hidden" name="'.esc_attr($ad).'[]" value=""><ul>';
            foreach ((array) $d as $id) {
                $id = absint(is_scalar($id) ? $id : 0);
                if ($u = $id ? wp_get_attachment_image_url($id, 'medium') : '') {
                    echo '<li><img src="'.esc_url($u).'" alt="'.esc_attr((string) get_the_title($id)).'"><input type="hidden" name="'.esc_attr($ad).'[]" value="'.$id.'"><button type="button" class="b1t-cikar" aria-label="Listeden çıkar">×</button></li>';
                }
            }
            echo '</ul><button type="button" class="button b1t-galeri-sec">Fotoğraf ekle</button></div>';
            break;
        case 'izgara':
            echo '<div class="b1t-izgara"><input type="hidden" '.$n.' value="'.esc_attr((string) wp_json_encode(b1t_izgara_suz($d), JSON_UNESCAPED_UNICODE)).'"><div class="b1t-izgara-kap"></div><p><button type="button" class="button b1t-satir-ekle">Satır ekle</button> <button type="button" class="button b1t-sutun-ekle">Sütun ekle</button></p></div>';
            break;
        case 'liste':
            echo '<div class="b1t-liste'.(count($alan['alt']) > 3 ? ' b1t-katli' : '').'" data-baslik="'.esc_attr($alan['baslik'] ?? '').'"><input type="hidden" name="'.esc_attr($ad).'" value=""><div class="b1t-satirlar">';
            foreach (is_array($d) ? array_values($d) : [] as $i => $satir) {
                b1t_satir_ciz($alan, $ad, (string) $i, (array) $satir);
            }
            echo '</div><template>';
            b1t_satir_ciz($alan, $ad, '__i__', []);
            echo '</template><button type="button" class="button b1t-ekle">'.esc_html($alan['ekle'] ?? 'Satır ekle').'</button></div>';
            break;
        default:
            echo '<input type="text" '.$n.' value="'.esc_attr($m).'">';
    }
}

function b1t_satir_ciz(array $alan, string $ad, string $i, array $satir): void
{
    echo '<div class="b1t-satir"><div class="b1t-satir-ust"><span class="b1t-tut dashicons dashicons-menu" title="Sürükleyip sırala" aria-hidden="true"></span><button type="button" class="b1t-ac" aria-expanded="true"><b></b><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
    echo '<button type="button" class="b1t-yukari" aria-label="Yukarı taşı"><span class="dashicons dashicons-arrow-up-alt" aria-hidden="true"></span></button><button type="button" class="b1t-asagi" aria-label="Aşağı taşı"><span class="dashicons dashicons-arrow-down-alt" aria-hidden="true"></span></button><button type="button" class="b1t-sil">Sil</button></div><div class="b1t-ic">';
    foreach ($alan['alt'] as $a) {
        b1t_alan_ciz($a, $ad.'['.$i.']['.$a['k'].']', $satir[$a['k']] ?? '');
    }
    echo '</div></div>';
}

function b1t_medya_girdisi(array $alan, string $n, int $id): void
{
    $tur = ['gorsel' => 'image', 'video' => 'video', 'belge' => 'application/pdf'][$alan['t']];
    $u = $id && $alan['t'] === 'gorsel' ? (string) wp_get_attachment_image_url($id, 'medium') : '';
    $b = $id ? (array) wp_get_attachment_metadata($id) : [];
    $dosya = $id ? wp_basename((string) get_attached_file($id)) : '';
    $enaz = (int) ($alan['enaz'] ?? 0);
    echo '<div class="b1t-medya'.(! empty($alan['koyu']) ? ' b1t-koyu' : '').'" data-tur="'.esc_attr($tur).'"'.($enaz ? ' data-enaz="'.$enaz.'"' : '').'><input type="hidden" '.$n.' value="'.($id ?: '').'">';
    echo '<span class="b1t-onizle">'.($u !== '' ? '<img src="'.esc_url($u).'" alt="">' : '').'</span><span class="b1t-medya-ic"><span class="b1t-dosya">'.esc_html($dosya.(! empty($b['width']) && ! empty($b['height']) ? ' · '.$b['width'].' × '.$b['height'] : '')).'</span>';
    echo '<span class="b1t-kucuk"'.($enaz && ! empty($b['width']) && $b['width'] < $enaz ? '' : ' hidden').'>Geniş ekranda bulanık görünebilir, en az '.$enaz.' piksel genişlik önerilir.</span>';
    echo '<span><button type="button" class="button b1t-sec">'.($id ? 'Değiştir' : 'Seç').'</button> <button type="button" class="button-link b1t-kaldir"'.($id ? '' : ' hidden').'>Kaldır</button></span></span></div>';
}

/** Bağlantı kutusunda seçilebilen sayfalar */
function b1t_baglantilar(string $dil): array
{
    static $b = [];
    if (isset($b[$dil])) {
        return $b[$dil];
    }
    $kisa = function ($u) {
        return is_string($u) ? b1t_link_suz($u) : '';
    };
    $g = ['Sayfalar' => [$dil === 'tr' ? '/tr/products/' : '/products/' => 'Ürünler'], 'Ürün kategorileri' => [], 'Haberler' => [], 'Diğer' => ['{katalog}' => 'Katalog (PDF)', '{telefon}' => 'Telefonla ara', '{e-posta}' => 'E-posta yaz']];
    foreach (get_posts(['post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC', 'lang' => $dil, 'suppress_filters' => false, 'no_found_rows' => true]) as $y) {
        $g['Sayfalar'][$kisa(get_permalink($y))] = $y->post_title;
    }
    foreach (b1t_acik_terimler() as $t) {
        if (b1t_terim_dil($t) === $dil && ($terim = get_term($t, 'product_category')) instanceof WP_Term) {
            $g['Ürün kategorileri'][$kisa(get_term_link($terim))] = $terim->name;
        }
    }
    foreach (get_posts(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 30, 'lang' => $dil, 'suppress_filters' => false, 'no_found_rows' => true]) as $y) {
        $g['Haberler'][$kisa(get_permalink($y))] = $y->post_title;
    }
    unset($g['Sayfalar'][''], $g['Ürün kategorileri'][''], $g['Haberler']['']);

    return $b[$dil] = array_filter($g);
}

/** Düzenlenen ekranın dili */
function b1t_ekran_dili(string $yeni = ''): string
{
    static $dil = 'en';
    if ($yeni !== '') {
        $dil = $yeni;
    }

    return $dil;
}

function b1t_link_girdisi(string $n, string $m): void
{
    $duz = function ($s) {
        return $s !== '' && $s[0] === '/' ? '/'.trim($s, '/') : $s;
    };
    $secili = false;
    $h = '';
    foreach (b1t_baglantilar(b1t_ekran_dili()) as $grup => $l) {
        $h .= '<optgroup label="'.esc_attr($grup).'">';
        foreach ($l as $u => $ad) {
            $bu = $m !== '' && $duz((string) $u) === $duz($m);
            $secili = $secili || $bu;
            $h .= '<option value="'.esc_attr((string) $u).'"'.($bu ? ' selected' : '').'>'.esc_html($ad).'</option>';
        }
        $h .= '</optgroup>';
    }
    echo '<div class="b1t-link"><select aria-label="Gideceği sayfa"><option value="">Seçilmedi</option>'.$h.'<option value="*"'.($m !== '' && ! $secili ? ' selected' : '').'>Başka bir adres…</option></select><input type="text" '.$n.' value="'.esc_attr($m).'" placeholder="https://"'.($m === '' || $secili ? ' hidden' : '').'></div>';
}

/* ---------------------------------------------------------------- iki dil arasında fotoğraf */

/** Bir dilde değişen fotoğraf, öteki dilde de aynı fotoğraf duruyorsa orada da değişir. */
function b1t_foto_esle(array $a, $eski, $yeni, $oteki)
{
    $foto = ['gorsel', 'gorseller', 'video'];
    if (in_array($a['t'], $foto, true)) {
        return b1t_esit($a, $eski, $oteki) && ! b1t_esit($a, $eski, $yeni) ? $yeni : null;
    }
    if ($a['t'] !== 'liste' || ! is_array($eski) || ! is_array($yeni) || ! is_array($oteki) || count($eski) !== count($oteki)) {
        return null;
    }
    $eski = array_values($eski);
    $yeni = array_values($yeni);
    $oteki = array_values($oteki);
    $fotolar = array_filter($a['alt'], function ($b) use ($foto) { return in_array($b['t'], $foto, true); });
    if (! $fotolar) {
        return null;
    }
    $imza = function ($satir) use ($a, $foto) {
        $h = [];
        foreach ($a['alt'] as $b) {
            if (! in_array($b['t'], $foto, true)) {
                $h[] = b1t_suz($b, $satir[$b['k']] ?? '');
            }
        }

        return (string) wp_json_encode($h);
    };
    $ei = array_map($imza, $eski);
    $yi = array_map($imza, $yeni);
    if (count(array_unique(array_merge($ei, $yi))) < 2) {
        /* yalnız fotoğraftan oluşan liste: sırası ve sayısı da aynı kalır */
        return b1t_esit($a, $eski, $oteki) && ! b1t_esit($a, $eski, $yeni) ? $yeni : null;
    }
    /* satırın eski yeri yazılarından bulunur; yer değiştiren satırın fotoğrafı değişmiş sayılmaz */
    $yer = [];
    $bos = array_keys($eski);
    foreach ($yi as $i => $x) {
        $aday = array_values(array_filter($bos, function ($j) use ($ei, $x) { return $ei[$j] === $x; }));
        if ($aday) {
            $yer[$i] = in_array($i, $aday, true) ? $i : $aday[0];
            $bos = array_diff($bos, [$yer[$i]]);
        }
    }
    foreach (count($eski) === count($yeni) ? array_keys($yeni) : [] as $i) {
        if (isset($yer[$i]) || ! in_array($i, $bos, true)) {
            continue;
        }
        foreach ($a['alt'] as $b) {
            if (! in_array($b['t'], array_merge($foto, ['secim', 'isaret', 'gizli']), true) && ($x = b1t_suz($b, $yeni[$i][$b['k']] ?? '')) !== '' && $x !== [] && $x === b1t_suz($b, $eski[$i][$b['k']] ?? '')) {
                $yer[$i] = $i;
                break;
            }
        }
    }
    $degisti = false;
    foreach ($yer as $i => $j) {
        foreach ($fotolar as $b) {
            $e = $eski[$j][$b['k']] ?? '';
            if (! b1t_esit($b, $e, $yeni[$i][$b['k']] ?? '') && b1t_esit($b, $e, $oteki[$j][$b['k']] ?? '')) {
                $oteki[$j][$b['k']] = $yeni[$i][$b['k']] ?? '';
                $degisti = true;
            }
        }
    }

    return $degisti ? $oteki : null;
}

/* ---------------------------------------------------------------- sayfa, haber ve ürün ekranı */

add_action('add_meta_boxes', function ($tur, $yazi) {
    if (! $yazi instanceof WP_Post || ! in_array($yazi->post_type, ['page', 'post', 'product'], true)) {
        return;
    }
    b1t_ekran_dili(b1t_dil($yazi->ID));
    $ilkli = b1t_alanli_sayfa($yazi);
    foreach (b1t_kayit_kutulari($yazi) as $kod => $kutu) {
        add_meta_box('b1t-'.$kod, $kutu['b'], function ($yazi) use ($kod, $kutu, $ilkli) {
            wp_nonce_field('b1t_kaydet', 'b1t_belge', false);
            b1t_kutu_icerigi($kod, $kutu, function ($a) use ($yazi) {
                return b1t_alan_oku($a, $yazi->ID);
            }, 'b1t', $ilkli);
        }, $yazi->post_type, 'normal', $kod === 'seo' ? 'default' : 'high');
    }
    if ($yazi->post_type !== 'page') {
        add_meta_box('postexcerpt', $yazi->post_type === 'post' ? 'Kısa özet: haber listesinde ve arama sonuçlarında görünür' : 'Kısa özet: ürün listesinde ve sayfa başında görünür', 'post_excerpt_meta_box', $yazi->post_type, 'normal', 'core');
    }
}, 10, 2);

/** Gönderilen kutuların süzülmüş değerleri: [alan, değer, ilk hale dönsün mü] */
function b1t_gelen_alanlar(array $kutular, string $on = 'b1t'): array
{
    $gelen = (array) wp_unslash($_POST[$on] ?? []);
    $tam = (array) ($_POST[$on.'_tam'] ?? []);
    $ilk = (array) ($_POST[$on.'_ilk'] ?? []);
    $l = [];
    foreach ($kutular as $kod => $kutu) {
        if (empty($tam[$kod])) {
            continue;
        }
        foreach ($kutu['a'] as $a) {
            $l[] = [$a, b1t_kodla($a, b1t_suz($a, $gelen[$a['k']] ?? '')), ! empty($ilk[$kod])];
        }
    }

    return $l;
}

add_action('save_post', function ($id, $yazi) {
    if (! isset($_POST['b1t_belge']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['b1t_belge'])), 'b1t_kaydet')) {
        return;
    }
    if (wp_is_post_revision($id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || ! current_user_can('edit_post', $id) || (int) ($_POST['post_ID'] ?? 0) !== (int) $id) {
        return;
    }
    $oteki = ! empty($_POST['b1t_foto_esle']) && function_exists('pll_get_post') ? (int) pll_get_post($id, b1t_dil($id) === 'tr' ? 'en' : 'tr') : 0;
    $oteki = $oteki && $oteki !== (int) $id && current_user_can('edit_post', $oteki) && b1t_tur($oteki) === b1t_tur($id) ? $oteki : 0;
    foreach (b1t_gelen_alanlar(b1t_kayit_kutulari($yazi)) as [$a, $d, $ilk]) {
        $eski = b1t_alan_oku($a, $id);
        if ($ilk) {
            delete_post_meta($id, $a['m'] ?? '_b1t_'.$a['k']);
            continue;
        }
        b1t_alan_yaz($a, $id, $d);
        if ($oteki && ($h = b1t_foto_esle($a, $eski, $d, b1t_alan_oku($a, $oteki))) !== null) {
            b1t_alan_yaz($a, $oteki, $h);
        }
    }
}, 10, 2);

/** Önizlemede kaydedilmemiş alanlar da görünür. */
add_action('wp_creating_autosave', function ($otomatik) {
    $otomatik = (array) $otomatik;
    $id = (int) ($otomatik['post_parent'] ?? 0);
    $hedef = (int) ($otomatik['ID'] ?? 0);
    if (! $id || ! $hedef || ! isset($_POST['b1t_belge']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['b1t_belge'])), 'b1t_kaydet')) {
        return;
    }
    foreach (b1t_gelen_alanlar(b1t_kayit_kutulari($id)) as [$a, $d, $ilk]) {
        update_metadata('post', $hedef, $a['m'] ?? '_b1t_'.$a['k'], wp_slash($ilk ? (b1t_sayfa_ilk($id)[$a['k']] ?? '') : $d));
    }
}, 20);

/** Yalnız alanlar değişmişse de önizleme kaydı yenilenir. */
add_filter('_wp_post_revision_fields', function ($alanlar) {
    if (is_admin() && isset($_POST['b1t_onizleme']) && sanitize_key(wp_unslash($_POST['wp-preview'] ?? '')) === 'dopreview') {
        $alanlar['b1t_onizleme'] = 'Alanlar';
    }

    return $alanlar;
});

/** Alan değişiklikleri sürümlerde de saklanır, eski sürüme dönülebilir. */
add_filter('wp_post_revision_meta_keys', function ($anahtarlar, $tur) {
    $liste = ['post' => ['yazi'], 'product' => ['urun'], 'page' => ['ana', 'kurumsal', 'hakkimizda', 'misyon', 'kariyer', 'iletisim', 'kvkk', 'haberler', 'sade']][$tur] ?? [];
    foreach ($liste as $t) {
        foreach (b1t_kutular($t) + ['seo' => b1t_arama_kutusu()] as $kutu) {
            foreach ($kutu['a'] as $a) {
                $anahtarlar[] = $a['m'] ?? '_b1t_'.$a['k'];
            }
        }
    }

    return array_values(array_unique($anahtarlar));
}, 10, 2);

/** Bölümleri alanlardan kurulan sayfalarda boş yazı alanı gösterilmez. */
function b1t_alanli_sayfa($yazi): bool
{
    $yazi = get_post($yazi);

    return $yazi && $yazi->post_type === 'page' && ! in_array(b1t_tur($yazi), ['sade', ''], true);
}
add_action('load-post.php', function () {
    $id = absint($_GET['post'] ?? $_POST['post_ID'] ?? 0);
    if ($id && b1t_alanli_sayfa($id)) {
        remove_post_type_support('page', 'editor');
        remove_post_type_support('page', 'thumbnail');
    }
});
/** Haberler sayfasında WordPress'in "bu sayfa düzenlenemez" uyarısı gereksizdir. */
add_action('edit_form_after_title', function ($yazi) {
    if (b1t_alanli_sayfa($yazi)) {
        remove_action('edit_form_after_title', '_wp_posts_page_notice');
    }
}, 5);
add_filter('hidden_meta_boxes', function ($l, $ekran) {
    return in_array($ekran->post_type ?? '', ['post', 'product'], true) ? array_values(array_diff((array) $l, ['postexcerpt'])) : $l;
}, 10, 2);

/** Başlığın altında: hangi dil, öteki dilin ekranı */
add_action('edit_form_after_title', function ($yazi) {
    if (! in_array($yazi->post_type, ['page', 'post', 'product'], true) || $yazi->post_status === 'auto-draft') {
        return;
    }
    echo '<input type="hidden" name="b1t_onizleme" value="1">';
    $dil = b1t_dil($yazi->ID);
    $oteki = function_exists('pll_get_post') ? (int) pll_get_post($yazi->ID, $dil === 'tr' ? 'en' : 'tr') : 0;
    b1t_dil_seridi($dil, $oteki && $oteki !== $yazi->ID ? (string) get_edit_post_link($oteki, 'raw') : '', $yazi->post_status === 'publish' ? (string) get_permalink($yazi) : '');
}, 20);

function b1t_dil_seridi(string $dil, string $oteki, string $adres): void
{
    $ad = $dil === 'tr' ? 'Türkçe' : 'İngilizce';
    $oad = $dil === 'tr' ? 'İngilizce' : 'Türkçe';
    echo '<div class="b1t-serit"><b>'.$ad.' sayfa</b><span>'.($oteki !== '' ? '<a href="'.esc_url($oteki).'">'.$oad.' olanı düzenle</a>' : $oad.' karşılığı yok').'</span>'.($adres !== '' ? '<span><a href="'.esc_url($adres).'" target="_blank">Sitede gör</a></span>' : '');
    echo $oteki !== '' ? '<label><input type="checkbox" name="b1t_foto_esle" value="1" checked> Değişen fotoğrafları '.$oad.' sayfada da değiştir</label>' : '';
    echo '</div>';
}

/* ---------------------------------------------------------------- kategori ekranı */

add_action('product_category_edit_form', function ($terim) {
    $id = (int) $terim->term_id;
    $dil = b1t_terim_dil($id);
    b1t_ekran_dili($dil);
    $oteki = function_exists('pll_get_term') ? (int) pll_get_term($id, $dil === 'tr' ? 'en' : 'tr') : 0;
    $u = get_term_link($terim);
    wp_nonce_field('b1t_terim_'.$id, 'b1t_belge', false);
    b1t_dil_seridi($dil, $oteki && $oteki !== $id ? (string) get_edit_term_link($oteki, 'product_category') : '', is_string($u) ? $u : '');
    foreach (b1t_kutular('kategori') as $kod => $kutu) {
        echo '<section class="b1t-kutu"><h2>'.esc_html($kutu['b']).'</h2>';
        b1t_kutu_icerigi($kod, $kutu, function ($a) use ($id) {
            return b1t_terim_oku($a, $id);
        });
        echo '</section>';
    }
});

add_action('edited_product_category', function ($id) {
    $id = (int) $id;
    if (! isset($_POST['b1t_belge']) || (int) ($_POST['tag_ID'] ?? 0) !== $id || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['b1t_belge'])), 'b1t_terim_'.$id) || ! current_user_can('edit_term', $id)) {
        return;
    }
    $oteki = ! empty($_POST['b1t_foto_esle']) && function_exists('pll_get_term') ? (int) pll_get_term($id, b1t_terim_dil($id) === 'tr' ? 'en' : 'tr') : 0;
    $oteki = $oteki !== $id ? $oteki : 0;
    foreach (b1t_gelen_alanlar(b1t_kutular('kategori')) as [$a, $d, $ilk]) {
        $eski = b1t_terim_oku($a, $id);
        if ($ilk) {
            delete_term_meta($id, '_b1t_'.$a['k']);
            continue;
        }
        b1t_terim_yaz($a, $id, $d);
        if ($oteki && ($h = b1t_foto_esle($a, $eski, $d, b1t_terim_oku($a, $oteki))) !== null) {
            b1t_terim_yaz($a, $oteki, $h);
        }
    }
    b1t_onbellek_bosalt();
});
add_filter('product_category_row_actions', function ($l, $terim) {
    if (in_array((int) $terim->term_id, b1t_kapali_terimler(), true)) {
        unset($l['view']);
    }

    return $l;
}, 10, 2);

/* ---------------------------------------------------------------- ortam */

add_filter('attachment_fields_to_edit', function ($alanlar, $ek) {
    if (! wp_attachment_is_image($ek->ID)) {
        return $alanlar;
    }
    $alanlar['b1t_alt_tr'] = ['label' => 'Alternatif metin (Türkçe)', 'input' => 'text', 'value' => (string) get_post_meta($ek->ID, '_b1t_alt_tr', true)];
    $alanlar['b1t_beyaz'] = ['label' => 'Beyaz zeminli ürün', 'input' => 'html', 'html' => '<input type="hidden" name="attachments['.$ek->ID.'][b1t_beyaz]" value="0"><label><input type="checkbox" name="attachments['.$ek->ID.'][b1t_beyaz]" value="1"'.checked(b1t_beyaz_zemin($ek->ID), true, false).'> Kenarında beyaz boşlukla göster</label>'];

    return $alanlar;
}, 10, 2);
add_filter('attachment_fields_to_save', function ($yazi, $gelen) {
    $id = (int) $yazi['ID'];
    if (isset($gelen['b1t_alt_tr'])) {
        $d = sanitize_text_field((string) $gelen['b1t_alt_tr']);
        $d === '' ? delete_post_meta($id, '_b1t_alt_tr') : update_post_meta($id, '_b1t_alt_tr', $d);
    }
    if (isset($gelen['b1t_beyaz'])) {
        $d = (string) $gelen['b1t_beyaz'] === '1';
        if ($d !== b1t_beyaz_zemin($id)) {
            update_post_meta($id, '_b1t_beyaz', $d ? '1' : '0');
        }
    }

    return $yazi;
}, 10, 2);

/* ---------------------------------------------------------------- dosyalar */

add_action('admin_enqueue_scripts', function ($ekran) {
    $e = get_current_screen();
    $kayit = in_array($ekran, ['post.php', 'post-new.php'], true) && in_array($e->post_type ?? '', ['page', 'post', 'product', 'b1t_kayit'], true);
    $terim = in_array($ekran, ['term.php', 'edit-tags.php'], true) && ($e->taxonomy ?? '') === 'product_category';
    $liste = $ekran === 'edit.php' && ($e->post_type ?? '') === 'b1t_kayit';
    if (! $kayit && ! $terim && ! $liste && ! isset($_GET['page']) || (isset($_GET['page']) && strpos((string) wp_unslash($_GET['page']), 'b1t') !== 0)) {
        return;
    }
    wp_enqueue_media();
    wp_enqueue_style('b1t-yonetim', B1T_URL.'/varlik/css/yonetim.css', [], b1t_surum('varlik/css/yonetim.css'));
    wp_enqueue_script('b1t-yonetim', B1T_URL.'/varlik/js/yonetim.js', ['jquery', 'jquery-ui-sortable'], b1t_surum('varlik/js/yonetim.js'), true);
});
