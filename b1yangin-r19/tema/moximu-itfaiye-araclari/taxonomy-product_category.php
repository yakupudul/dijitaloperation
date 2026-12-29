<?php
defined('ABSPATH') || exit;
$terim = get_queried_object();
$id = (int) $terim->term_id;
$ad = b1t_k('baslik', $id) ?: $terim->name;
get_header();
b1t_acilis([
    'sinif' => 'acilis-kategori', 'ust' => b1t_o('ka_ust'), 'baslik' => $ad, 'gorsel' => b1t_k('gorsel', $id) ?: b1t_o('pu_gorsel'),
    'metin' => b1t_k('metin', $id) ?: b1t_o('pu_metin'), 'dugmeler' => b1t_kategori_dugmeleri((string) get_term_link($terim)),
]);
$govde = b1t_tablolar((array) b1t_k('tablolar', $id)).b1t_serit((array) b1t_k('slayt', $id), wp_strip_all_tags((string) $ad));
$urunler = get_posts(['post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 60, 'orderby' => 'menu_order title', 'order' => 'ASC', 'no_found_rows' => true, 'suppress_filters' => false, 'tax_query' => [['taxonomy' => 'product_category', 'field' => 'term_id', 'terms' => $id]]]);
$kart = '';
foreach ($urunler as $n => $y) {
    $kart .= b1t_kart(['baslik' => esc_html(get_the_title($y)), 'metin' => esc_html(wp_strip_all_tags($y->post_excerpt)), 'gorsel' => get_post_thumbnail_id($y), 'link' => get_permalink($y)], $n % 3, 'h2', 'kart-urun');
}
$metin = trim((string) term_description($id));
if ($govde !== '' || $metin !== '') {
    echo '<section class="teknik"><div class="teknik-ic">'.($metin !== '' ? '<div class="metin teknik-metin gel">'.$metin.'</div>' : '').$govde.'</div></section>';
}
if ($kart !== '') {
    echo '<section class="urunler"><div class="sar"><div class="kart-sira">'.$kart.'</div></div></section>';
}
b1t_kurulus();
get_footer();
