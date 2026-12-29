<?php
defined('ABSPATH') || exit;

/** Arama alanlarını yazan bağlayıcı eklenti açık mı? */
function b1t_baglayici(): bool
{
    return class_exists('MoxDOP_Connector_Fixes');
}

function b1t_ozet($yazi, int $uzunluk = 155): string
{
    $yazi = get_post($yazi);
    if (! $yazi) {
        return '';
    }
    $m = $yazi->post_excerpt !== '' ? $yazi->post_excerpt : (string) (b1t_v('metin', $yazi->ID) ?: strip_shortcodes($yazi->post_content));

    return b1t_kisalt($m, $uzunluk);
}

function b1t_kisalt(string $m, int $uzunluk = 155): string
{
    $m = trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags(b1t_yaz(preg_replace('/<\/(p|h\d|li|figcaption)>/i', ' ', $m)))));
    if (mb_strlen($m) <= $uzunluk) {
        return $m;
    }

    return rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($m, 0, $uzunluk)), ' ,.;:').'…';
}

/** Açık sayfanın arama kaydı: başlık, açıklama, adres, görsel */
function b1t_arama(): array
{
    static $b = null;
    if ($b !== null) {
        return $b;
    }
    $s = max(1, (int) get_query_var('paged'));
    $ek = $s > 1 ? ' · '.$s : '';
    $b = ['baslik' => '', 'metin' => '', 'adres' => '', 'gorsel' => (int) b1t_f('paylas'), 'ad' => ''];
    if (is_tax('product_category')) {
        $t = get_queried_object();
        $ad = b1t_k('baslik', (int) $t->term_id) ?: $t->name;
        $b = ['baslik' => wp_strip_all_tags((string) (b1t_k('seo_baslik', (int) $t->term_id) ?: $ad)), 'metin' => b1t_kisalt((string) (b1t_k('seo_metin', (int) $t->term_id) ?: b1t_k('metin', (int) $t->term_id)), 170), 'adres' => (string) get_term_link($t), 'gorsel' => (int) (b1t_k('gorsel', (int) $t->term_id) ?: $b['gorsel']), 'ad' => wp_strip_all_tags((string) $ad)];
    } elseif (is_post_type_archive('product')) {
        $b = ['baslik' => (string) (b1t_o('seo_urunler_b') ?: b1t_o('pu_baslik')), 'metin' => b1t_kisalt((string) (b1t_o('seo_urunler') ?: b1t_o('pu_metin')), 170), 'adres' => (string) get_post_type_archive_link('product'), 'gorsel' => (int) (b1t_o('pu_gorsel') ?: $b['gorsel']), 'ad' => wp_strip_all_tags((string) b1t_o('pu_baslik'))];
    } elseif (is_singular() || is_home()) {
        $id = (int) get_queried_object_id();
        if ($id) {
            $ilk = b1t_sayfa_ilk($id);
            $b['baslik'] = b1t_yaz((string) (get_post_meta($id, '_moxdop_seo_title', true) ?: ($ilk['seo_baslik'] ?? '')));
            $b['metin'] = b1t_yaz((string) (get_post_meta($id, '_moxdop_seo_description', true) ?: ($ilk['seo_metin'] ?? ''))) ?: b1t_ozet($id);
            $b['adres'] = (string) (is_home() ? get_permalink($id) : wp_get_canonical_url($id));
            $b['ad'] = wp_strip_all_tags(get_the_title($id));
            $g = get_post_type($id) === 'post' ? (int) (b1t_v('gorsel', $id) ?: b1t_ilk_galeri_gorseli($id) ?: get_post_thumbnail_id($id)) : (int) (b1t_v('gorsel', $id) ?: get_post_thumbnail_id($id));
            if ($g && b1t_tur($id) !== 'kvkk' && b1t_tur($id) !== 'kariyer') {
                $b['gorsel'] = $g;
            }
        }
    }
    if ($s > 1 && $b['adres'] !== '') {
        $b['adres'] = get_pagenum_link($s, false);
        $b['metin'] = '';
        $b['baslik'] .= $b['baslik'] !== '' ? $ek : '';
    }

    return $b;
}

