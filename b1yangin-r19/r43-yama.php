<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b1r43_px( $t, $r, $b, $l ) {
	return array( 'unit' => 'px', 'top' => (string) $t, 'right' => (string) $r, 'bottom' => (string) $b, 'left' => (string) $l, 'isLinked' => false );
}
function b1r43_gap( $n ) {
	return array( 'unit' => 'px', 'size' => $n, 'column' => (string) $n, 'row' => (string) $n, 'isLinked' => true );
}
function b1r43_n( $n, $u = 'px' ) {
	return array( 'unit' => $u, 'size' => $n, 'sizes' => array() );
}
function b1r43_el( $id, $type, $s, $kids = array(), $inner = true ) {
	$e = array( 'id' => $id, 'elType' => 'container' === $type ? 'container' : 'widget', 'settings' => $s, 'elements' => $kids, 'isInner' => $inner );
	if ( 'container' !== $type ) {
		$e['widgetType'] = $type;
	}
	return $e;
}
/* One linked card: photo whole in its frame, title, text, arrow. */
function b1r43_card( $n, $c, $w, $wt ) {
	$z  = b1r43_px( 0, 0, 0, 0 );
	$p  = 'b1kr' . $n;
	$up = array( 'unit' => '%', 'size' => 100, 'sizes' => array() );
	return b1r43_el( $p . 'a', 'container', array(
		'flex_direction' => 'column', 'flex_gap' => b1r43_gap( 0 ), 'padding' => $z,
		'link' => array( 'url' => $c['url'], 'is_external' => '', 'nofollow' => '' ), 'html_tag' => 'a',
		'custom_css' => 'selector{box-shadow:0 2px 12px rgba(0,0,0,.08);transition:box-shadow .25s ease;min-height:0}selector:hover{box-shadow:0 10px 26px rgba(0,0,0,.16)}selector img{transition:transform .5s ease}selector:hover img{transform:scale(1.03)}selector .elementor-icon{transition:transform .25s ease}selector:hover .elementor-icon{transform:translateX(4px)}',
		'overflow' => 'hidden',
		'width' => array( 'unit' => 'custom', 'size' => $w ), 'width_tablet' => array( 'unit' => 'custom', 'size' => $wt ), 'width_mobile' => $up,
		'background_background' => 'classic', '__globals__' => array( 'background_color' => 'globals/colors?id=b1whit0' ),
		'content_width' => 'full', 'animation' => 'fadeInUp', 'animation_delay' => (string) ( ( $n - 1 ) * 120 ),
	), array(
		b1r43_el( $p . 'b', 'container', array(
			'content_width' => 'full', 'padding' => $z, 'background_background' => 'classic', 'background_color' => '#1C1C1C',
			'width' => $up, '_flex_size' => 'none', 'min_height' => b1r43_n( 0 ),
			'custom_css' => 'selector{position:relative;overflow:hidden;aspect-ratio:16/9}',
		), array(
			b1r43_el( $p . 'c', 'image', array(
				'image_size' => 'large', 'link_to' => 'none',
				'image' => array( 'id' => $c['img'], 'url' => wp_get_attachment_url( $c['img'] ) ),
				'custom_css' => 'selector{position:absolute;inset:0;z-index:1;margin:0!important;width:100%;height:100%}selector .elementor-widget-container{height:100%;width:100%}selector img{display:block;width:100%!important;height:100%!important;max-width:none!important;object-fit:contain!important;border-radius:0!important}',
			) ),
		) ),
		b1r43_el( $p . 'd', 'container', array(
			'flex_direction' => 'row', 'flex_align_items' => 'flex-end', 'flex_justify_content' => 'space-between', 'flex_wrap' => 'nowrap',
			'flex_gap' => b1r43_gap( 24 ), 'padding' => b1r43_px( 24, 28, 28, 28 ), 'padding_mobile' => b1r43_px( 20, 20, 22, 20 ),
			'content_width' => 'full', '_flex_size' => 'grow',
		), array(
			b1r43_el( $p . 'e', 'container', array(
				'flex_direction' => 'column', 'flex_gap' => b1r43_gap( 8 ), 'padding' => $z, '_flex_size' => 'grow', '_flex_align_self' => 'flex-start',
				'min_width' => array( 'unit' => 'px', 'size' => 0 ), 'content_width' => 'full', 'custom_css' => 'selector{flex:1 1 0;min-width:0}',
			), array(
				b1r43_el( $p . 'f', 'heading', array(
					'title' => $c['t'], 'header_size' => 'h3', '__globals__' => array( 'title_color' => 'globals/colors?id=text' ),
					'typography_typography' => 'custom', 'typography_font_size' => b1r43_n( 22 ), 'typography_font_size_mobile' => b1r43_n( 21 ),
					'typography_font_weight' => '500', 'typography_line_height' => b1r43_n( 1.2, 'em' ), 'typography_letter_spacing' => b1r43_n( -0.01, 'em' ),
				) ),
				b1r43_el( $p . 'g', 'text-editor', array(
					'editor' => '<p>' . $c['p'] . '</p>', '__globals__' => array( 'text_color' => 'globals/colors?id=b1mute0' ),
					'typography_typography' => 'custom', 'typography_font_size' => b1r43_n( 15 ), 'typography_line_height' => b1r43_n( 1.6, 'em' ),
				) ),
			) ),
			b1r43_el( $p . 'h', 'icon', array(
				'selected_icon' => array( 'value' => 'fas fa-arrow-right', 'library' => 'fa-solid' ), 'size' => b1r43_n( 18 ), '_flex_size' => 'none',
				'__globals__' => array( 'primary_color' => 'globals/colors?id=primary' ),
			) ),
		) ),
	) );
}
/* $pad null: inner row; array( top, bottom ): a section of its own. */
function b1r43_row( $id, $cards, $pad = null ) {
	$four = 4 === count( $cards );
	$kids = array();
	foreach ( array_values( $cards ) as $i => $c ) {
		$kids[] = b1r43_card( $i + 1, $c, $four ? 'calc(25% - 22.5px)' : 'calc(33.333% - 20px)', $four ? 'calc(50% - 15px)' : 'calc(33.333% - 20px)' );
	}
	$s = array( 'flex_direction' => 'row', 'flex_wrap' => 'wrap', 'flex_wrap_mobile' => 'wrap', 'flex_align_items' => 'stretch', 'flex_gap' => b1r43_gap( 30 ), 'flex_gap_mobile' => b1r43_gap( 20 ) );
	if ( null === $pad ) {
		$s += array( 'content_width' => 'full', 'padding' => b1r43_px( 0, 0, 0, 0 ) );
	} else {
		$s += array(
			'content_width' => 'boxed', 'boxed_width' => b1r43_n( 1352 ),
			'padding' => b1r43_px( $pad[0], 32, $pad[1], 32 ), 'padding_tablet' => b1r43_px( round( $pad[0] * .8 ), 24, round( $pad[1] * .8 ), 24 ), 'padding_mobile' => b1r43_px( round( $pad[0] * .6 ), 16, round( $pad[1] * .6 ), 16 ),
			'background_background' => 'classic', '__globals__' => array( 'background_color' => 'globals/colors?id=b1surf0' ),
		);
	}
	return b1r43_el( $id, 'container', $s, $kids, null === $pad );
}
function b1r43_get( $id ) {
	$raw = get_post_meta( $id, '_elementor_data', true );
	return is_string( $raw ) ? json_decode( $raw, true ) : $raw;
}
function &b1r43_ref( &$els, $id ) {
	$no = null;
	foreach ( $els as $k => $x ) {
		if ( $x['id'] === $id ) {
			return $els[ $k ];
		}
		if ( ! empty( $x['elements'] ) ) {
			$r = &b1r43_ref( $els[ $k ]['elements'], $id );
			if ( null !== $r ) {
				return $r;
			}
			unset( $r );
		}
	}
	return $no;
}
function b1r43_swap( &$els, $id, $new ) {
	foreach ( $els as $k => &$x ) {
		if ( $x['id'] === $id ) {
			if ( null === $new ) {
				unset( $els[ $k ] );
				$els = array_values( $els );
			} else {
				$els[ $k ] = $new;
			}
			return true;
		}
		if ( ! empty( $x['elements'] ) && b1r43_swap( $x['elements'], $id, $new ) ) {
			return true;
		}
	}
	return false;
}
function b1r43_set( &$els, $id, $key, $val, &$log ) {
	$r = &b1r43_ref( $els, $id );
	if ( null === $r ) {
		$log[] = 'yok:' . $id;
		return;
	}
	$r['settings'][ $key ] = $val;
	unset( $r['htmlCache'] );
}
function b1r43_texts( $els, &$out ) {
	foreach ( $els as $x ) {
		foreach ( array( 'title', 'editor', 'text' ) as $k ) {
			if ( isset( $x['widgetType'], $x['settings'][ $k ] ) && is_string( $x['settings'][ $k ] ) ) {
				$out[ $x['id'] ][ $k ] = $x['settings'][ $k ];
			}
		}
		if ( ! empty( $x['elements'] ) ) {
			b1r43_texts( $x['elements'], $out );
		}
	}
	return $out;
}
/* Same layout as the English page, texts of the Turkish one. */
function b1r43_clone( $els, $texts, $map = array() ) {
	foreach ( $els as &$x ) {
		$from = isset( $map[ $x['id'] ] ) ? $map[ $x['id'] ] : $x['id'];
		if ( isset( $texts[ $from ] ) ) {
			foreach ( $texts[ $from ] as $k => $v ) {
				$x['settings'][ $k ] = $v;
			}
		}
		unset( $x['htmlCache'] );
		if ( ! empty( $x['elements'] ) ) {
			$x['elements'] = b1r43_clone( $x['elements'], $texts, $map );
		}
	}
	return $els;
}
function b1r43_save( $id, $els ) {
	add_option( 'b1_r43_bak_' . $id, get_post_meta( $id, '_elementor_data', true ), '', false );
	update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $els ) ) );
	delete_post_meta( $id, '_elementor_element_cache' );
	delete_post_meta( $id, '_elementor_css' );
	delete_post_meta( $id, '_elementor_page_assets' );
}

