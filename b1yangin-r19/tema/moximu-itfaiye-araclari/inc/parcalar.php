<?php
defined('ABSPATH') || exit;

/** Ortam görseli, ekrana uyan boyuyla */
function b1t_gorsel($id, string $boylar = '100vw', array $o = []): string
{
    $id = absint(is_scalar($id) ? $id : 0);
    if (! $id || ! wp_attachment_is_image($id)) {
        return '';
    }
    $o += ['sizes' => $boylar, 'alt' => b1t_alt($id), 'decoding' => 'async', 'loading' => 'lazy'];
    if ($o['loading'] === '') {
        unset($o['loading']);
    }

    return wp_get_attachment_image($id, 'full', false, $o);
}

/** Görselin eni boyuna oranla 'yatay', 'dikey' ya da 'kare' */
function b1t_yon($id): float
{
    $m = wp_get_attachment_metadata(absint($id));

    return ! empty($m['width']) && ! empty($m['height']) ? $m['width'] / $m['height'] : 1.5;
}

/** Beyaz zeminli ürün görselleri kenar boşluğuyla gösterilir. */
function b1t_beyaz_zemin(int $id): bool
{
    $d = get_post_meta($id, '_b1t_beyaz', true);

    return $d !== '' ? $d === '1' : in_array($id, [141, 142, 143, 144, 145, 789, 793, 794, 795], true);
}

/** Logo gibi zemini boş görseller beyaz kutuda durur, fotoğraflar kendi oranında. */
function b1t_logo_mu(int $id): bool
{
    $d = get_post_meta($id, '_b1t_beyaz', true);

    return $d !== '' ? $d === '1' : in_array(get_post_mime_type($id), ['image/png', 'image/gif', 'image/svg+xml'], true);
}

function b1t_dugme($yazi, $link, string $sinif = 'ana', string $simge = '', string $ek = ''): string
{
    $yazi = trim(b1t_t($yazi));
    $u = b1t_link($link);
    if ($yazi === '' || $u === '') {
        return '';
    }

    return '<a class="dugme dugme-'.esc_attr($sinif).'" href="'.esc_url($u).'"'.b1t_hedef($u).$ek.'><span>'.$yazi.'</span>'.($simge ? b1t_simge($simge, 18) : '').'</a>';
}

/** Bölüm başındaki ince çizgi, sıra numarası ve ad */
function b1t_bolum_adi($yazi): string
{
    static $n = 0;
    $yazi = b1t_t($yazi);
    $n++;

    return $yazi === '' ? '' : '<p class="bolum-adi gel"><b>'.sprintf('%02d', $n).'</b><span>'.$yazi.'</span></p>';
}

function b1t_ust_yazi($yazi, string $sinif = ''): string
{
    $yazi = b1t_t($yazi);

    return $yazi === '' ? '' : '<p class="ust-yazi'.($sinif ? ' '.$sinif : '').'">'.$yazi.'</p>';
}

/** Sayfa başındaki fotoğraflı bölüm */
function b1t_acilis(array $a): void
{
    $a += ['sinif' => '', 'ust' => '', 'baslik' => '', 'metin' => '', 'gorsel' => 0, 'video' => 0, 'dugmeler' => '', 'yan' => '', 'etiket' => 'h1'];
    echo '<section class="acilis '.esc_attr($a['sinif']).'">';
    $video = absint($a['video']) ? (string) wp_get_attachment_url(absint($a['video'])) : '';
    $foto = b1t_gorsel($a['gorsel'], '100vw', ['loading' => '', 'fetchpriority' => $video ? 'auto' : 'high', 'class' => 'acilis-gorsel', 'alt' => '']);
    if ($video) {
        $kapak = (string) wp_get_attachment_image_url(absint($a['gorsel']), 'full');
        echo '<div class="acilis-foto"><video class="acilis-gorsel" src="'.esc_url($video).'"'.($kapak ? ' poster="'.esc_url($kapak).'"' : '').' autoplay muted loop playsinline preload="auto" aria-hidden="true" tabindex="-1"></video></div>';
    } elseif ($foto) {
        echo '<div class="acilis-foto" data-buyu>'.$foto.'</div>';
    }
    echo '<div class="acilis-ic"><span class="acilis-cizgi gel" aria-hidden="true"></span>';
    echo b1t_ust_yazi($a['ust'], 'gel');
    if (($baslik = b1t_t($a['baslik'])) !== '') {
        echo '<'.$a['etiket'].' class="acilis-baslik gel" style="--sira:1">'.$baslik.'</'.$a['etiket'].'>';
    }
    if (($metin = b1t_t($a['metin'])) !== '') {
        echo '<p class="acilis-metin gel" style="--sira:2">'.$metin.'</p>';
    }
    if ($a['dugmeler'] !== '') {
        echo '<div class="dugmeler gel" style="--sira:2">'.$a['dugmeler'].'</div>';
    }
    echo '</div>'.$a['yan'].'</section>';
}

