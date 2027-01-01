<?php
if (! defined('ABSPATH')) {
	exit;
}
status_header(404);
get_header();
?>
<main><section class="pg-hero slim"><div class="wrap">
<h1><?php echo esc_html(mxp_yazi('yok_baslik')); ?></h1>
<p class="lead"><?php echo esc_html(mxp_yazi('yok_metin')); ?></p>
<div class="actions"><a class="btn btn-navy" href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html(mxp_yazi('yok_dugme')); ?></a></div>
</div></section></main>
<?php
get_footer();
