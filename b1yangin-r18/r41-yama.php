<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b1r41_map() {
	$m = array(
		'Today it carries out production with a team of 100 specialists in a [b1_tesis_alani] enclosed facility in Yazıbaşı, İzmir.' => 'Today it manufactures in a [b1_tesis_alani] modern plant in Yazıbaşı, İzmir, with a large, experienced team of engineering and field specialists.',
		'Today, our team of 100 specialists operates from a [b1_tesis_alani] modern manufacturing facility in Yazıbaşı, İzmir.' => 'Today, our large, experienced team of engineering and field specialists operates from a [b1_tesis_alani] modern manufacturing plant in Yazıbaşı, İzmir.',
		'100 people, [b1_tesis_alani] of production in Yazıbaşı, İzmir.' => '[b1_tesis_alani] of modern production in Yazıbaşı, İzmir.',
		'100 specialists, [b1_tesis_alani] of modern production in Yazıbaşı, İzmir.' => '[b1_tesis_alani] of modern production in Yazıbaşı, İzmir.',
		"ndaki [b1_tesis_alani] kapalı alana sahip modern tesisinde 100 kişilik uzman kadrosuyla üretim yapmaktadır." => "ndaki [b1_tesis_alani] modern üretim tesisinde, alanında deneyimli mühendislik ve saha uzmanlarından oluşan geniş kadrosuyla üretim yapmaktadır.",
		"100 kişilik uzman ekibimiz İzmir Yazıbaşı'ndaki [b1_tesis_alani] kapalı alana sahip modern üretim tesisimizde çalışmaktadır." => "Alanında deneyimli mühendislik ve saha uzmanlarından oluşan geniş kadromuz, İzmir Yazıbaşı'ndaki [b1_tesis_alani] modern üretim tesisimizde çalışmaktadır.",
		"2010 yılından bu yana 100 kişilik uzman ekibimiz, İzmir Yazıbaşı'ndaki [b1_tesis_alani] kapalı alana sahip modern tesisimizde" => "2010 yılından bu yana deneyimli mühendislik ve saha uzmanlarından oluşan ekibimiz, İzmir Yazıbaşı'ndaki [b1_tesis_alani] modern tesisimizde",
		"nda 100 uzman ve [b1_tesis_alani] modern üretim alanı." => "nda [b1_tesis_alani] modern üretim alanı.",
		"nda 100 kişi ve [b1_tesis_alani] kapalı üretim alanı." => "nda [b1_tesis_alani] modern üretim alanı.",
		'32 metreye kadar merdivenli itfaiye araçları' => '45 metreye kadar hidrolik platform ve döner merdivenler',
		'[b1_tesis_alani] kapalı tesisinde 100 kişilik uzman kadrosuyla sürdürmektedir.' => '[b1_tesis_alani] modern tesisinde, alanında deneyimli mühendislik ve saha uzmanlarından oluşan geniş kadrosuyla sürdürmektedir.',
		'12.000 m² kapalı tesisinde 100 kişilik uzman kadrosuyla sürdürmektedir.' => '[b1_tesis_alani] modern tesisinde, alanında deneyimli mühendislik ve saha uzmanlarından oluşan geniş kadrosuyla sürdürmektedir.',
	);
	$out = $m;
	foreach ( $m as $k => $v ) {
		$out[ str_replace( "'", '’', $k ) ] = str_replace( "'", '’', $v );
	}
	return $out;
}

function b1r41_walk( &$node, $map, &$n ) {
	foreach ( $node as $k => &$v ) {
		if ( is_array( $v ) ) {
			b1r41_walk( $v, $map, $n );
		} elseif ( is_string( $v ) && ( false !== strpos( $v, '100 ' ) || false !== strpos( $v, '32 metreye' ) ) ) {
			$new = strtr( $v, $map );
			if ( $new !== $v ) {
				$v = $new;
				$n++;
			}
		}
	}
}

add_action( 'init', function () {
	if ( get_option( 'b1_r18_yama13' ) || get_transient( 'b1_r41_lock' ) ) {
		return;
	}
	set_transient( 'b1_r41_lock', 1, 300 );
	global $wpdb;
	$rows = $wpdb->get_results( "SELECT pm.meta_id, pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND p.post_type <> 'revision'" );
	$map  = b1r41_map();
	$rep  = array();
	foreach ( $rows as $r ) {
		$data = json_decode( $r->meta_value, true );
		if ( ! is_array( $data ) ) {
			continue;
		}
		$n = 0;
		b1r41_walk( $data, $map, $n );
		if ( ! $n ) {
			continue;
		}
		if ( false === get_option( 'b1_r41_bak_' . $r->post_id ) ) {
			update_option( 'b1_r41_bak_' . $r->post_id, $r->meta_value, false );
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
	update_option( 'b1_r41_report', implode( ' ', $rep ) ?: 'none', false );
	update_option( 'b1_r18_yama13', time(), false );
	delete_transient( 'b1_r41_lock' );
}, 139 );