/** Alanlardan sayfa açılışı */
function b1t_sayfa_acilisi(int $id, array $ek = []): void
{
    b1t_acilis($ek + [
        'ust' => b1t_v('ust', $id), 'baslik' => b1t_v('baslik', $id) ?: get_the_title($id), 'metin' => b1t_v('metin', $id), 'gorsel' => b1t_v('gorsel', $id),
    ]);
}

/** Fotoğraflı bağlantı kartı */
function b1t_kart(array $k, int $sira = 0, string $etiket = 'h2', string $sinif = '', string $boylar = ''): string
{
    $u = b1t_link($k['link'] ?? '');
    $ad = b1t_t($k['baslik'] ?? '');
    if ($ad === '') {
        return '';
    }
    $foto = b1t_gorsel($k['gorsel'] ?? 0, $boylar ?: '(max-width:767px) 100vw, (max-width:1024px) 50vw, 33vw', ['alt' => '']);
    $h = '<span class="kart-foto">'.$foto.'</span><span class="kart-ic"><'.$etiket.' class="kart-ad">'.$ad.'</'.$etiket.'>';
    $h .= ($metin = b1t_t($k['metin'] ?? '')) !== '' ? '<span class="kart-metin">'.$metin.'</span>' : '';
    $h .= ($u !== '' ? b1t_simge('ok', 18) : '').'</span>';
    $o = ' class="kart gel'.($sinif ? ' '.$sinif : '').'" style="--sira:'.$sira.'"';

    return $u !== '' ? '<a'.$o.' href="'.esc_url($u).'"'.b1t_hedef($u).'>'.$h.'</a>' : '<div'.$o.'>'.$h.'</div>';
}

/** Kurumsal sayfasının dildeki karşılığı: kartların kaynağı */
function b1t_kurumsal_sayfa(): int
{
    static $b = [];
    $dil = b1t_dil();
    if (! isset($b[$dil])) {
        $id = 0;
        foreach (get_posts(['post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 5, 'meta_key' => '_wp_page_template', 'meta_value' => 'sablon-kurumsal.php', 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids', 'lang' => $dil, 'no_found_rows' => true]) as $p) {
            if (b1t_dil($p) === $dil) {
                $id = (int) $p;
                break;
            }
        }
        if (! $id && ($s = get_page_by_path($dil === 'tr' ? 'kurumsal' : 'company'))) {
            $id = (int) $s->ID;
        }
        $b[$dil] = $id;
    }

    return $b[$dil];
}

/** Kurumsal kartları; açık olan sayfanın kendi kartı listeden çıkar. */
function b1t_kurumsal_kartlari(string $baslik = '', bool $hepsi = false): void
{
    $kaynak = b1t_kurumsal_sayfa();
    $kartlar = $kaynak ? b1t_vl('kartlar', $kaynak) : (b1t_ilk(b1t_dil())['kurumsal']['kartlar'] ?? []);
    $burasi = $hepsi ? '' : b1t_yol(is_home() ? (string) get_permalink((int) get_queried_object_id()) : (string) get_permalink());
    $h = '';
    $n = 0;
    foreach ($kartlar as $k) {
        if (! $hepsi && b1t_yol(b1t_link($k['link'] ?? '')) === $burasi) {
            continue;
        }
        $h .= b1t_kart((array) $k, $n++ % 4, $baslik !== '' ? 'h3' : 'h2', '', $hepsi ? '(max-width:767px) 100vw, (max-width:1024px) 50vw, 25vw' : '(max-width:767px) 100vw, 33vw');
    }
    if ($h === '') {
        return;
    }
    if (($baslik = b1t_t($baslik)) !== '') {
        echo '<section class="bolum kesfet"><div class="sar"><h2 class="baslik-orta gel">'.$baslik.'</h2></div></section>';
    }
    echo '<section class="bolum kartlar kartlar-'.($hepsi ? 'dort' : 'uc').'"><div class="sar"><div class="kart-sira">'.$h.'</div></div></section>';
}

