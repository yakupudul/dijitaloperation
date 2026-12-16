<?php
/* Menu labels for the tanker category (custom links keep their own title) and photo frames that keep the photo's own shape. */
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
	$box = array();
	$wid = array();
	foreach ( $ids as $id ) {
		$box[] = 'html body .elementor .elementor-element.elementor-element-' . $id;
		$wid[] = 'html body .elementor .elementor-element.elementor-element-' . $id . ' .elementor-widget-image';
		$img[] = 'html body .elementor .elementor-element.elementor-element-' . $id . ' img';
		$bf[]  = 'html body .elementor .elementor-element.elementor-element-' . $id . '::before';
	}
	echo '<style id="b1-r18b">' . implode( ',', $box ) . '{height:auto!important;min-height:0!important;aspect-ratio:auto!important}' . implode( ',', $wid ) . '{position:relative!important;height:auto!important}' . implode( ',', $img ) . '{width:100%!important;height:auto!important;object-fit:contain!important}' . implode( ',', $bf ) . '{backdrop-filter:none!important;-webkit-backdrop-filter:none!important}</style>' . "\n";
	echo '<style id="b1-r18c">html body .elementor-691 a.e-con,html body .elementor-692 a.e-con{min-height:0!important}</style>' . "\n";
}, 102 );

/* Photos are shown whole: frames take the photo's shape or show it uncut (object-fit contain), never a blurred fill. */
add_action( 'wp_head', function () {
	$p    = 'html body .elementor .elementor-element.elementor-element-';
	$sel  = function ( $ids, $suf = '' ) use ( $p ) {
		return implode( ',', array_map( function ( $id ) use ( $p, $suf ) { return $p . $id . $suf; }, $ids ) );
	};
	$wide = array( 'da968f4' );
	$flag = array( '312857c', 'd55889c', 'b4c8c91', '437f491' );
	$hov  = array( '85bef5e', '9bb5b02', 'a5590a0' );
	$card = array( 'b048de2', 'e972481', '1a2799e', '566aea7', '46708ac', '20570ae', '02ac08e', '2e81c93', 'a7eba06', 'f5fffc7', '093ad36', 'a6abd92' );
	$all  = array_merge( $wide, $flag, $hov, $card );
	$css  = $sel( $all, '::before' ) . '{backdrop-filter:none!important;-webkit-backdrop-filter:none!important;display:none!important}';
	$css .= $sel( $wide ) . '{height:auto!important;min-height:0!important;aspect-ratio:auto!important}';
	$css .= $sel( $wide, ' .elementor-widget-image' ) . '{position:relative!important;height:auto!important}';
	$css .= $sel( $wide, ' img' ) . '{width:100%!important;height:auto!important;object-fit:contain!important}';
	$css .= $sel( array_merge( $flag, $card ) ) . '{height:auto!important;min-height:0!important;aspect-ratio:3/2!important}';
	$css .= $sel( array_merge( $flag, $card ), ' img' ) . '{object-fit:contain!important;width:100%!important;height:100%!important}';
	$css .= $sel( $flag ) . '{background:#262626!important}' . $p . '437f491{background:#fff!important}';
	$css .= $sel( $card ) . '{background:#eceef1!important}';
	$css .= '@media(min-width:1025px),(max-width:767px){' . $sel( $hov ) . '{height:auto!important;min-height:0!important;aspect-ratio:3/2!important;background:#1c1c1c!important;flex-shrink:0!important}' . $sel( $hov, ' img' ) . '{object-fit:contain!important;width:100%!important;height:100%!important}}';
	$css .= '@media(min-width:1025px){' . $p . '437080f{height:auto!important;min-height:0!important}' . $p . '8a7a4db .elementor-element.elementor-element-c7f6a62.b1-fi{position:relative!important;inset:auto!important;height:auto!important;min-height:0!important}}';
	$css .= 'html body .elementor-691 a.e-con .elementor-widget-image img,html body .elementor-692 a.e-con .elementor-widget-image img{height:100%!important}';
	$css .= 'html body .elementor-691 a.e-con .e-con:has(>.elementor-widget-icon)>.e-con,html body .elementor-692 a.e-con .e-con:has(>.elementor-widget-icon)>.e-con{flex:1 1 0!important;min-width:0!important}';
	$css .= 'html body .elementor-691 a.e-con .elementor-widget-icon,html body .elementor-692 a.e-con .elementor-widget-icon{flex:0 0 auto!important}';
	$css .= '.tax-product_category .elementor-element-c81cf70 .elementor-heading-title,.tax-product_category .elementor-element-c81cf70 .elementor-widget-text-editor{text-shadow:0 1px 3px rgba(0,0,0,.55),0 0 18px rgba(0,0,0,.35)}.tax-product_category .elementor-element-c81cf70 .elementor-element-b56d378 .elementor-heading-title{color:#fff!important}';
	echo '<style id="b1-r18d">' . $css . '</style>' . "\n";
}, 103 );

/* Explore cards on Company, About and Mission: plain rectangles, the photo whole on the card colour. */
add_action( 'wp_head', function () {
	$p     = 'html body .elementor .elementor-element.elementor-element-';
	$cards = array( '68882f4', 'b516de4', 'ff9903c' );
	$fr    = array( 'f558649', '894dfa2', 'c9aa86b', '63e4a35', 'bf877be', '2021556' );
	$css   = implode( ',', array_map( function ( $id ) use ( $p ) { return $p . $id; }, $cards ) ) . '{border-radius:0!important}';
	$css  .= implode( ',', array_map( function ( $id ) use ( $p ) { return $p . $id . '::before'; }, $fr ) ) . '{backdrop-filter:none!important;-webkit-backdrop-filter:none!important;display:none!important}';
	$css  .= implode( ',', array_map( function ( $id ) use ( $p ) { return $p . $id; }, $fr ) ) . '{aspect-ratio:4/3!important;height:auto!important;min-height:0!important;background:#2b2b2b!important;border-radius:0!important}';
	$css  .= implode( ',', array_map( function ( $id ) use ( $p ) { return $p . $id . ' img'; }, $fr ) ) . '{object-fit:contain!important;width:100%!important;height:100%!important;border-radius:0!important}';
	$css  .= $p . 'bdbe44f ul{margin:0 0 1em!important}';
	echo '<style id="b1-r18e">' . $css . '</style>' . "\n";
}, 104 );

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
