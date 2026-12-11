<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b1r24_newid() {
	return substr( md5( uniqid( '', true ) . wp_rand() ), 0, 7 );
}

function b1r24_reid( &$el ) {
	$el['id'] = b1r24_newid();
	if ( ! empty( $el['elements'] ) ) {
		foreach ( $el['elements'] as &$c ) {
			b1r24_reid( $c );
		}
	}
}

function b1r24_urls( &$node, $map, $urls, &$n ) {
	if ( ! is_array( $node ) ) {
		return;
	}
	if ( isset( $node['url'] ) && is_string( $node['url'] ) ) {
		foreach ( $map as $k => $id ) {
			if ( false !== strpos( $node['url'], $k ) ) {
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
			b1r24_urls( $c, $map, $urls, $n );
		}
	}
}

function &b1r24_find_parent( &$els, $child_id ) {
	foreach ( $els as &$el ) {
		if ( ! empty( $el['elements'] ) ) {
			foreach ( $el['elements'] as $c ) {
				if ( isset( $c['id'] ) && $c['id'] === $child_id ) {
					return $el;
				}
			}
			$r = &b1r24_find_parent( $el['elements'], $child_id );
			if ( null !== $r ) {
				return $r;
			}
		}
	}
	$null = null;
	return $null;
}

function b1r24_set_card( &$el, $title, $text, $img_id, $img_url, $link ) {
	if ( isset( $el['settings']['link'] ) || 'container' === ( $el['elType'] ?? '' ) ) {
		if ( isset( $el['settings']['link'] ) && is_array( $el['settings']['link'] ) ) {
			$el['settings']['link']['url'] = $link;
		}
	}
	if ( ( $el['widgetType'] ?? '' ) === 'heading' ) {
		$el['settings']['title'] = $title;
	}
	if ( ( $el['widgetType'] ?? '' ) === 'text-editor' ) {
		$el['settings']['editor'] = '<p>' . esc_html( $text ) . '</p>';
	}
	if ( ( $el['widgetType'] ?? '' ) === 'image' ) {
		$el['settings']['image'] = array( 'id' => $img_id, 'url' => $img_url, 'alt' => '', 'source' => 'library', 'size' => '' );
	}
	if ( ! empty( $el['elements'] ) ) {
		foreach ( $el['elements'] as &$c ) {
			b1r24_set_card( $c, $title, $text, $img_id, $img_url, $link );
		}
	}
}

add_action( 'init', function () {
	if ( get_option( 'b1_r24_done' ) || get_transient( 'b1_r24_lock' ) ) {
		return;
	}
	set_transient( 'b1_r24_lock', 1, 120 );
	$rep = array();

	/* 1. Code files. */
	if ( ! get_option( 'b1_r18_yama2' ) ) {
		$sha   = '8f88dc6ab60474c3072e0b87360c548546a679ce';
		$files = array(
			'r17.php' => 'ba33ce6a29f1a535393102799205a218a45038cb',
			'r18.php' => '36b39088b7ca3137d366941b9ce05d178effc070',
		);
		$got = array();
		foreach ( $files as $f => $want ) {
			$r = wp_remote_get( 'https://raw.githubusercontent.com/yakupudul/dijitaloperation/' . $sha . '/b1yangin-r18/' . $f, array( 'timeout' => 30 ) );
			$b = is_wp_error( $r ) ? '' : wp_remote_retrieve_body( $r );
			if ( sha1( $b ) !== $want ) {
				update_option( 'b1_r24_err', 'sha ' . $f, false );
				delete_transient( 'b1_r24_lock' );
				return;
			}
			$got[ $f ] = $b;
		}
		$dir = get_stylesheet_directory() . '/b1-inc/';
		update_option( 'b1_r24_r17_bak', file_get_contents( $dir . 'r17.php' ), false );
		update_option( 'b1_r24_r18_bak', file_get_contents( $dir . 'r18.php' ), false );
		foreach ( $got as $f => $b ) {
			file_put_contents( $dir . $f, $b );
		}
		update_option( 'b1_r18_yama2', time(), false );
		$rep[] = 'code ok';
	}

	/* 2. Image swaps in page data. */
	$jobs = array(
		176 => array( 'b1yangin-fabrika-havadan-scaled' => 778 ),
		462 => array( 'b1yangin-fabrika-havadan-scaled' => 778 ),
		174 => array( 'b1yangin-misyon-fabrika-onu' => 782, 'b1yangin-home-66' => 783, 'b1yangin-home-arazi' => 761, 'b1yangin-municipal-1' => 781 ),
		461 => array( 'b1yangin-misyon-fabrika-onu' => 782, 'b1yangin-home-66' => 783, 'b1yangin-home-arazi' => 761, 'b1yangin-municipal-1' => 781 ),
		177 => array( 'b1yangin-tanker-3' => 785 ),
		463 => array( 'b1yangin-tanker-3' => 785 ),
		691 => array( 'b1-electrical-fire-monitor' => 784 ),
		692 => array( 'b1-electrical-fire-monitor' => 784 ),
	);
	global $wpdb;
	foreach ( $wpdb->get_col( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key='_elementor_data' AND p.post_type <> 'revision' AND m.meta_value LIKE '%lines-white%'" ) as $pid ) {
		$pid            = (int) $pid;
		$jobs[ $pid ]   = ( $jobs[ $pid ] ?? array() ) + array( 'b1yangin-lines-white' => 786 );
	}
	$urls = array();
	foreach ( array( 761, 778, 779, 781, 782, 783, 784, 785, 786 ) as $id ) {
		$urls[ $id ] = wp_get_attachment_image_url( $id, 'full' );
	}
	$touched = array();
	foreach ( $jobs as $pid => $map ) {
		$raw  = get_post_meta( $pid, '_elementor_data', true );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) ) {
			$rep[] = $pid . ':bad';
			continue;
		}
		if ( ! get_option( 'b1_r24_bak_' . $pid ) ) {
			update_option( 'b1_r24_bak_' . $pid, $raw, false );
		}
		$n = 0;
		b1r24_urls( $data, $map, $urls, $n );

		/* 3. Tankers card on the products overview. */
		if ( 691 === $pid || 692 === $pid ) {
			$tr     = ( 692 === $pid );
			$ind    = $tr ? 'fa44898' : '42b53f5';
			$parent = &b1r24_find_parent( $data, $ind );
			if ( null !== $parent ) {
				$kids  = $parent['elements'];
				$has   = false;
				$pos   = -1;
				$aer   = null;
				foreach ( $kids as $i => $k ) {
					if ( $k['id'] === $ind ) {
						$pos = $i;
					}
				}
				$has = false !== strpos( wp_json_encode( $kids, JSON_UNESCAPED_UNICODE ), $tr ? '"İtfaiye Tankerleri"' : '"Tankers"' );
				if ( ! $has && $pos >= 0 ) {
					$aer  = $kids[ $pos ]['settings'];
					$card = $kids[ $pos ];
					b1r24_reid( $card );
					$link = get_term_link( $tr ? 131 : 129, 'product_category' );
					b1r24_set_card(
						$card,
						$tr ? 'İtfaiye Tankerleri' : 'Tankers',
						$tr ? 'Büyük ölçekli yangın müdahalesi için yüksek kapasiteli su tankerleri.' : 'High-capacity water tankers for large-scale firefighting.',
						779,
						$urls[779],
						is_wp_error( $link ) ? '' : $link
					);
					array_splice( $kids, $pos + 1, 0, array( $card ) );
					foreach ( array( 0, 1 ) as $i ) {
						foreach ( array( 'width', 'width_tablet', 'width_mobile' ) as $wk ) {
							if ( isset( $aer[ $wk ] ) ) {
								$kids[ $i ]['settings'][ $wk ] = $aer[ $wk ];
							}
						}
					}
					$parent['elements'] = $kids;
					$n++;
					$rep[] = $pid . ':card';
				}
			}
			unset( $parent );
		}
		if ( $n ) {
			update_post_meta( $pid, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
			$touched[] = $pid;
		}
		$rep[] = $pid . ':' . $n;
	}
	foreach ( array_unique( array_merge( $touched, array( 691, 692, 176, 462, 174, 461, 177, 463 ) ) ) as $pid ) {
		delete_post_meta( $pid, '_elementor_element_cache' );
		delete_post_meta( $pid, '_elementor_css' );
	}
	if ( class_exists( '\Elementor\Plugin' ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action( 'litespeed_purge_all' );
	update_option( 'b1_r24_report', implode( ' ', $rep ), false );
	update_option( 'b1_r24_done', time(), false );
	delete_transient( 'b1_r24_lock' );
}, 130 );
