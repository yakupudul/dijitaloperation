<?php
if (! defined('ABSPATH')) {
	exit;
}
require_once MXP_DIR . '/inc/anasayfa.php';
get_header();
echo mxp_anasayfa(); // phpcs:ignore WordPress.Security.EscapeOutput -- temanın kendi kalıbı
get_footer();
