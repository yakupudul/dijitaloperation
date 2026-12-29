<?php
defined('ABSPATH') || exit;
get_header();
b1t_acilis(['sinif' => 'acilis-kisa', 'ust' => esc_html(get_search_query(false)), 'baslik' => b1t_o('ar_baslik'), 'gorsel' => b1t_o('pu_gorsel')]);
?>
<section class="arama"><div class="yazi-ic">
<form class="arama-form" role="search" method="get" action="<?php echo esc_url(b1t_ana_sayfa()); ?>"><input type="search" name="s" value="<?php echo esc_attr(get_search_query(false)); ?>" placeholder="<?php echo esc_attr(b1t_o('ar_ipucu')); ?>" aria-label="<?php echo esc_attr(b1t_o('ar_ipucu')); ?>"><button type="submit" class="dugme dugme-ana"><span><?php echo b1t_t(b1t_o('ar_dugme')); ?></span></button></form>
<?php if (have_posts()) { ?>
<ul class="arama-liste"><?php while (have_posts()) { the_post(); echo '<li><a href="'.esc_url(get_permalink()).'"><b>'.esc_html(get_the_title()).'</b><span>'.esc_html(b1t_ozet(get_post())).'</span></a></li>'; } ?></ul>
<?php b1t_sayfalama(); } else { ?>
<p class="haber-yok"><?php echo b1t_t(b1t_o('ar_yok')); ?></p>
<?php } ?>
</div></section>
<?php get_footer();
