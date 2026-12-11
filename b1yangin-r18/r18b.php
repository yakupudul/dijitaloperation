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
