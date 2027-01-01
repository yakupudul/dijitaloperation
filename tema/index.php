<?php
if (! defined('ABSPATH')) {
	exit;
}
get_header();
?>
<main>
<section class="pg-hero slim"><div class="wrap">
<?php $mxp_blog = (int) get_option('page_for_posts'); if (is_category()) { ?>
<nav class="crumb" aria-label="Sayfa yolu"><a href="<?php echo esc_url(home_url('/')); ?>">Ana sayfa</a><svg class="ico"><use href="#i-arrow"/></svg><a href="<?php echo esc_url($mxp_blog ? get_permalink($mxp_blog) : home_url('/blog/')); ?>">Blog</a><svg class="ico"><use href="#i-arrow"/></svg><span><?php single_cat_title(); ?></span></nav>
<span class="eyebrow">Blog</span>
<h1><?php single_cat_title(); ?></h1>
<?php } else { ?>
<nav class="crumb" aria-label="Sayfa yolu"><a href="<?php echo esc_url(home_url('/')); ?>">Ana sayfa</a><svg class="ico"><use href="#i-arrow"/></svg><span>Blog</span></nav>
<span class="eyebrow"><?php echo esc_html(mxp_yazi('blog_ust')); ?></span>
<h1><?php echo esc_html(mxp_yazi('blog_baslik')); ?></h1>
<p class="lead"><?php echo esc_html(mxp_yazi('blog_giris')); ?></p>
<?php } ?>
</div></section>
<section class="pg-body"><div class="wrap"><?php echo mxp_cat_nav(); // phpcs:ignore ?><div class="bl-grid">
<?php
if (have_posts()) {
	while (have_posts()) {
		the_post();
		echo mxp_post_card((int) get_the_ID()); // phpcs:ignore
	}
} else {
	echo '<p>Henüz yazı yok.</p>';
}
?>
</div>
<?php the_posts_pagination(['prev_text' => 'Önceki', 'next_text' => 'Sonraki']); ?>
</div></section>
<?php mxp_part('cta'); ?>
</main>
<?php
get_footer();
