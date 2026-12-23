<?php
/* Panel screen "B1 Görseller": category hero photo and photo strip of every product category, picked from the media library. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b1p_groups() {
	return array(
		'riv'        => array( 'Rapid Intervention / Hızlı Müdahale', array( 17, 56 ) ),
		'urban'      => array( 'Urban / Şehir İçi', array( 19, 37 ) ),
		'aerial'     => array( 'Aerial Ladders / Merdivenli', array( 20, 51 ) ),
		'industrial' => array( 'Industrial / Endüstriyel', array( 18, 46 ) ),
		'hazmat'     => array( 'Hazmat', array( 121, 123 ) ),
		'water'      => array( 'Industrial Water Tenders', array( 125, 127 ) ),
		'tankers'    => array( 'Tankers / İtfaiye Tankerleri', array( 129, 131 ) ),
		'components' => array( 'Components / Yangınla Mücadele Ekipmanları', array( 7, 61 ) ),
	);
}

function b1p_group_of( $term_id ) {
	foreach ( b1p_groups() as $k => $g ) {
		if ( in_array( (int) $term_id, $g[1], true ) ) {
			return $k;
		}
	}
	return null;
}

function b1p_saved() {
	$o = get_option( 'b1_panel_gorsel' );
	return is_array( $o ) ? $o : array();
}

function b1p_slides( $term_id ) {
	$k = b1p_group_of( $term_id );
	$o = b1p_saved();
	if ( $k && isset( $o[ $k ]['slides'] ) && is_array( $o[ $k ]['slides'] ) ) {
		return array_values( array_filter( array_map( 'intval', $o[ $k ]['slides'] ) ) );
	}
	return null;
}

/* What the site shows today when nothing is saved for a group. */
function b1p_current( $k ) {
	$g     = b1p_groups()[ $k ];
	$tid   = $g[1][0];
	$hero  = 0;
	$heros = get_option( 'b1_r16_hero' );
	if ( is_array( $heros ) && ! empty( $heros[ $tid ] ) ) {
		$hero = (int) $heros[ $tid ];
	}
	$slides = function_exists( 'b1r18_slide_override' ) ? b1r18_slide_override( $tid ) : null;
	if ( ! is_array( $slides ) ) {
		$slides = function_exists( 'b1r18_first_slides' ) ? b1r18_first_slides( $tid ) : array();
	}
	return array( 'hero' => $hero, 'slides' => $slides );
}

add_filter( 'option_b1_r16_hero', function ( $map ) {
	$map = is_array( $map ) ? $map : array();
	foreach ( b1p_saved() as $k => $v ) {
		if ( ! empty( $v['hero'] ) && isset( b1p_groups()[ $k ] ) ) {
			foreach ( b1p_groups()[ $k ][1] as $tid ) {
				$map[ $tid ] = (int) $v['hero'];
			}
		}
	}
	return $map;
}, 20 );

add_action( 'admin_menu', function () {
	add_menu_page( 'B1 Görseller', 'B1 Görseller', 'edit_pages', 'b1-gorseller', 'b1p_screen', 'dashicons-format-gallery', 21 );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_b1-gorseller' === $hook ) {
		wp_enqueue_media();
		wp_enqueue_script( 'jquery-ui-sortable' );
	}
} );

add_action( 'admin_post_b1p_save', function () {
	if ( ! current_user_can( 'edit_pages' ) ) {
		wp_die( 'Yetki yok.' );
	}
	check_admin_referer( 'b1p_save' );
	$out = array();
	$in  = isset( $_POST['b1p'] ) && is_array( $_POST['b1p'] ) ? wp_unslash( $_POST['b1p'] ) : array();
	foreach ( b1p_groups() as $k => $g ) {
		if ( ! isset( $in[ $k ] ) ) {
			continue;
		}
		$hero   = absint( $in[ $k ]['hero'] ?? 0 );
		$slides = array_values( array_filter( array_map( 'absint', explode( ',', (string) ( $in[ $k ]['slides'] ?? '' ) ) ) ) );
		$out[ $k ] = array( 'hero' => $hero, 'slides' => $slides );
	}
	if ( ! get_option( 'b1_panel_gorsel_ilk' ) ) {
		$first = array();
		foreach ( array_keys( b1p_groups() ) as $k ) {
			$first[ $k ] = b1p_current( $k );
		}
		update_option( 'b1_panel_gorsel_ilk', $first, false );
	}
	update_option( 'b1_panel_gorsel', $out, false );
	if ( class_exists( '\Elementor\Plugin' ) ) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action( 'litespeed_purge_all' );
	wp_safe_redirect( admin_url( 'admin.php?page=b1-gorseller&kaydedildi=1' ) );
	exit;
} );

function b1p_thumb( $id ) {
	$u = wp_get_attachment_image_url( (int) $id, 'thumbnail' );
	return $u ? '<li class="b1p-i" data-id="' . (int) $id . '"><img src="' . esc_url( $u ) . '" alt=""><button type="button" class="b1p-x" aria-label="Kaldır">×</button></li>' : '';
}