/** Kuruluş yazısı: kurumsal, haberler ve ürün sayfalarında ortaktır. */
function b1t_kurulus(array $k = []): void
{
    $k += ['ust' => b1t_o('ku_ust'), 'baslik' => b1t_o('ku_baslik'), 'metin' => b1t_o('ku_metin')];
    if (b1t_t($k['baslik']) === '' && b1t_t($k['metin']) === '') {
        return;
    }
    echo '<section class="bolum kurulus"><div class="sar"><div class="kurulus-ic gel"><div>'.b1t_ust_yazi($k['ust']);
    echo b1t_t($k['baslik']) !== '' ? '<h2 class="kurulus-baslik">'.b1t_t($k['baslik']).'</h2>' : '';
    echo '</div><p class="kurulus-metin">'.b1t_t($k['metin']).'</p></div></div></section>';
}

/** Haber kartı */
function b1t_haber_karti(WP_Post $y, int $sira = 0, string $etiket = 'h2'): string
{
    $ozet = trim(wp_strip_all_tags($y->post_excerpt !== '' ? $y->post_excerpt : strip_shortcodes($y->post_content)));
    if (mb_strlen($ozet) > 220) {
        $ozet = rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($ozet, 0, 200)), ' ,.;:').'…';
    }
    $foto = b1t_gorsel(get_post_thumbnail_id($y), '(max-width:767px) 100vw, (max-width:1024px) 50vw, 33vw', ['alt' => '']);
    $h = '<a class="haber gel" style="--sira:'.$sira.'" href="'.esc_url(get_permalink($y)).'">'.($foto ? '<span class="haber-foto'.(b1t_logo_mu((int) get_post_thumbnail_id($y)) ? '' : ' haber-foto-resim').'">'.$foto.'</span>' : '');
    $h .= '<span class="haber-ic"><span class="haber-ust">'.(($e = b1t_t(b1t_o('h_etiket'))) !== '' ? '<b>'.$e.'</b>' : '').'<time datetime="'.esc_attr(get_the_date('Y-m-d', $y)).'">'.esc_html(get_the_date('d.m.Y', $y)).'</time></span>';
    $h .= '<'.$etiket.' class="haber-ad">'.esc_html(get_the_title($y)).'</'.$etiket.'>'.($ozet !== '' ? '<span class="haber-ozet">'.esc_html($ozet).'</span>' : '');

    return $h.(($d = b1t_t(b1t_o('h_devam'))) !== '' ? '<span class="haber-devam">'.$d.b1t_simge('ok', 18).'</span>' : '').'</span></a>';
}

