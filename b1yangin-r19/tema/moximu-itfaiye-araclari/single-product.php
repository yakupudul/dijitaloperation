<?php
defined('ABSPATH') || exit;
get_header();
while (have_posts()) {
    the_post();
    $id = get_the_ID();
    $kat = get_the_terms($id, 'product_category');
    $kat = is_array($kat) && $kat ? get_term_link($kat[0]) : '';
    b1t_acilis([
        'sinif' => 'acilis-kategori', 'ust' => b1t_o('ka_ust'), 'baslik' => esc_html(get_the_title()), 'gorsel' => b1t_v('gorsel', $id) ?: (get_post_thumbnail_id() ?: b1t_o('pu_gorsel')),
        'metin' => esc_html(wp_strip_all_tags((string) get_post()->post_excerpt)), 'dugmeler' => b1t_kategori_dugmeleri(is_string($kat) ? $kat : ''),
    ]);
    $govde = b1t_tablolar(b1t_vl('tablolar', $id)).b1t_serit(b1t_vl('slayt', $id), wp_strip_all_tags(get_the_title())); ?>
<section class="teknik"><div class="teknik-ic"><?php echo trim(get_the_content()) !== '' ? '<div class="metin teknik-metin gel">'.apply_filters('the_content', get_the_content()).'</div>' : ''; ?><?php echo $govde; ?></div></section>
<?php }
b1t_kurulus();
get_footer();
