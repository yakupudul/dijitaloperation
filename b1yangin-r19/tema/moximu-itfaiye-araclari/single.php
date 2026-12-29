<?php
defined('ABSPATH') || exit;
get_header();
while (have_posts()) {
    the_post();
    $id = get_the_ID();
    $kapak = b1t_v('gorsel', $id);
    $logo = $kapak ? '' : b1t_gorsel(get_post_thumbnail_id(), '(max-width:767px) 100vw, 480px', ['loading' => '', 'fetchpriority' => 'high']);
    b1t_acilis([
        'sinif' => 'acilis-haber', 'ust' => esc_html(get_the_date('d.m.Y')), 'baslik' => esc_html(get_the_title()), 'metin' => b1t_v('metin', $id), 'gorsel' => $kapak,
        'yan' => $logo !== '' ? '<div class="acilis-yan'.(b1t_logo_mu((int) get_post_thumbnail_id()) ? '' : ' acilis-yan-resim').'">'.$logo.'</div>' : '',
    ]); ?>
<article class="yazi"><div class="yazi-ic metin"><?php the_content(); ?></div>
<?php $galeri = b1t_vl('galeri', $id);
    if ($galeri) {
        echo '<div class="yazi-ic">'.do_shortcode('[gallery ids="'.implode(',', array_map('absint', $galeri)).'"]').'</div>';
    } ?>
<div class="yazi-ic yazi-son"><?php echo b1t_dugme(b1t_o('h_hepsi'), (string) get_permalink((int) (function_exists('pll_get_post') ? (pll_get_post((int) get_option('page_for_posts')) ?: get_option('page_for_posts')) : get_option('page_for_posts'))), 'beyaz'); ?></div></article>
<?php $son = get_posts(['post_type' => 'post', 'posts_per_page' => 3, 'post__not_in' => [$id], 'no_found_rows' => true, 'suppress_filters' => false]);
    if ($son) { ?>
<section class="son-haberler"><div class="sar"><h2 class="baslik-orta"><?php echo b1t_t(b1t_o('h_son')); ?></h2><div class="haber-sira"><?php foreach ($son as $n => $y) { echo b1t_haber_karti($y, $n, 'h3'); } ?></div></div></section>
<?php }
}
get_footer();