/** Haberin metnindeki ilk fotoğraf */
function b1t_ilk_galeri_gorseli(int $id): int
{
    $galeri = b1t_vl('galeri', $id);
    if ($galeri) {
        return (int) $galeri[0];
    }
    $m = (string) get_post_field('post_content', $id);
    if (preg_match('/wp-image-(\d+)/', $m, $x) || preg_match('/\[gallery[^\]]*ids="(\d+)/', $m, $x)) {
        return (int) $x[1];
    }

    return 0;
}

add_filter('pre_get_document_title', function ($baslik) {
    if ($baslik !== '' || is_feed() || is_404() || is_search()) {
        return $baslik;
    }
    $a = b1t_arama();
    if ($a['baslik'] === '') {
        return $baslik;
    }
    $ad = (string) b1t_f('marka');

    return esc_html(stripos($a['baslik'], $ad) !== false || $ad === '' ? $a['baslik'] : $a['baslik'].' | '.$ad);
}, 15);
add_filter('document_title_separator', function () {
    return '|';
});
add_filter('document_title_parts', function ($p) {
    if (is_404()) {
        $p['title'] = wp_strip_all_tags((string) b1t_o('y_baslik'));
    } elseif (is_search()) {
        $p['title'] = wp_strip_all_tags((string) b1t_o('ar_baslik'));
    }
    unset($p['tagline']);

    return $p;
});

add_action('wp_head', function () {
    if (is_404() || is_search()) {
        return;
    }
    $a = b1t_arama();
    $id = is_singular() ? (int) get_queried_object_id() : 0;
    if ($a['metin'] !== '' && ! ($id && b1t_baglayici() && trim((string) get_post_meta($id, '_moxdop_seo_description', true)) !== '')) {
        echo '<meta name="description" content="'.esc_attr($a['metin']).'">'."\n";
    }
    if ($a['adres'] === '') {
        return;
    }
    if (! is_singular()) {
        echo '<link rel="canonical" href="'.esc_url($a['adres']).'">'."\n";
    }
    $tr = b1t_dil() === 'tr';
    $haber = is_singular('post');
    $o = [
        'og:type' => $haber ? 'article' : 'website', 'og:site_name' => (string) b1t_f('marka'), 'og:locale' => $tr ? 'tr_TR' : 'en_GB',
        'og:title' => html_entity_decode(wp_get_document_title(), ENT_QUOTES, 'UTF-8'), 'og:description' => $a['metin'], 'og:url' => $a['adres'],
    ];
    if ($g = wp_get_attachment_image_src($a['gorsel'], 'large')) {
        $o += ['og:image' => $g[0], 'og:image:width' => $g[1], 'og:image:height' => $g[2], 'og:image:alt' => b1t_alt($a['gorsel'])];
    }
    if ($haber) {
        $o += ['article:published_time' => get_the_date('c', $id), 'article:modified_time' => get_the_modified_date('c', $id)];
    }
    foreach ($o as $k => $v) {
        if ((string) $v !== '') {
            echo '<meta property="'.esc_attr($k).'" content="'.esc_attr((string) $v).'">'."\n";
        }
    }
    echo '<meta name="twitter:card" content="summary_large_image">'."\n";
}, 6);

/** Dili belli olmayan ziyaretçiye İngilizce sayfa önerilir. */
add_filter('pll_rel_hreflang_attributes', function ($l) {
    if (is_array($l) && ! empty($l['en']) && ! isset($l['x-default'])) {
        $l['x-default'] = $l['en'];
    }

    return $l;
});

