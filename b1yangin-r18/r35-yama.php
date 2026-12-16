<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function b1r35_walk( &$node, $set, &$n ) {
	if ( ! is_array( $node ) ) {
		return;
	}
	if ( isset( $node['id'], $node['settings'] ) && is_string( $node['id'] ) && isset( $set[ $node['id'] ] ) ) {
		foreach ( $set[ $node['id'] ] as $k => $v ) {
			$node['settings'][ $k ] = $v;
			$n++;
		}
	}
	foreach ( $node as &$c ) {
		if ( is_array( $c ) ) {
			b1r35_walk( $c, $set, $n );
		}
	}
}

add_action( 'init', function () {
	if ( get_option( 'b1_r35_done' ) || get_transient( 'b1_r35_lock' ) ) {
		return;
	}
	set_transient( 'b1_r35_lock', 1, 120 );
	global $wpdb;
	$jobs = array(
		173 => array(
			'cf0291a' => array( 'title' => 'When racing against time, there is no place for chance, only the trusted engineering of B1yangın.' ),
			'bdbe44f' => array( 'editor' => '<p>Founded in 2010, B1yangın was built on a passion for saving lives and ensuring safety in critical moments where every second counts. Since our inception, we have combined global sales expertise with advanced engineering capabilities to craft solutions ready for the toughest firefighting conditions.</p><p>Beyond commercial drives, our journey began with the sole responsibility of protecting lives in a 3,000 m² facility in Sarnıç, İzmir. Today, that journey continues in a 10,000 m² modern manufacturing plant in Yazıbaşı, İzmir, powered by a dedicated family of 100 engineering and field specialists. We do not merely assemble vehicles; we develop fully integrated safety technologies with high performance and reliability across every stage, from R&amp;D and manufacturing to field commissioning.</p><p>In full compliance with international standards, our expert engineering team develops:</p><ul><li>First response and RIV type firefighting vehicles</li><li>Urban and industrial firefighting vehicles</li><li>Aerial ladders up to 32 metres</li><li>Water and foam towers</li><li>Major firefighting components and systems</li></ul><p>Through continuous R&amp;D, advanced manufacturing technologies, premium material selection and strong partnerships, we deliver smart, differentiated solutions to the global market under a competitive pricing policy, never compromising on quality or safety.</p>' ),
			'627b8cb' => array( 'editor' => '<p>Respecting nature and future generations is our core priority. Upholding complete transparency, business ethics and professional integrity, we maintain an eco-friendly working atmosphere that values nature and contributes to a better tomorrow. Respecting local cultures and strict legal standards across all global operations, we continue to set new benchmarks in the fire security industry.</p>' ),
		),
		458 => array(
			'cf0291a' => array( 'title' => 'Zamanla yarışırken şansa yer yoktur; B1yangın’ın güvenilir mühendisliği vardır.' ),
			'bdbe44f' => array( 'editor' => '<p>2010 yılında temelleri atılan B1yangın, her saniyenin hayati önem taşıdığı kritik anlarda hayat kurtarma ve güvenliği sağlama tutkusuyla yola çıktı. Kuruluşumuzdan bu yana küresel satış uzmanlığımızı ileri mühendislik kabiliyetlerimizle birleştirerek, yangınla mücadelenin en zorlu şartlarına hazır çözümler üretiyoruz.</p><p>Maddi kaygıların ötesinde, hayat kurtarmanın ve insan hayatını korumanın sorumluluğuyla İzmir Sarnıç’taki 3.000 m²’lik alanda başlayan yolculuğumuz, bugün İzmir Yazıbaşı’ndaki 10.000 m²’lik modern üretim tesisimizde, mühendislik ve saha uzmanlarından oluşan 100 kişilik büyük bir aile ile devam ediyor. Sadece araç monte etmiyoruz; tasarımdan imalata, kalıp ve karkas kurulumundan sahadaki teslimata kadar her aşamada yüksek performans, güvenilirlik ve tutku barındıran entegre güvenlik teknolojileri geliştiriyoruz.</p><p>Uzman mühendislik ekibimiz, uluslararası standartlara tam uyumlu olarak şunları üretmektedir:</p><ul><li>İlk müdahale ve RIV tipi araçlar</li><li>Şehir içi ve endüstriyel yangın söndürme araçları</li><li>32 metreye kadar hidrolik merdivenli araçlar</li><li>Su ve köpük kuleleri</li><li>Temel yangın söndürme ekipman ve bileşenleri</li></ul><p>Üstün Ar-Ge gücümüz, gelişmiş üretim teknolojilerimiz, yüksek kaliteli malzeme seçimimiz ve doğru çözüm ortaklıklarımızla uluslararası pazarda kaliteden ve güvenlikten asla ödün vermeyen, rekabetçi ve akılcı çözümler sunuyoruz.</p>' ),
			'627b8cb' => array( 'editor' => '<p>Doğaya saygı ve geleceğe sorumluluk en büyük ilkemizdir. Şeffaflık, iş etiği ve profesyonel dürüstlük ilkelerimizden sapmadan, içinde yaşadığımız çevreye ve doğaya değer veren sürdürülebilir bir üretim ortamı sağlıyoruz. Faaliyet gösterdiğimiz her coğrafyada toplumsal ve hukuki değerlere saygı duyarak yangınla mücadele sektöründe yeni standartlar belirliyoruz.</p>' ),
		),
	);
	$rep = array();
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
		update_option( 'b1_r35_bak_' . $pid, (string) $cur, false );
		$n = 0;
		b1r35_walk( $data, $set, $n );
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
	update_option( 'b1_r35_report', implode( ' ', $rep ), false );
	update_option( 'b1_r35_done', time(), false );
	delete_transient( 'b1_r35_lock' );
}, 135 );
