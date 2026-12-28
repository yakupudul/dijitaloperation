<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b1r38_img( $id ) {
	return array( 'id' => (int) $id, 'url' => (string) wp_get_attachment_url( $id ), 'alt' => '', 'source' => 'library', 'size' => '' );
}

function b1r38_walk( &$node, $set, &$log ) {
	if ( ! is_array( $node ) ) {
		return;
	}
	if ( isset( $node['id'], $node['settings'] ) && is_string( $node['id'] ) && isset( $set[ $node['id'] ] ) ) {
		$job = $set[ $node['id'] ];
		$ok  = true;
		if ( isset( $job['expect'] ) ) {
			$hay = wp_json_encode( $node['settings'] );
			$ok  = false !== strpos( $hay, $job['expect'] );
		}
		if ( $ok ) {
			foreach ( $job['set'] as $k => $v ) {
				$node['settings'][ $k ] = $v;
			}
			$log[] = $node['id'];
		} else {
			$log[] = $node['id'] . '!';
		}
	}
	foreach ( $node as &$c ) {
		if ( is_array( $c ) ) {
			b1r38_walk( $c, $set, $log );
		}
	}
}

function b1r38_find_bg( $node, $id ) {
	if ( ! is_array( $node ) ) {
		return 0;
	}
	if ( isset( $node['id'] ) && $id === $node['id'] && ! empty( $node['settings']['background_image']['id'] ) ) {
		return (int) $node['settings']['background_image']['id'];
	}
	foreach ( $node as $c ) {
		if ( is_array( $c ) ) {
			$r = b1r38_find_bg( $c, $id );
			if ( $r ) {
				return $r;
			}
		}
	}
	return 0;
}

function b1r38_tr_ind() {
	$l = get_term_link( 46 );
	return is_wp_error( $l ) ? home_url( '/tr/product-category/endustriyel-itfaiye-araclari-tr/' ) : (string) $l;
}

function b1r38_files( &$rep ) {
	$sha  = '77fc99626e5266ee3a0fa4df825429d68052e310';
	$base = 'https://raw.githubusercontent.com/yakupudul/dijitaloperation/' . $sha . '/b1yangin-r18/';
	$dir  = get_stylesheet_directory() . '/b1-inc/';
	$want = array(
		'r18.php'       => 'cf60a99821fea04bb0f03b03f2d7e5bb520f1e1a',
		'r36-panel.php' => 'a99a717334e510dbffe4763a9478b85c28fec0a9',
	);
	foreach ( $want as $f => $s1 ) {
		if ( file_exists( $dir . $f ) && sha1_file( $dir . $f ) === $s1 ) {
			$rep[] = $f . ':same';
			continue;
		}
		$r = wp_remote_get( $base . $f, array( 'timeout' => 30 ) );
		$b = is_wp_error( $r ) ? '' : wp_remote_retrieve_body( $r );
		if ( sha1( $b ) !== $s1 ) {
			$rep[] = $f . ':sha';
			continue;
		}
		if ( file_exists( $dir . $f ) && false === get_option( 'b1_r38_bak_' . str_replace( array( '.', '-' ), '_', $f ) ) ) {
			update_option( 'b1_r38_bak_' . str_replace( array( '.', '-' ), '_', $f ), (string) file_get_contents( $dir . $f ), false );
		}
		$rep[] = $f . ':' . ( false !== file_put_contents( $dir . $f, $b ) ? 'ok' : 'fail' );
	}
	$up  = wp_upload_dir();
	$pdf = array(
		'B1-Fire-Catalog.pdf'     => 'b5d7781d0d5aaffe8b7b736407d9fb8620ab85fd',
		'B1_Fire_KatalogK_TR.pdf' => '3a5c76a8c991dcd0b3b0db8fd90742d614e95709',
	);
	foreach ( $pdf as $f => $s1 ) {
		$dst = $up['basedir'] . '/2026/11/' . $f;
		if ( file_exists( $up['basedir'] . '/2026/11/r38-eski-' . $f ) ) {
			$rep[] = $f . ':done';
			continue;
		}
		$tmp = download_url( $base . 'm38/' . $f, 300 );
		if ( is_wp_error( $tmp ) ) {
			$rep[] = $f . ':dl';
			continue;
		}
		if ( sha1_file( $tmp ) !== $s1 ) {
			@unlink( $tmp );
			$rep[] = $f . ':sha';
			continue;
		}
		if ( file_exists( $dst ) ) {
			@copy( $dst, $up['basedir'] . '/2026/11/r38-eski-' . $f );
		}
		$ok = @copy( $tmp, $dst );
		@unlink( $tmp );
		$rep[] = $f . ':' . ( $ok ? filesize( $dst ) : 'fail' );
	}
}

