<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b1r40_map() {
	$m = array(
		'B1yangın was established in 2010 to manufacture urban and industrial fire trucks, aerial ladders up to 32 metres,' => 'B1yangın was established in 2010 to manufacture urban and industrial fire trucks, hydraulic platforms and turntable ladders up to 45 meters,',
		'Today it carries out production with a team of 100 specialists in a 10,000 m² enclosed facility in Yazıbaşı, İzmir.' => 'Today it manufactures in a 12,000 m² modern plant in Yazıbaşı, İzmir, with a large, experienced team of engineering and field specialists.',
		'Today, our team of 100 specialists operates from a 10,000 m² modern manufacturing facility in Yazıbaşı, İzmir.' => 'Today, our large, experienced team of engineering and field specialists operates from a 12,000 m² modern manufacturing plant in Yazıbaşı, İzmir.',
		'100 people, 10,000 m² of production in Yazıbaşı, İzmir.' => '12,000 m² of modern production in Yazıbaşı, İzmir.',
		'100 specialists, 10,000 m² of modern production in Yazıbaşı, İzmir.' => '12,000 m² of modern production in Yazıbaşı, İzmir.',
		'32 metreye kadar hidrolik merdivenler' => '45 metreye kadar hidrolik platform ve döner merdivenler',
		'Bugün İzmir Yazıbaşı’ndaki 10.000 m² kapalı alana sahip modern tesisinde 100 kişilik uzman kadrosuyla üretim yapmaktadır.' => 'Bugün İzmir Yazıbaşı’ndaki 12.000 m²’lik modern üretim tesisinde, alanında deneyimli mühendislik ve saha uzmanlarından oluşan geniş kadrosuyla üretim yapmaktadır.',
		'100 kişilik uzman ekibimiz İzmir Yazıbaşı’ndaki 10.000 m² kapalı alana sahip modern üretim tesisimizde çalışmaktadır.' => 'Alanında deneyimli mühendislik ve saha uzmanlarından oluşan geniş kadromuz, İzmir Yazıbaşı’ndaki 12.000 m²’lik modern üretim tesisimizde çalışmaktadır.',
		'2010 yılından bu yana 100 kişilik uzman ekibimiz, İzmir Yazıbaşı’ndaki 10.000 m² kapalı alana sahip modern tesisimizde' => '2010 yılından bu yana deneyimli mühendislik ve saha uzmanlarından oluşan ekibimiz, İzmir Yazıbaşı’ndaki 12.000 m²’lik modern tesisimizde',
		'İzmir Yazıbaşı’nda 100 kişi ve 10.000 m² kapalı üretim alanı.' => 'İzmir Yazıbaşı’nda 12.000 m² modern üretim alanı.',
		'İzmir Yazıbaşı’nda 100 uzman ve 10.000 m² modern üretim alanı.' => 'İzmir Yazıbaşı’nda 12.000 m² modern üretim alanı.',
	);
	$out = array();
	foreach ( $m as $k => $v ) {
		foreach ( array( array( '’', '’' ), array( '&#8217;', '&#8217;' ), array( '&rsquo;', '&rsquo;' ) ) as $q ) {
			foreach ( array( '²', '&sup2;' ) as $sq ) {
				$kk = str_replace( array( '’', '²' ), array( $q[0], $sq ), $k );
				$out[ $kk ] = str_replace( array( '’', '²' ), array( $q[1], $sq ), $v );
			}
		}
	}
	return $out;
}

function b1r40_walk( &$node, $map, &$n ) {
	foreach ( $node as $k => &$v ) {
		if ( is_array( $v ) ) {
			b1r40_walk( $v, $map, $n );
		} elseif ( is_string( $v ) && ( false !== strpos( $v, 'Yazıbaşı' ) || false !== strpos( $v, 'tesisimizde' ) ) ) {
			$new = strtr( $v, $map );
			if ( $new !== $v ) {
				$v = $new;
				$n++;
			}
		}
	}
}

add_action( 'init', function () {
	if ( get_option( 'b1_r18_yama12' ) || get_transient( 'b1_r40_lock' ) ) {
		return;
	}
	set_transient( 'b1_r40_lock', 1, 300 );
	global $wpdb;
	$rows = $wpdb->get_results( "SELECT pm.meta_id, pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND p.post_type <> 'revision'" );
	$map  = b1r40_map();
	$rep  = array();
	foreach ( $rows as $r ) {
		$data = json_decode( $r->meta_value, true );
		if ( ! is_array( $data ) ) {
			continue;
		}
		$n = 0;
		b1r40_walk( $data, $map, $n );
		if ( ! $n ) {
			continue;
		}
		if ( false === get_option( 'b1_r40_bak_' . $r->post_id ) ) {
			update_option( 'b1_r40_bak_' . $r->post_id, $r->meta_value, false );
		}
		$ok = $wpdb->update( $wpdb->postmeta, array( 'meta_value' => wp_json_encode( $data ) ), array( 'meta_id' => $r->meta_id ) );
		wp_cache_delete( $r->post_id, 'post_meta' );
		delete_post_meta( $r->post_id, '_elementor_element_cache' );
		delete_post_meta( $r->post_id, '_elementor_css' );
		$rep[] = $r->post_id . ':' . $n . ':w' . (int) $ok;
	}
	if ( class_exists( '\Elementor\Plugin' ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action( 'litespeed_purge_all' );
	update_option( 'b1_r40_report', implode( ' ', $rep ) ?: 'none', false );
	update_option( 'b1_r18_yama12', time(), false );
	delete_transient( 'b1_r40_lock' );
}, 138 );
