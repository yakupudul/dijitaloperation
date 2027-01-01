<?php
if (! defined('ABSPATH')) {
	exit;
}
get_header();
the_post();
$mxp_id = get_the_ID();
$mxp_blog = (int) get_option('page_for_posts');
?>
<main>
<section class="post-hero"><div class="wrap narrow">
<nav class="crumb" aria-label="Sayfa yolu"><a href="<?php echo esc_url(home_url('/')); ?>">Ana sayfa</a><svg class="ico"><use href="#i-arrow"/></svg><a href="<?php echo esc_url($mxp_blog ? get_permalink($mxp_blog) : home_url('/blog/')); ?>">Blog</a></nav>
<?php $mxp_pc = mxp_post_cat($mxp_id); if ($mxp_pc) { ?><a class="eyebrow" href="<?php echo esc_url(get_term_link($mxp_pc)); ?>"><?php echo esc_html($mxp_pc->name); ?></a><?php } ?>
<h1><?php the_title(); ?></h1>
<p class="post-meta"><img src="<?php echo esc_url(MXP_URI . '/assets/img/ali-avatar.webp'); ?>" alt="" width="40" height="40"><span><b><?php echo esc_html(mxp_yazi('blog_yazar')); ?></b></span></p>
</div></section>
<?php $mxp_cv = mxp_cover($mxp_id); if ($mxp_cv) { ?><div class="wrap"><figure class="post-cover"><img src="<?php echo esc_url($mxp_cv); ?>" alt="<?php echo esc_attr(get_the_title()); ?>" width="960" height="660" fetchpriority="high"></figure></div><?php } ?>
<section class="pg-body"><div class="wrap pg-grid">
<article class="prose"><?php echo mxp_content(); // phpcs:ignore ?>
<?php
$mxp_ana = [
	'cocuk-ve-ergen' => 'konya-cocuk-ergen-psikologu',
	'cift-ve-aile' => 'konya-cift-terapisi',
	'cinsel-saglik' => 'konya-cinsel-terapi',
][$mxp_pc->slug ?? ''] ?? '';
$mxp_ilgili = (string) get_post_meta($mxp_id, '_mxp_ilgili', true);
$mxp_link = [];
foreach (array_unique(array_filter([$mxp_ilgili, $mxp_ana])) as $mxp_yol) {
	$mxp_ip = get_page_by_path($mxp_yol);
	if ($mxp_ip && $mxp_ip->post_status === 'publish') {
		$mxp_link[] = sprintf('<a href="%s">%s</a>', esc_url(get_permalink($mxp_ip)), esc_html(get_the_title($mxp_ip)));
	}
}
if ($mxp_link) {
	echo '<p class="post-ilgili">' . esc_html(mxp_yazi('blog_ilgili')) . ' ' . implode(' · ', $mxp_link) . '</p>'; // phpcs:ignore
}
mxp_part('yazar');
?>
</article>
<aside class="pg-side"><div class="sticky"><?php mxp_part('yan-iletisim'); ?></div></aside>
</div></section>
<?php
$mxp_rel = $mxp_pc ? get_posts(['post_type' => 'post', 'posts_per_page' => 3, 'post__not_in' => [$mxp_id], 'cat' => (int) $mxp_pc->term_id, 'orderby' => 'rand']) : [];
if (count($mxp_rel) < 3) {
	$mxp_rel = array_merge($mxp_rel, get_posts(['post_type' => 'post', 'posts_per_page' => 3 - count($mxp_rel), 'post__not_in' => array_merge([$mxp_id], wp_list_pluck($mxp_rel, 'ID')), 'orderby' => 'date', 'order' => 'DESC']));
}
if ($mxp_rel) {
	echo '<section class="pg-rel"><div class="wrap"><h2>' . esc_html(mxp_yazi('blog_diger')) . '</h2><div class="bl-grid">';
	foreach ($mxp_rel as $mxp_r) {
		echo mxp_post_card((int) $mxp_r->ID, 'h3'); // phpcs:ignore
	}
	echo '</div></div></section>';
}
mxp_part('cta');
?>
</main>
<?php
get_footer();