/** Arama motorlarına firma, sayfa yolu ve haber bilgisi */
add_action('wp_head', function () {
    if (is_404() || is_search()) {
        return;
    }
    $a = b1t_arama();
    $kok = untrailingslashit((string) get_option('home')).'/#firma';
    $l = [];
    if (is_front_page() && trim((string) get_option('moxdop_connector_site_schema', '')) === '') {
        $l[] = array_filter([
            '@type' => 'Organization', '@id' => $kok, 'name' => (string) b1t_f('marka'), 'url' => b1t_ana_sayfa(),
            'logo' => (string) wp_get_attachment_image_url((int) b1t_f('logo_acik'), 'full'), 'image' => (string) wp_get_attachment_image_url((int) b1t_f('paylas'), 'large'),
            'description' => $a['metin'], 'foundingDate' => '2010', 'email' => (string) b1t_f('eposta'), 'telephone' => (string) b1t_f('telefon'),
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => (string) b1t_f('adres1'), 'addressLocality' => 'Torbalı', 'addressRegion' => 'İzmir', 'addressCountry' => 'TR'],
            'sameAs' => array_values(array_map(function ($x) { return $x[1]; }, b1t_sosyal())),
        ]);
        $l[] = ['@type' => 'WebSite', 'url' => b1t_ana_sayfa(), 'name' => (string) b1t_f('marka'), 'inLanguage' => b1t_dil(), 'publisher' => ['@id' => $kok]];
    } elseif ($a['adres'] !== '' && ! is_front_page()) {
        $yol = [[(string) b1t_f('marka'), b1t_ana_sayfa()]];
        if (is_tax('product_category') || is_singular('product')) {
            $yol[] = [wp_strip_all_tags((string) b1t_o('pu_baslik')), (string) get_post_type_archive_link('product')];
        }
        if (is_tax('product_category')) {
            foreach (array_reverse(get_ancestors(get_queried_object_id(), 'product_category')) as $u) {
                if (! in_array($u, b1t_kapali_terimler(), true) && ($t = get_term($u)) && ! is_wp_error($t)) {
                    $yol[] = [$t->name, (string) get_term_link($t)];
                }
            }
        }
        if (is_singular('post') && ($h = (int) get_option('page_for_posts'))) {
            $h = function_exists('pll_get_post') ? (int) (pll_get_post($h) ?: $h) : $h;
            $yol[] = [get_the_title($h), (string) get_permalink($h)];
        }
        if (is_page() && ($u = wp_get_post_parent_id(get_queried_object_id()))) {
            $yol[] = [get_the_title($u), (string) get_permalink($u)];
        }
        $yol[] = [$a['ad'], $a['adres']];
        $i = 0;
        $l[] = ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(function ($x) use (&$i) {
            return ['@type' => 'ListItem', 'position' => ++$i, 'name' => html_entity_decode($x[0], ENT_QUOTES, 'UTF-8'), 'item' => $x[1]];
        }, $yol)];
        if (is_singular('post') && trim((string) get_post_meta(get_queried_object_id(), '_moxdop_schema', true)) === '') {
            $l[] = array_filter([
                '@type' => 'NewsArticle', 'headline' => $a['ad'], 'description' => $a['metin'], 'inLanguage' => b1t_dil(), 'mainEntityOfPage' => $a['adres'],
                'datePublished' => get_the_date('c'), 'dateModified' => get_the_modified_date('c'), 'image' => (string) wp_get_attachment_image_url($a['gorsel'], 'large'),
                'author' => ['@type' => 'Organization', 'name' => (string) b1t_f('marka')], 'publisher' => ['@type' => 'Organization', '@id' => $kok, 'name' => (string) b1t_f('marka'), 'logo' => ['@type' => 'ImageObject', 'url' => (string) wp_get_attachment_image_url((int) b1t_f('logo_acik'), 'full')]],
            ]);
        }
    }
    if ($l) {
        echo '<script type="application/ld+json">'.wp_json_encode(['@context' => 'https://schema.org', '@graph' => $l], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG).'</script>'."\n";
    }
}, 7);

/* ---------------------------------------------------------------- site haritası */

add_filter('wp_sitemaps_add_provider', function ($s, $ad) {
    return $ad === 'users' ? false : $s;
}, 5, 2);
add_filter('wp_sitemaps_taxonomies', function ($t) {
    unset($t['category'], $t['post_tag'], $t['post_format']);

    return $t;
});
add_filter('wp_sitemaps_taxonomies_query_args', function ($a, $t) {
    if ($t === 'product_category') {
        $a['hide_empty'] = false;
        $a['hierarchical'] = false;
        $a['include'] = b1t_acik_terimler();
    }

    return $a;
}, 10, 2);

/** Ürün listesinin adresi sayfalar haritasında ilk sırada durur. */
add_filter('wp_sitemaps_posts_pre_url_list', function ($liste, $tur, $sayfa) {
    static $icerde = false;
    if ($liste !== null || $tur !== 'page' || $sayfa !== 1 || $icerde) {
        return $liste;
    }
    $icerde = true;
    $s = wp_sitemaps_get_server()->registry->get_provider('posts');
    $liste = $s ? $s->get_url_list($sayfa, $tur) : null;
    $icerde = false;
    $u = get_post_type_archive_link('product');
    if (is_array($liste) && $u && ! in_array($u, wp_list_pluck($liste, 'loc'), true)) {
        $liste[] = ['loc' => $u];
    }

    return $liste;
}, 10, 3);
