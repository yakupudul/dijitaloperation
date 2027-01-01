<?php
/**
 * Sayfa kalıpları dışında kalan kısa yazılar ve renkler: [anahtar => [alan adı, ilk değer, tür, yardım]].
 */
if (! defined('ABSPATH')) {
	exit;
}
return [
	'Ana sayfa' => [
		'h1_ana' => ['Ana sayfanın en büyük başlığı', 'Konya Psikolog', 'text', 'Google\'da sıralamayı en çok etkileyen başlık budur.'],
	],
	'Blog' => [
		'blog_ust' => ['Küçük üst yazı', 'Uzm. Klinik Psikolog Ali Akbulut yazıyor'],
		'blog_baslik' => ['Başlık', 'Blog'],
		'blog_giris' => ['Giriş metni', 'Çocuk, ergen, ilişki ve kaygı üzerine yazılar.', 'textarea'],
		'blog_yazar' => ['Yazıların üstündeki yazar adı', 'Uzm. Klinik Psikolog Ali Akbulut'],
		'blog_ilgili' => ['Yazının sonundaki bağlantının önündeki yazı', 'İlgili çalışma alanı'],
		'blog_diger' => ['Yazının altındaki başlık', 'Diğer yazılar'],
	],
	'Videolar' => [
		'vid_ust' => ['Küçük üst yazı', 'Uzm. Klinik Psikolog Ali Akbulut anlatıyor'],
		'vid_baslik' => ['Başlık', 'Videolar'],
		'vid_giris' => ['Giriş metni', 'Çocuk, ergen, ilişki, çift ve cinsel terapi üzerine kısa ve uzun videolar. Bir konu seçerek süzebilirsiniz.', 'textarea'],
		'vid_kisa' => ['Kısa videolar başlığı', 'Kısa videolar'],
		'vid_uzun' => ['Uzun videolar başlığı', 'Uzun videolar'],
		'vid_ilgili' => ['Video sayfasında ilgili sayfalar başlığı', 'Bu video ile ilgili'],
		'vid_diger' => ['Video sayfasında diğer videolar başlığı', 'Diğer videolar'],
	],
	'Düğmeler ve ortak başlıklar' => [
		'dug_wa' => ['Video sayfasında WhatsApp düğmesi', 'WhatsApp\'tan yazın'],
		'dug_ara' => ['Video sayfasında arama düğmesi', 'Hemen arayın'],
		'sss_baslik' => ['Sık sorulan sorular başlığı (iç sayfalar)', 'Sık sorulan sorular'],
	],
	'Çerez kutusu' => [
		'cz_metin' => ['Metin', 'Sitemizi geliştirmek için ziyaretlerin nasıl gezildiğini Microsoft Clarity ile ölçüyoruz. Sayfadaki yazılar ve girdiğiniz bilgiler kaydedilmez. Ölçüm yalnız izin verirseniz çalışır.', 'textarea'],
		'cz_link' => ['KVKK bağlantısının yazısı', 'KVKK aydınlatma metni'],
		'cz_ret' => ['Ret düğmesi', 'Reddet'],
		'cz_kabul' => ['Kabul düğmesi', 'Kabul ediyorum'],
	],
	'Sayfa bulunamadı ekranı' => [
		'yok_baslik' => ['Başlık', 'Sayfa bulunamadı'],
		'yok_metin' => ['Metin', 'Aradığınız sayfa taşınmış ya da kaldırılmış olabilir.'],
		'yok_dugme' => ['Düğme', 'Ana sayfaya dönün'],
	],
	'Renkler' => [
		'renk_ana' => ['Ana renk (üst alan, koyu bölümler, düğmeler)', '#0a1c3a', 'renk'],
		'renk_ana2' => ['Ana rengin üzerine gelince görünen tonu', '#132a52', 'renk'],
		'renk_baslik' => ['Başlık rengi', '#14213a', 'renk'],
		'renk_metin' => ['Metin rengi', '#3d4656', 'renk'],
		'renk_wa' => ['WhatsApp düğmesi', '#128c4a', 'renk'],
	],
];