/** Kategori ve ürün sayfasındaki teknik tablo */
function b1t_tablo(array $t): string
{
    $satirlar = array_values(array_filter((array) ($t['satirlar'] ?? []), function ($s) {
        return is_array($s) && trim(implode('', array_map('strval', $s))) !== '';
    }));
    if (! $satirlar) {
        return '';
    }
    $hucre = function ($x) {
        return nl2br(esc_html(b1t_yaz($x)), false);
    };
    $baslik = b1t_yaz($t['baslik'] ?? '');
    if (($t['bicim'] ?? 'iki') === 'iki') {
        $h = $baslik !== '' ? '<thead><tr><th colspan="2" scope="colgroup">'.esc_html($baslik).'</th></tr></thead>' : '';
        $h .= '<tbody>';
        foreach ($satirlar as $s) {
            $h .= '<tr><th scope="row">'.$hucre($s[0] ?? '').'</th><td>'.$hucre($s[1] ?? '').'</td></tr>';
        }

        return '<div class="tablo"><table>'.$h.'</tbody></table></div>';
    }
    $en = max(array_map('count', $satirlar));
    $h = $baslik !== '' ? '<caption>'.esc_html($baslik).'</caption>' : '';
    $h .= '<thead><tr>';
    for ($i = 0; $i < $en; $i++) {
        $h .= '<th scope="col">'.$hucre($satirlar[0][$i] ?? '').'</th>';
    }
    $h .= '</tr></thead><tbody>';
    foreach (array_slice($satirlar, 1) as $s) {
        $h .= '<tr>';
        for ($i = 0; $i < $en; $i++) {
            $h .= $i ? '<td>'.$hucre($s[$i] ?? '').'</td>' : '<th scope="row">'.$hucre($s[0] ?? '').'</th>';
        }
        $h .= '</tr>';
    }

    return '<div class="tablo tablo-genis" tabindex="0" role="region" aria-label="'.esc_attr($baslik ?: (string) ($satirlar[0][0] ?? '')).'"><table>'.$h.'</tbody></table></div>';
}

/** Tabloların yan yana ya da tek sütun dizilişi */
function b1t_tablolar(array $tablolar): string
{
    $h = '';
    $genis = false;
    $n = 0;
    foreach ($tablolar as $t) {
        if (is_array($t) && ($c = b1t_tablo($t)) !== '') {
            $h .= $c;
            $n++;
            $genis = $genis || ($t['bicim'] ?? 'iki') !== 'iki';
        }
    }

    return $h === '' ? '' : '<div class="tablolar'.($genis ? '' : ($n > 1 ? ' tablolar-iki' : ' tablolar-tek')).' gel">'.$h.'</div>';
}

/** Fotoğraf şeridi */
function b1t_serit(array $ids, string $ad): string
{
    $h = '';
    $n = 0;
    foreach ($ids as $id) {
        $id = absint($id);
        $g = b1t_gorsel($id, '(max-width:767px) 82vw, (max-width:1024px) 33vw, 324px', ['alt' => b1t_alt($id) ?: $ad]);
        if ($g !== '') {
            $n++;
            $h .= '<a class="kare'.(b1t_beyaz_zemin($id) ? ' kare-beyaz' : '').'" href="'.esc_url((string) wp_get_attachment_image_url($id, 'full')).'" data-buyut>'.$g.'</a>';
        }
    }
    if ($h === '') {
        return '';
    }
    $once = esc_attr(b1t_o('h_once'));
    $sonra = esc_attr(b1t_o('h_sonra'));

    return '<div class="serit gel" data-serit><div class="serit-yol" tabindex="0" role="group" aria-label="'.esc_attr($ad).'">'.$h.'</div>'
        .'<button type="button" class="serit-ok serit-once" aria-label="'.$once.'" disabled>'.b1t_simge('sol', 22).'</button><button type="button" class="serit-ok serit-sonra" aria-label="'.$sonra.'">'.b1t_simge('sag', 22).'</button><div class="noktalar"></div></div>';
}

/** Kategori ve ürün açılışındaki sayfa düğmeleri */
function b1t_kategori_dugmeleri(string $burasi = ''): string
{
    $h = '';
    foreach (b1t_ol('ka_dugmeler') as $d) {
        $u = b1t_link($d['link'] ?? '');
        $bu = $burasi !== '' && b1t_yol($u) === b1t_yol($burasi);
        $h .= b1t_dugme($d['yazi'] ?? '', $d['link'] ?? '', $bu ? 'acik secili' : 'acik', '', $bu ? ' aria-current="page"' : '');
    }

    return $h.b1t_dugme(b1t_o('ka_katalog'), '{katalog}', 'acik');
}

/** Sosyal medya hesapları: ad => [adres, simge] */
function b1t_sosyal(): array
{
    $l = [];
    foreach (['linkedin' => 'LinkedIn', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'x' => 'X', 'facebook' => 'Facebook'] as $k => $ad) {
        if (($u = trim((string) b1t_f($k))) !== '') {
            $l[$k] = [$ad, $u];
        }
    }

    return $l;
}

