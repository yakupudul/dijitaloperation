<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b1r29_walk( &$node, $map, &$n ) {
	if ( ! is_array( $node ) ) {
		return;
	}
	if ( isset( $node['url'] ) && is_string( $node['url'] ) ) {
		foreach ( $map as $k => $id ) {
			if ( false !== strpos( $node['url'], $k ) ) {
				$u = wp_get_attachment_image_url( $id, 'full' );
				if ( $u ) {
					$node['url'] = $u;
					if ( array_key_exists( 'id', $node ) ) {
						$node['id'] = $id;
					}
					$n++;
				}
				break;
			}
		}
	}
	foreach ( $node as &$c ) {
		if ( is_array( $c ) ) {
			b1r29_walk( $c, $map, $n );
		}
	}
}

add_action( 'init', function () {
	if ( get_option( 'b1_r29_done' ) || get_transient( 'b1_r29_lock' ) ) {
		return;
	}
	if ( ! function_exists( 'b1r18_swap' ) || ! function_exists( 'b1r18_media' ) ) {
		update_option( 'b1_r29_report', 'no r18', false );
		return;
	}
	set_transient( 'b1_r29_lock', 1, 120 );
	global $wpdb;
	$lines = array( 'b1yangin-lines-white' => 786 );
	$mis   = array( 'b1yangin-misyon-fabrika-onu' => 782, 'b1yangin-home-66' => 783, 'b1yangin-home-arazi' => 761, 'b1yangin-municipal-1' => 781, 'b1yangin-lines-white' => 786 );
	$jobs  = array(
		172 => array( 'b1_r24_bak_172', $lines ),
		459 => array( 'b1_r24_bak_459', $lines ),
		458 => array( 'b1_r24_bak_458', $lines ),
		174 => array( 'b1_r24_bak_174', $mis ),
		461 => array( 'b1_r24_bak_461', $mis ),
		173 => array( 'b1_r18_bak_173', $lines ),
	);
	$m   = b1r18_media();
	$r18 = array(
		'riv-light-duty-2.webp'                => $m['riv_light'],
		'urban-side.webp'                      => $m['urban_lad'],
		'b1-aerial-ladder-l32.webp'            => $m['l32'],
		'industrial-side.webp'                 => $m['ind8'],
		'b1-hazmat-response-vehicle-side.webp' => $m['hazmat'],
		'b1yangin-municipal-1.jpg'             => $m['filo'],
		'b1yangin-toplu-su-atisi.jpg'          => $m['su'],
	);
	$rep = array();
	foreach ( $jobs as $pid => $job ) {
		$src  = get_option( $job[0] );
		$data = is_string( $src ) ? json_decode( $src, true ) : null;
		if ( ! is_array( $data ) ) {
			$rep[] = $pid . ':nosrc';
			continue;
		}
		$cur = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_elementor_data' LIMIT 1", $pid ) );
		update_option( 'b1_r29_cur_' . $pid, (string) $cur, false );
		$n = 0;
		if ( 173 === $pid ) {
			b1r18_swap( $data, $r18, $n );
			if ( function_exists( 'b1r16_strip_cache' ) ) {
				b1r16_strip_cache( $data );
			}
		}
		b1r29_walk( $data, $job[1], $n );
		$json = wp_json_encode( $data );
		$ok   = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE post_id=%d AND meta_key='_elementor_data'", $json, $pid ) );
		wp_cache_delete( $pid, 'post_meta' );
		delete_post_meta( $pid, '_elementor_element_cache' );
		delete_post_meta( $pid, '_elementor_css' );
		$rep[] = $pid . ':n' . $n . ':w' . (int) $ok . ':' . strlen( $json );
	}
	if ( class_exists( '\Elementor\Plugin' ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action( 'litespeed_purge_all' );
	update_option( 'b1_r29_report', implode( ' ', $rep ), false );
	update_option( 'b1_r29_done', time(), false );
	delete_transient( 'b1_r29_lock' );
}, 135 );