function b1r43_run() {
	$log = array();

	/* Category photo strips: only the photos crossed out in the client's file stay out. */
	$f = get_stylesheet_directory() . '/b1-inc/r18.php';
	$s = file_get_contents( $f );
	if ( 'b9b92a4b5ce134bdacb791adec67094b502d0743' === sha1( $s ) ) {
		add_option( 'b1_r43_bak_r18', $s, '', false );
		$n = str_replace(
			array( '= array( 767, 766, 765, 892, 893, 894, 895 );', '= array( 768, 764, 387, 652, 388, 783, 897, 898, 899 );' ),
			array( '= array( 767, 766, 765, 770, 383, 892, 893, 894, 895 );', '= array( 768, 764, 387, 652, 897, 898, 899 );' ),
			$s, $c
		);
		$log['r18'] = $c;
		if ( 2 === $c ) {
			file_put_contents( $f, $n );
			if ( function_exists( 'opcache_invalidate' ) ) {
				opcache_invalidate( $f, true );
			}
		}
	} else {
		$log['r18'] = 'farkli:' . sha1( $s );
	}

	$u   = 'get_permalink';
	$alan = '[b1_tesis_alani]';
	$en  = array(
		'hak' => array( 't' => 'About us', 'p' => $alan . ' of modern production in Yazıbaşı, İzmir.', 'img' => 762, 'url' => $u( 173 ) ),
		'mis' => array( 't' => 'Mission &amp; Vision', 'p' => 'Innovation, quality and respect for the environment.', 'img' => 891, 'url' => $u( 174 ) ),
		'kar' => array( 't' => 'Careers', 'p' => 'Join our engineering and production team in İzmir.', 'img' => 785, 'url' => $u( 610 ) ),
		'hab' => array( 't' => 'News', 'p' => 'Trade fairs, new vehicles and company news.', 'img' => 796, 'url' => $u( 175 ) ),
	);
	$tr  = array(
		'hak' => array( 't' => 'Hakkımızda', 'p' => "İzmir Yazıbaşı'nda " . $alan . ' modern üretim alanı.', 'img' => 762, 'url' => $u( 458 ) ),
		'mis' => array( 't' => 'Misyon ve Vizyon', 'p' => 'Yenilik, kalite ve çevreye saygı.', 'img' => 891, 'url' => $u( 461 ) ),
		'kar' => array( 't' => 'Kariyer', 'p' => "İzmir'deki mühendislik ve üretim ekibimize katılın.", 'img' => 785, 'url' => $u( 611 ) ),
		'hab' => array( 't' => 'Haberler', 'p' => 'Fuarlar, yeni araçlar ve şirket haberleri.', 'img' => 796, 'url' => $u( 466 ) ),
	);
	$log['url'] = array_merge( wp_list_pluck( $en, 'url' ), array_values( wp_list_pluck( $tr, 'url' ) ) );
	$sec = function ( $l, $ids ) {
		return array_map( function ( $i ) use ( $l ) { return $l[ $i ]; }, $ids );
	};

	/* Company and About: Turkish pages take the English layout. */
	$t459 = array(); b1r43_texts( b1r43_get( 459 ), $t459 );
	$t458 = array(); b1r43_texts( b1r43_get( 458 ), $t458 );
	$t458['bdbe44f']['editor'] = str_replace( 'devam ediyor.Sadece', 'devam ediyor. Sadece', $t458['bdbe44f']['editor'] );

	$d = b1r43_get( 172 );
	$log[172] = b1r43_swap( $d, '598c9fa', b1r43_row( 'b1krow1', $sec( $en, array( 'hak', 'mis', 'kar', 'hab' ) ), array( 60, 60 ) ) );
	b1r43_save( 172, $d );
	$d = b1r43_clone( $d, $t459 );
	$log[459] = b1r43_swap( $d, 'b1krow1', b1r43_row( 'b1krow1', $sec( $tr, array( 'hak', 'mis', 'kar', 'hab' ) ), array( 60, 60 ) ) );
	b1r43_save( 459, $d );

	$d = b1r43_get( 173 );
	$log[173] = b1r43_swap( $d, '9f6f59d', b1r43_row( 'b1krow1', $sec( $en, array( 'mis', 'kar', 'hab' ) ), array( 60, 60 ) ) );
	b1r43_save( 173, $d );
	$d = b1r43_clone( $d, $t458, array( 'abd42c1' => '57e5ae7', '794241e' => 'dc3ad1d' ) );
	$log[458] = b1r43_swap( $d, 'b1krow1', b1r43_row( 'b1krow1', $sec( $tr, array( 'mis', 'kar', 'hab' ) ), array( 60, 60 ) ) );
	b1r43_save( 458, $d );

	/* Mission & Vision. */
	$d = b1r43_get( 174 );
	$log[174] = b1r43_swap( $d, '0d9679b', b1r43_row( 'b1krow1', $sec( $en, array( 'hak', 'kar', 'hab' ) ) ) );
	$hero = b1r43_ref( $d, 'ba23e4d' );
	b1r43_save( 174, $d );
	$d = b1r43_get( 461 );
	$log[461] = b1r43_swap( $d, '0d9679b', b1r43_row( 'b1krow1', $sec( $tr, array( 'hak', 'kar', 'hab' ) ) ) );
	b1r43_set( $d, 'c6ee9f0', 'editor', "<p>Ürün inovasyonu en önemli misyonumuzdur. B1yangın'da inovasyon odağı; uzmanlıktan yararlanmak, bilgi ve deneyimi paylaşmak için iç ve dış kaynaklardan oluşan çeşitli bir ekip kurmak anlamına gelir. Tüm birimlerimizde iç ve dış müşterilerimizin gereksinimlerini doğru algılar, beklentilerini karşılarken proaktif ve yenilikçi bir yaklaşım izleriz.</p>", $log );
	b1r43_save( 461, $d );

	/* Careers: same page head as the sister pages, cards at the end. */
	foreach ( array( 610 => $en, 611 => $tr ) as $pid => $l ) {
		$d = b1r43_get( $pid );
		$t = array(); b1r43_texts( $d, $t );
		$h = array( $hero );
		b1r43_set( $h, 'ba23e4d', 'background_image', array( 'id' => 785, 'url' => wp_get_attachment_url( 785 ) ), $log );
		b1r43_set( $h, 'd07581e', 'title', $t['eyebrow']['title'], $log );
		b1r43_set( $h, 'b1262b6', 'title', $t['title01']['title'], $log );
		b1r43_set( $h, 'aca6605', 'editor', str_replace( 'B1 Yangın Fire Safety Equipment &amp; Vehicles', 'B1yangın', $t['intro01']['editor'] ), $log );
		$log[ $pid ] = b1r43_swap( $d, 'hero001', $h[0] );
		if ( 610 === $pid ) {
			b1r43_set( $d, 'infotx', 'editor', str_replace( 'info@b1yangin.com', '<a href="mailto:[b1_eposta]">[b1_eposta]</a>', $t['infotx']['editor'] ), $log );
		}
		$d[] = b1r43_row( 'b1krow1', $sec( $l, array( 'hak', 'mis', 'hab' ) ), array( 0, 90 ) );
		b1r43_save( $pid, $d );
	}

	/* News list. */
	foreach ( array( 210 => $en, 577 => $tr ) as $pid => $l ) {
		$d = b1r43_get( $pid );
		$log[ $pid ] = b1r43_swap( $d, '3b1cfbb', b1r43_row( 'b1krow1', $sec( $l, array( 'hak', 'mis', 'kar' ) ) ) );
		b1r43_save( $pid, $d );
	}

	/* Product overview: equal titles; the Turkish page takes the linked English cards. */
	$d = b1r43_get( 691 );
	foreach ( array( 'f356bc1', 'fef3ff1' ) as $i ) {
		b1r43_set( $d, $i, 'typography_font_size', b1r43_n( 22 ), $log );
	}
	b1r43_save( 691, $d );
	$grid = b1r43_ref( $d, '3b5f245' );
	$d    = b1r43_get( 692 );
	$t    = array(); b1r43_texts( $d, $t );
	$kart = array(
		'f9fc2c9' => array( 56, 'f356bc1', 'e47531a', '630459a', '81db059' ),
		'7bba9a4' => array( 37, 'fef3ff1', '040b417', 'b1fb8da', '01a0039' ),
		'cb92824' => array( 51, '018489a', 'd2868bd', '5b54b2e', 'c44785c' ),
		'42b53f5' => array( 46, 'a8375bd', '17ed8be', '467dcd6', '4c3252e' ),
		'0fe5288' => array( 131, 'f3b3fbe', '99d636e', '135cf48', 'a7874f6' ),
		'bf12d64' => array( 61, 'a9d5c45', '69def1c', '4cbc893', '3e6c786' ),
	);
	$g = array( $grid );
	foreach ( $kart as $i => $k ) {
		$l = get_term_link( (int) $k[0] );
		if ( is_wp_error( $l ) ) {
			$log[] = 'link:' . $k[0];
			continue;
		}
		b1r43_set( $g, $i, 'link', array( 'url' => $l, 'is_external' => '', 'nofollow' => '' ), $log );
		b1r43_set( $g, $k[1], 'title', $t[ $k[3] ]['title'], $log );
		b1r43_set( $g, $k[2], 'editor', $t[ $k[4] ]['editor'], $log );
		$log['link'][ $k[0] ] = $l;
	}
	$log[692] = b1r43_swap( $d, 'bfe3b16', $g[0] ) && b1r43_swap( $d, 'a49566c', null );
	b1r43_save( 692, $d );

	/* Home. */
	$d = b1r43_get( 258 );
	b1r43_set( $d, '6beed99', 'title', 'B1YANGIN · İZMİR', $log );
	b1r43_set( $d, '6885e66', 'editor', '<p>Fire trucks, hydraulic platforms and turntable ladders up to 45 metres and firefighting components, built to international standards.</p>', $log );
	b1r43_set( $d, 'c2ff92a', 'editor', '<p>Fire trucks, hydraulic platforms and turntable ladders up to 45 metres and firefighting components, designed and manufactured in İzmir.</p>', $log );
	b1r43_save( 258, $d );
	$d = b1r43_get( 431 );
	b1r43_set( $d, '6beed99', 'title', 'B1YANGIN · İZMİR', $log );
	b1r43_set( $d, '6885e66', 'editor', '<p>Uluslararası standartlarda üretilen itfaiye araçları, 45 metreye kadar hidrolik platform ve döner merdivenler ile yangınla mücadele ekipmanları.</p>', $log );
	b1r43_set( $d, 'c2ff92a', 'editor', "<p>İzmir'de tasarlanan ve üretilen itfaiye araçları, 45 metreye kadar hidrolik platform ve döner merdivenler ile yangınla mücadele ekipmanları.</p>", $log );
	b1r43_set( $d, 'b93712c', 'editor', '<p>' . $t458['cf0291a']['title'] . '</p>', $log );
	$log[431] = b1r43_swap( $d, '6f0bf62', null );
	foreach ( array( '6a5fdb6', '8bc1891', '2a30398', 'd36e195', '81abc23', '980f626', 'eb84773' ) as $i ) {
		b1r43_set( $d, $i, 'thousand_separator_char', '.', $log );
	}
	foreach ( array( '2a30398', '980f626' ) as $i ) {
		b1r43_set( $d, $i, 'suffix', ' L/dk', $log );
	}
	b1r43_save( 431, $d );

	/* Contact: one address everywhere, as a link. */
	foreach ( array( 176, 462 ) as $pid ) {
		$d = b1r43_get( $pid );
		b1r43_set( $d, '069ace9', 'editor', '<p><a href="mailto:[b1_eposta]">[b1_eposta]</a></p>', $log );
		b1r43_save( $pid, $d );
	}
	update_option( 'options_eposta', 'info@b1yangin.com', false );
	update_option( '_options_eposta', 'field_b1_eposta', false );

	/* Search descriptions with old figures. */
	foreach ( array(
		431 => "İzmir'de uluslararası standartlarda itfaiye araçları, 45 metreye kadar hidrolik platform ve döner merdivenler ile yangınla mücadele ekipmanları üretiyoruz.",
		459 => "B1yangın'ın deneyimli mühendislik ekibi ve İzmir Yazıbaşı'ndaki [b1_tesis_alani] modern üretim tesisi hakkında bilgi alın.",
		176 => 'Contact B1yangın in Torbalı, İzmir: +90 232 281 12 32, info@b1yangin.com.',
	) as $pid => $v ) {
		add_option( 'b1_r43_seo_' . $pid, get_post_meta( $pid, '_moxdop_seo_description', true ), '', false );
		update_post_meta( $pid, '_moxdop_seo_description', $v );
	}

	/* The same fair carries the same date in both languages. */
	foreach ( array( 470 => 181, 471 => 182 ) as $a => $b ) {
		$p = get_post( $b );
		add_option( 'b1_r43_date_' . $a, get_post( $a )->post_date, '', false );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_date' => $p->post_date, 'post_date_gmt' => $p->post_date_gmt ), array( 'ID' => $a ) );
		clean_post_cache( $a );
	}

	if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action( 'litespeed_purge_all' );
	return $log;
}

add_action( 'init', function () {
	if ( get_option( 'b1_r18_yama15' ) || get_transient( 'b1_r43_lock' ) ) {
		return;
	}
	set_transient( 'b1_r43_lock', 1, 120 );
	update_option( 'b1_r43_report', b1r43_run(), false );
	update_option( 'b1_r18_yama15', time(), false );
	delete_transient( 'b1_r43_lock' );
}, 120 );