function b1p_screen() {
	$saved = b1p_saved();
	echo '<div class="wrap b1p"><h1>B1 Görseller</h1>';
	echo '<p>Ürün kategori sayfalarındaki üst büyük fotoğraf ve alttaki fotoğraf şeridi. Seçtiğin fotoğraf İngilizce ve Türkçe sayfada birlikte değişir. Şeritteki fotoğrafları sürükleyerek sıralayabilirsin. Fotoğraflar kırpılmadan bütün gösterilir.</p>';
	if ( isset( $_GET['kaydedildi'] ) ) {
		echo '<div class="notice notice-success"><p>Kaydedildi. Değişiklik sitede yayında.</p></div>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'b1p_save' );
	echo '<input type="hidden" name="action" value="b1p_save">';
	foreach ( b1p_groups() as $k => $g ) {
		$cur    = isset( $saved[ $k ] ) ? $saved[ $k ] : b1p_current( $k );
		$hero   = (int) ( $cur['hero'] ?? 0 );
		$slides = array_map( 'intval', (array) ( $cur['slides'] ?? array() ) );
		$en     = get_term_link( (int) $g[1][0] );
		$tr     = get_term_link( (int) $g[1][1] );
		echo '<div class="b1p-g" data-k="' . esc_attr( $k ) . '"><h2>' . esc_html( $g[0] ) . '</h2>';
		echo '<p class="b1p-l">' . ( is_wp_error( $en ) ? '' : '<a href="' . esc_url( $en ) . '" target="_blank">EN sayfa</a>' ) . ( is_wp_error( $tr ) ? '' : ' · <a href="' . esc_url( $tr ) . '" target="_blank">TR sayfa</a>' ) . '</p>';
		echo '<div class="b1p-row"><div class="b1p-h"><strong>Üst fotoğraf</strong><div class="b1p-hp">' . ( $hero ? wp_get_attachment_image( $hero, 'medium' ) : '<em>Seçilmedi</em>' ) . '</div>';
		echo '<input type="hidden" name="b1p[' . esc_attr( $k ) . '][hero]" value="' . (int) $hero . '" class="b1p-hv"><button type="button" class="button b1p-hb">Değiştir</button></div>';
		echo '<div class="b1p-s"><strong>Fotoğraf şeridi</strong><ul class="b1p-list">';
		foreach ( $slides as $id ) {
			echo b1p_thumb( $id ); // phpcs:ignore
		}
		echo '</ul><input type="hidden" name="b1p[' . esc_attr( $k ) . '][slides]" value="' . esc_attr( implode( ',', $slides ) ) . '" class="b1p-sv"><button type="button" class="button b1p-sb">Fotoğraf ekle</button></div></div></div>';
	}
	submit_button( 'Kaydet' );
	echo '</form></div>';
	?>
	<style>
	.b1p-g{background:#fff;border:1px solid #dcdcde;padding:16px 20px;margin:16px 0}
	.b1p-g h2{margin:0 0 4px}.b1p-l{margin:0 0 12px}
	.b1p-row{display:flex;gap:28px;align-items:flex-start;flex-wrap:wrap}
	.b1p-h{width:260px}.b1p-hp{margin:8px 0;background:#f0f0f1;min-height:80px;display:flex;align-items:center;justify-content:center}
	.b1p-hp img{max-width:100%;height:auto;display:block}
	.b1p-s{flex:1;min-width:300px}
	.b1p-list{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0;min-height:40px}
	.b1p-i{position:relative;width:110px;height:110px;background:#f0f0f1;cursor:move;margin:0}
	.b1p-i img{width:100%;height:100%;object-fit:contain;display:block}
	.b1p-x{position:absolute;top:2px;right:2px;width:24px;height:24px;border:0;border-radius:50%;background:#1d2327;color:#fff;cursor:pointer;line-height:24px;padding:0}
	</style>
	<script>
	jQuery(function($){
		function sync($g){$g.find('.b1p-sv').val($g.find('.b1p-i').map(function(){return $(this).data('id');}).get().join(','));}
		$('.b1p-list').sortable({update:function(){sync($(this).closest('.b1p-g'));}});
		$(document).on('click','.b1p-x',function(){var $g=$(this).closest('.b1p-g');$(this).closest('.b1p-i').remove();sync($g);});
		$('.b1p-hb').on('click',function(){var $g=$(this).closest('.b1p-g');var f=wp.media({title:'Üst fotoğrafı seç',multiple:false,library:{type:'image'}});
			f.on('select',function(){var a=f.state().get('selection').first().toJSON();$g.find('.b1p-hv').val(a.id);var u=(a.sizes&&a.sizes.medium)?a.sizes.medium.url:a.url;$g.find('.b1p-hp').html('<img src="'+u+'" alt="">');});f.open();});
		$('.b1p-sb').on('click',function(){var $g=$(this).closest('.b1p-g');var f=wp.media({title:'Şeride fotoğraf ekle',multiple:true,library:{type:'image'}});
			f.on('select',function(){f.state().get('selection').each(function(m){var a=m.toJSON();var u=(a.sizes&&a.sizes.thumbnail)?a.sizes.thumbnail.url:a.url;
				$g.find('.b1p-list').append('<li class="b1p-i" data-id="'+a.id+'"><img src="'+u+'" alt=""><button type="button" class="b1p-x" aria-label="Kaldır">×</button></li>');});sync($g);});f.open();});
	});
	</script>
	<?php
}
