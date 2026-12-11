<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'init', function () {
	if ( get_option( 'b1_r25_done' ) || get_transient( 'b1_r25_lock' ) ) {
		return;
	}
	set_transient( 'b1_r25_lock', 1, 120 );
	global $wpdb;
	$rep  = array();
	$map  = array( 'b1yangin-home-333' => 782, 'b1yangin-misyon-fabrika-onu' => 782, 'b1yangin-misyon-dsc04183' => 782, 'b1yangin-home-66' => 783, 'b1yangin-home-arazi' => 761, 'b1yangin-municipal-1' => 781 );
	$urls = array();
	foreach ( array( 761, 781, 782, 783 ) as $id ) {
		$urls[ $id ] = wp_get_attachment_image_url( $id, 'full' );
	}
	foreach ( array( 174, 461 ) as $pid ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, LENGTH(meta_value) AS l FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_elementor_data'", $pid ) );
		$rep[] = $pid . ' rows=' . count( $rows ) . ' len=' . implode( '/', wp_list_pluck( $rows, 'l' ) );
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_elementor_data' ORDER BY meta_id DESC LIMIT 1", $pid ) );
		$data = json_decode( (string) $raw, true );
		if ( ! is_array( $data ) ) {
			$rep[] = $pid . ' bad';
			continue;
		}
		update_option( 'b1_r25_bak_' . $pid, $raw, false );
		$n = 0;
		b1r25_walk( $data, $map, $urls, $n );
		$json = wp_json_encode( $data );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE post_id=%d AND meta_key='_elementor_data'", $json, $pid ) );
		wp_cache_delete( $pid, 'post_meta' );
		delete_post_meta( $pid, '_elementor_element_cache' );
		delete_post_meta( $pid, '_elementor_css' );
		$rep[] = $pid . ' n=' . $n;
	}
	if ( class_exists( '\Elementor\Plugin' ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action( 'litespeed_purge_all' );
	update_option( 'b1_r25_report', implode( ' | ', $rep ), false );
	update_option( 'b1_r25_done', time(), false );
	delete_transient( 'b1_r25_lock' );
}, 131 );

function b1r25_walk( &$node, $map, $urls, &$n ) {
	if ( ! is_array( $node ) ) {
		return;
	}
	if ( isset( $node['url'] ) && is_string( $node['url'] ) ) {
		foreach ( $map as $k => $id ) {
			if ( false !== strpos( $node['url'], $k ) && ! empty( $urls[ $id ] ) ) {
				$node['url'] = $urls[ $id ];
				if ( array_key_exists( 'id', $node ) ) {
					$node['id'] = $id;
				}
				$n++;
				break;
			}
		}
	}
	foreach ( $node as &$c ) {
		if ( is_array( $c ) ) {
			b1r25_walk( $c, $map, $urls, $n );
		}
	}
}
