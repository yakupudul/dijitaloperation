<?php
/* Trade fair photo galleries in news posts: every photo whole, in its own shape. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'wp_head', function () {
	if ( ! is_singular( 'post' ) ) {
		return;
	}
	echo '<style id="b1-r38">.b1-galeri{columns:3 240px;column-gap:16px;margin:24px 0 48px}.b1-galeri figure{break-inside:avoid;margin:0 0 16px;display:block}.b1-galeri img,.b1-oncu img{display:block;width:100%!important;height:auto!important;max-width:100%;object-fit:contain!important;border-radius:0}.b1-oncu{margin:24px 0 16px}.b1-galeri figcaption,.b1-oncu figcaption{font-size:16px;line-height:1.6;color:#4a4a4a;margin-top:12px;font-style:normal}@media(max-width:600px){.b1-galeri{columns:1}}</style>' . "\n";
}, 104 );

/* Company and About link cards: the photo whole inside the card frame. */
add_action( 'wp_head', function () {
	if ( ! is_page() ) {
		return;
	}
	$p   = 'html body .elementor .elementor-element.elementor-element-';
	$ids = array( '3cd5bb5', 'a52e0e0', 'fae5722', '3bee0ef', '000276a', '2654add', '486700a' );
	$css = implode( ',', array_map( function ( $id ) use ( $p ) { return $p . $id; }, $ids ) ) . '{background:#2b2b2b!important}';
	$css .= implode( ',', array_map( function ( $id ) use ( $p ) { return $p . $id . ' img'; }, $ids ) ) . '{object-fit:contain!important}';
	echo '<style id="b1-r38k">' . $css . '</style>' . "\n";
}, 105 );