add_action( 'init', function () {
	if ( get_option( 'b1_r18_yama10' ) || get_transient( 'b1_r38_lock' ) ) {
		return;
	}
	set_transient( 'b1_r38_lock', 1, 600 );
	@set_time_limit( 600 );
	require_once ABSPATH . 'wp-admin/includes/file.php';
	global $wpdb;
	$rep = array();
	b1r38_files( $rep );

	$raw173 = $wpdb->get_var( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=173 AND meta_key='_elementor_data' LIMIT 1" );
	$water  = b1r38_find_bg( json_decode( (string) $raw173, true ), 'b26cac7' );
	$rep[]  = 'water:' . $water;

	$mv    = 891;
	$bg    = function ( $id ) {
		return array( 'background_image' => b1r38_img( $id ) );
	};
	$img   = function ( $id ) {
		return array( 'image' => b1r38_img( $id ) );
	};
	$home  = array(
		'bae529f' => array( 'expect' => 'endustriyel-8x4', 'set' => $img( 901 ) ),
		'a6679a2' => array( 'expect' => 'electrical-fire-monitor', 'set' => $img( 902 ) ),
		'18f6ede' => array( 'expect' => 'tanker-3', 'set' => $img( 903 ) ),
		'f739d6a' => array( 'expect' => '360', 'set' => array( 'starting_number' => 0, 'ending_number' => 135, 'prefix' => '±', 'suffix' => '°' ) ),
	);
	$jobs  = array(
		258 => $home + array( 'eca5fea' => array( 'expect' => 'hazmat', 'set' => array( 'link' => array( 'url' => home_url( '/product-category/industrial-vehicles/' ), 'is_external' => '', 'nofollow' => '', 'custom_attributes' => '' ) ) ) ),
		431 => $home + array( 'eca5fea' => array( 'expect' => 'hazmat', 'set' => array( 'link' => array( 'url' => b1r38_tr_ind(), 'is_external' => '', 'nofollow' => '', 'custom_attributes' => '' ) ) ) ),
		172 => array(
			'6506d96' => array( 'expect' => 'filo-fabrika', 'set' => $bg( 896 ) ),
			'3cd5bb5' => array( 'expect' => 'filo-fabrika', 'set' => $img( $water ) ),
			'a52e0e0' => array( 'expect' => 'turntable-ladder-2', 'set' => $img( $mv ) ),
			'6fd938b' => array( 'expect' => 'Lorem', 'set' => array( 'editor' => '<p>Join our engineering and production team in İzmir.</p>' ) ),
			'23354b7' => array( 'expect' => 'Lorem', 'set' => array( 'editor' => '<p>Trade fairs, new vehicles and company news.</p>' ) ),
		),
		459 => array(
			'6506d96' => array( 'expect' => 'filo-fabrika', 'set' => $bg( 896 ) ),
			'5db119e' => array( 'expect' => 'aerial-factory', 'set' => $img( $water ) ),
			'4f7f45c' => array( 'expect' => 'turntable-ladder-2', 'set' => $img( $mv ) ),
		),
		173 => array(
			'000276a' => array( 'expect' => 'turntable-ladder-2', 'set' => $img( $mv ) ),
			'59139b5' => array( 'expect' => 'Lorem', 'set' => array( 'editor' => '<p>Join our engineering and production team in İzmir.</p>' ) ),
			'1564e8f' => array( 'expect' => 'Lorem', 'set' => array( 'editor' => '<p>Trade fairs, new vehicles and company news.</p>' ) ),
		),
		458 => array(
			'd632809' => array( 'expect' => 'home-55', 'set' => $img( $mv ) ),
		),
		174 => array(
			'ba23e4d' => array( 'expect' => 'turntable-ladder-3', 'set' => $bg( $mv ) ),
			'493031f' => array( 'expect' => 'endustriyel-kar', 'set' => $img( 900 ) ),
			'5ddfbe5' => array( 'expect' => 'filo-fabrika', 'set' => $img( $water ) ),
		),
		461 => array(
			'ba23e4d' => array( 'expect' => 'turntable-ladder-3', 'set' => $bg( $mv ) ),
			'493031f' => array( 'expect' => 'endustriyel-kar', 'set' => $img( 900 ) ),
			'5ddfbe5' => array( 'expect' => 'filo-fabrika', 'set' => $img( $water ) ),
		),
	);
	if ( ! $water ) {
		foreach ( array( 172, 459, 174, 461 ) as $p ) {
			unset( $jobs[ $p ]['3cd5bb5'], $jobs[ $p ]['5db119e'], $jobs[ $p ]['5ddfbe5'] );
		}
	}
	foreach ( $jobs as $pid => $set ) {
		if ( 'page' !== get_post_type( $pid ) ) {
			$rep[] = $pid . ':notpage';
			continue;
		}
		$cur  = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_elementor_data' LIMIT 1", $pid ) );
		$data = is_string( $cur ) ? json_decode( $cur, true ) : null;
		if ( ! is_array( $data ) ) {
			$rep[] = $pid . ':nodata';
			continue;
		}
		if ( false === get_option( 'b1_r38_bak_' . $pid ) ) {
			update_option( 'b1_r38_bak_' . $pid, (string) $cur, false );
		}
		$log = array();
		b1r38_walk( $data, $set, $log );
		$json = wp_json_encode( $data );
		$ok   = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE post_id=%d AND meta_key='_elementor_data'", $json, $pid ) );
		wp_cache_delete( $pid, 'post_meta' );
		delete_post_meta( $pid, '_elementor_element_cache' );
		delete_post_meta( $pid, '_elementor_css' );
		$rep[] = $pid . ':' . implode( ',', $log ) . ':w' . (int) $ok;
	}
	if ( class_exists( '\Elementor\Plugin' ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action( 'litespeed_purge_all' );
	update_option( 'b1_r38_report', implode( ' ', $rep ), false );
	update_option( 'b1_r18_yama10', time(), false );
	delete_transient( 'b1_r38_lock' );
}, 136 );
