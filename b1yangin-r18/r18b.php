<?php
/* Menu labels for the tanker category (custom links keep their own title) and square image frames. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_filter( 'nav_menu_item_title', function ( $title, $item ) {
	$map = array(
		'Fire Tankers'                 => 'Tankers',
		'Tanker Tipi İtfaiye Araçları' => 'İtfaiye Tankerleri',
	);
	$t = trim( wp_strip_all_tags( $title ) );
	return isset( $map[ $t ] ) ? $map[ $t ] : $title;
}, 20, 2 );

add_action( 'wp_head', function () {
	$ids = array( '80ef23b', '555f3dd', 'b92a80a', '5b3285d' );
	$img = array();
	$bf  = array();
	foreach ( $ids as $id ) {
		$img[] = 'html body .elementor .elementor-element.elementor-element-' . $id . ' img';
		$bf[]  = 'html body .elementor .elementor-element.elementor-element-' . $id . '::before';
	}
	echo '<style id="b1-r18b">' . implode( ',', $img ) . '{object-fit:cover!important;width:100%!important;height:100%!important}' . implode( ',', $bf ) . '{backdrop-filter:none!important;-webkit-backdrop-filter:none!important}</style>' . "\n";
	echo '<style id="b1-r18c">html body .elementor-691 a.e-con .elementor-widget-image img,html body .elementor-692 a.e-con .elementor-widget-image img{object-fit:cover!important}@media(min-width:768px){html body .elementor-691 a.e-con .elementor-widget-image img,html body .elementor-692 a.e-con .elementor-widget-image img{height:260px!important}html body .elementor-691 a.e-con,html body .elementor-692 a.e-con{min-height:0!important}}</style>' . "\n";
}, 102 );

/* Frames that filled empty space with a blurred copy of the photo: the photo now fills the frame. */
add_action( 'wp_head', function () {
	$fill = array( '85bef5e', '9bb5b02', 'a5590a0', '312857c', 'd55889c', 'b4c8c91', '437f491', 'da968f4' );
	$card = array( 'b048de2', 'e972481', '1a2799e', '566aea7', '46708ac', '20570ae', '02ac08e', '2e81c93', 'a7eba06', 'f5fffc7', '093ad36', 'a6abd92' );
	$p    = 'html body .elementor .elementor-element.elementor-element-';
	$img  = array();
	$bf   = array();
	$box  = array();
	foreach ( array_merge( $fill, $card ) as $id ) {
		$img[] = $p . $id . ' img';
		$bf[]  = $p . $id . '::before';
	}
	foreach ( $card as $id ) {
		$box[] = $p . $id;
	}
	$css  = implode( ',', $img ) . '{object-fit:cover!important;width:100%!important;height:100%!important}';
	$css .= implode( ',', $bf ) . '{backdrop-filter:none!important;-webkit-backdrop-filter:none!important;display:none!important}';
	$css .= '@media(min-width:768px){' . implode( ',', $box ) . '{height:260px!important;min-height:0!important}}';
	$css .= '@media(max-width:767px){' . implode( ',', $box ) . '{height:auto!important;min-height:0!important}' . implode( ',', array_slice( $img, count( $fill ) ) ) . '{height:auto!important;aspect-ratio:4/3}}';
	$css .= 'html body .elementor-691 a.e-con .e-con:has(>.elementor-widget-icon)>.e-con,html body .elementor-692 a.e-con .e-con:has(>.elementor-widget-icon)>.e-con{flex:1 1 0!important;min-width:0!important}';
	$css .= 'html body .elementor-691 a.e-con .elementor-widget-icon,html body .elementor-692 a.e-con .elementor-widget-icon{flex:0 0 auto!important}';
	$css .= '.tax-product_category .elementor-element-c81cf70 .elementor-heading-title,.tax-product_category .elementor-element-c81cf70 .elementor-widget-text-editor{text-shadow:0 1px 3px rgba(0,0,0,.55),0 0 18px rgba(0,0,0,.35)}.tax-product_category .elementor-element-c81cf70 .elementor-element-b56d378 .elementor-heading-title{color:#fff!important}';
	echo '<style id="b1-r18d">' . $css . '</style>' . "\n";
}, 103 );

/* News: dates, category and author lists have no page of their own; they lead to the news page. */
function b1r18b_news_url() {
	$tr = function_exists( 'pll_current_language' ) && 'tr' === pll_current_language();
	return untrailingslashit( get_option( 'home' ) ) . ( $tr ? '/tr/haberler/' : '/news/' );
}
add_action( 'template_redirect', function () {
	if ( is_date() || is_category() || is_author() ) {
		wp_safe_redirect( b1r18b_news_url(), 301 );
		exit;
	}
}, 1 );
add_filter( 'day_link', 'b1r18b_news_url', 20 );
add_filter( 'month_link', 'b1r18b_news_url', 20 );
add_filter( 'year_link', 'b1r18b_news_url', 20 );
add_filter( 'category_link', function ( $link, $term_id ) {
	return b1r18b_news_url();
}, 20, 2 );

/* Turkish product archive: tab title in Turkish. */
add_filter( 'document_title_parts', function ( $parts ) {
	if ( function_exists( 'pll_current_language' ) && 'tr' === pll_current_language() && isset( $parts['title'] ) && 'Products' === $parts['title'] ) {
		$parts['title'] = 'Ürünler';
	}
	return $parts;
}, 20 );