/** Sayfa numaraları */
function b1t_sayfalama(): void
{
    $l = paginate_links(['type' => 'array', 'mid_size' => 1, 'prev_text' => b1t_simge('sol', 18).'<span class="gizli">'.esc_html(b1t_o('h_once')).'</span>', 'next_text' => '<span class="gizli">'.esc_html(b1t_o('h_sonra')).'</span>'.b1t_simge('sag', 18)]);
    if ($l) {
        echo '<nav class="sayfalar" aria-label="'.esc_attr(b1t_sec('Pages', 'Sayfalar')).'">'.implode('', $l).'</nav>';
    }
}

/** Üst menü; menü atanmamışsa temayla gelen bağlantılar çizilir. */
function b1t_menu(): void
{
    if (has_nav_menu('ust')) {
        wp_nav_menu(['theme_location' => 'ust', 'container' => false, 'menu_class' => 'menu-liste', 'menu_id' => '', 'depth' => 2, 'fallback_cb' => false, 'walker' => new B1T_Menu()]);

        return;
    }
    $tr = b1t_dil() === 'tr';
    $gruplar = [
        [$tr ? 'Ürünler' : 'Products', $tr ? '/tr/products/' : '/products/', b1t_ol('ka_dugmeler')],
        [$tr ? 'Kurumsal' : 'Company', $tr ? '/tr/kurumsal/' : '/company/', array_slice(b1t_ol('k_liste'), 0, 4)],
        [$tr ? 'İletişim' : 'Contact Us', $tr ? '/tr/iletisim/' : '/contact-us/', []],
    ];
    echo '<ul class="menu-liste">';
    foreach ($gruplar as [$ad, $u, $alt]) {
        echo '<li class="menu-oge'.($alt ? ' alt-var' : '').'"><a href="'.esc_url(b1t_link($u)).'">'.esc_html($ad).'</a>';
        if ($alt) {
            echo b1t_alt_menu_dugmesi($ad).'<ul class="alt-menu">';
            foreach ($alt as $x) {
                echo '<li><a href="'.esc_url(b1t_link($x['link'] ?? '')).'">'.b1t_t($x['yazi'] ?? '').'</a></li>';
            }
            echo '</ul>';
        }
        echo '</li>';
    }
    echo '</ul>';
}

function b1t_alt_menu_dugmesi(string $ad): string
{
    return '<button type="button" class="alt-ac" aria-expanded="false" aria-label="'.esc_attr($ad.': '.b1t_sec('open submenu', 'alt menüyü aç')).'">'.b1t_simge('asagi', 16).'</button>';
}

class B1T_Menu extends Walker_Nav_Menu
{
    public function start_lvl(&$cikti, $derinlik = 0, $args = null)
    {
        $cikti .= '<ul class="alt-menu">';
    }

    public function start_el(&$cikti, $oge, $derinlik = 0, $args = null, $id = 0)
    {
        $s = (array) $oge->classes;
        $alt = in_array('menu-item-has-children', $s, true) && $derinlik === 0;
        $u = b1t_link((string) $oge->url);
        $bu = b1t_yol($u) === b1t_yol(b1t_istek_adresi());
        $ust = ! $bu && array_intersect(['current-menu-ancestor', 'current-menu-parent'], $s);
        $cikti .= '<li class="'.($derinlik ? 'alt-oge' : 'menu-oge').($alt ? ' alt-var' : '').($bu || $ust ? ' burada' : '').'">';
        $cikti .= '<a href="'.esc_url($u).'"'.($bu ? ' aria-current="page"' : '').($oge->target === '_blank' ? ' target="_blank" rel="noopener"' : b1t_hedef($u)).'>'.esc_html(wp_strip_all_tags((string) $oge->title)).'</a>';
        if ($alt) {
            $cikti .= b1t_alt_menu_dugmesi(wp_strip_all_tags((string) $oge->title));
        }
    }

    public function end_el(&$cikti, $oge, $derinlik = 0, $args = null)
    {
        $cikti .= '</li>';
    }
}
