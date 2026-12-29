<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* Facility area shown across the site: 12,000 m² (client's About text, 29 Dec 2026). */
add_action( 'init', function () {
	remove_shortcode( 'b1_tesis_alani' );
	add_shortcode( 'b1_tesis_alani', function () {
		$tr = function_exists( 'pll_current_language' ) && 'tr' === pll_current_language();
		return $tr ? '12.000 m²' : '12,000 m²';
	} );
}, 99 );
