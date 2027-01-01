<?php
/* Merkezde çalışan diğer uzmanların sayfaları ve yapılandırılmış veride ortak adres bilgisi. */
if (! defined('ABSPATH')) {
	exit;
}

const MXP_POSTA_KODU = '42250';

function mxp_uzman_sayfalari(array $pages): array
{
	$kisi = '{"@type":"Person","@id":"{{H}}/#nurcan-dere-altun","name":"Nurcan Dere Altun","jobTitle":"Klinik Psikolog","url":"{{H}}/nurcan-dere-altun/","image":"{{H}}/wp-content/uploads/2027/01/nurcan-dere-altun.webp","sameAs":["https://www.instagram.com/psikolognurcandere/"],"alumniOf":{"@type":"CollegeOrUniversity","name":"İstanbul Arel Üniversitesi"},"worksFor":{"@id":"{{H}}/#isletme"}}';
	$ortak = substr($pages['uzmanlarimiz']['schema'], 0, -2);

	$pages['uzmanlarimiz']['schema'] = $ortak . ',' . $kisi . ']}';
	$pages['nurcan-dere-altun'] = [
		'part' => 'nurcan-dere-altun',
		'image' => 'hero.webp',
		'h1' => 'Nurcan Dere Altun',
		'lead' => 'Konya\'da çocuk, ergen, yetişkin ve çiftlerle yüz yüze, şehir dışında yaşayanlarla online çalışan klinik psikolog.',
		'wa' => 'Merhaba, Klinik Psikolog Nurcan Dere Altun ile görüşme hakkında bilgi almak istiyorum.',
		'faq' => [],
		'schema' => $ortak . ',' . $kisi . ',{"@type":"ProfilePage","url":"{{H}}/nurcan-dere-altun/","mainEntity":{"@id":"{{H}}/#nurcan-dere-altun"}}]}',
	];
	foreach ($pages as $k => $p) {
		$pages[$k]['schema'] = str_replace('"addressCountry":', '"postalCode":"' . MXP_POSTA_KODU . '","addressCountry":', $p['schema']);
	}
	return $pages;
}
