<?php
/**
 * Ana sayfa: "Konya Psikolog" başlığı ve Konya psikolog bölümü.
 * H1 = "Konya Psikolog" + uzmanın adı; sayfanın kayıtlı başlığı (slogan) H1'in hemen altında aynen kalır.
 * Bölüm, Hakkında kısmından önce yer alır.
 */
if (! defined('ABSPATH')) {
	exit;
}

function mxp_anasayfa(): string
{
	ob_start();
	mxp_part('home');
	$html = (string) ob_get_clean();

	$h = untrailingslashit(home_url());
	$av = esc_url(MXP_URI . '/assets/img/ali-avatar.webp');

	/* Hero: üstteki ad satırı H1'in içine alınır, slogan H1'in altına iner. */
	$html = (string) preg_replace_callback(
		'#<p class="who">.*?</p>\s*<h1>(.*?)</h1>#s',
		static function (array $m) use ($av): string {
			return '<h1 class="h1-kp"><span class="h1-ana">Konya Psikolog</span><span class="h1-ayrac"> – </span>'
				. '<span class="who"><img class="who-av" src="' . $av . '" alt="" width="56" height="56"><b>Uzm. Klinik Psikolog Ali Akbulut</b></span></h1>'
				. "\n      " . '<p class="slogan">' . $m[1] . '</p>';
		},
		$html,
		1
	);

	$bolum = <<<HTML
<section class="kp" id="konya-psikolog">
  <div class="wrap kp-grid">
    <div class="kp-intro">
      <span class="eyebrow">Konya psikolog</span>
      <h2>Konya'da psikolog ararken nelere bakmalı?</h2>
      <p>Konya'da psikolog arayan pek çok kişi aynı sorularla başlıyor: Gerçekten bir uzmana ihtiyacım var mı, kime gitmeliyim, bu görüşmeler bana iyi gelir mi? Bu soruları kısaca cevaplamak istedim.</p>
      <p>2007'den bu yana Konya'da çocuklar, ergenler, yetişkinler ve çiftlerle çalışıyorum. Konya dışında yaşayanlarla online görüşüyorum.</p>
      <a class="more" href="{$h}/psikolog-secimi/">Psikolog seçimi üzerine yazının tamamı</a>
    </div>
    <div class="kp-list">
      <div class="kp-item">
        <h3>Ne zaman bir psikoloğa başvurmalı?</h3>
        <p>Haftalardır geçmeyen kaygı ya da mutsuzluk, uyku ve iştahta değişiklik, işte, okulda ya da evde sürekli zorlanmak bir uzmanla konuşmak için yeterli sebeplerdir. Çocuğunuzun davranışında, okulunda ya da duygularında fark ettiğiniz bir değişiklik de öyle. Günlük hayatınızı etkileyen bir zorluk varsa ilk görüşme size bir yol haritası çıkarır.</p>
      </div>
      <div class="kp-item">
        <h3>Doğru psikoloğu nasıl seçersiniz?</h3>
        <p>Uzmanın unvanını ve aldığı eğitimleri sorun. Sizin konunuzda ne kadar deneyimi olduğunu, hangi yöntemle çalışacağını ve görüşmelerin nasıl ilerleyeceğini ilk görüşmede açıkça konuşun. Kendinizi rahat ve güvende hissetmeniz de en az bunlar kadar önemlidir. Psikolog ile psikiyatrist arasındaki farkı <a href="{$h}/psikolog-mu-psikiyatrist-mi/">bu yazıda</a> anlattım.</p>
      </div>
      <div class="kp-item">
        <h3>Hangi konularda destek veriyorum?</h3>
        <ul class="kp-ul">
          <li><a href="{$h}/konya-cocuk-ergen-psikologu/">Konya çocuk psikoloğu</a><span>Okul, öfke, uyku, dikkat ve davranış sorunları</span></li>
          <li><a href="{$h}/konya-ergen-psikologu/">Konya ergen psikoloğu</a><span>Sınav kaygısı, ekran, içe kapanma, aileyle iletişim</span></li>
          <li><a href="{$h}/konya-cift-terapisi/">Konya çift terapisi</a><span>Tekrar eden kavgalar, güven sorunu, uzaklaşma</span></li>
          <li><a href="{$h}/depresyon-terapisi/">Konya depresyon terapisi</a><span>İsteksizlik, mutsuzluk, yorgunluk</span></li>
        </ul>
        <p>Bunların yanında <a href="{$h}/bireysel-terapi/">bireysel terapi</a>, <a href="{$h}/konya-aile-danismanligi/">aile danışmanlığı</a>, <a href="{$h}/konya-cinsel-terapi/">cinsel terapi</a> ve <a href="{$h}/online-terapi/">online terapi</a> de yapıyorum. İlk görüşmede ne yaşadığınızı dinliyor, size uygun yolu birlikte belirliyoruz.</p>
      </div>
    </div>
  </div>
</section>

HTML;
	$html = (string) preg_replace('#<section class="about"#', $bolum . '<section class="about"', $html, 1);

	$css = '<style>'
		. '.hero h1.h1-kp{display:flex;flex-direction:column-reverse}'
		. '.hero h1.h1-kp .who{font-family:var(--sans)}'
		. '.h1-ayrac{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}'
		. '.hero .slogan{margin-top:14px;max-width:620px;font-family:var(--serif);color:var(--ink);font-size:30px;line-height:38px}'
		. '.kp{padding:96px 0}'
		. '.kp-grid{display:grid;grid-template-columns:.9fr 1.1fr;gap:64px;align-items:start}'
		. '.kp-intro p{margin-top:18px}'
		. '.kp-intro .more{display:inline-block;margin-top:22px;border-bottom:1px solid;color:var(--ink);font-weight:600;font-size:16px}'
		. '.kp-list{display:grid;gap:0;border-top:1px solid var(--line)}'
		. '.kp-item{padding:26px 0;border-bottom:1px solid var(--line)}'
		. '.kp-item p{margin-top:10px}'
		. '.kp-item a{color:var(--ink);text-decoration:underline;text-underline-offset:3px}'
		. '@media (max-width:760px){.hero .slogan{font-size:22px;line-height:30px;margin-top:10px}.kp{padding:56px 0}.kp-grid{grid-template-columns:1fr;gap:28px}.kp-item{padding:20px 0}}'
		. '.kp-ul{list-style:none;margin:14px 0 0;padding:0}.kp-ul li{display:grid;grid-template-columns:230px 1fr;gap:20px;padding:9px 0}.kp-ul a{font-weight:600}@media (max-width:760px){.kp-ul li{grid-template-columns:1fr;gap:2px}}'
		. '.hero{padding-top:40px}.hero-photo img{object-position:50% 0}.about-grid{align-items:center}.about h2{margin-bottom:28px}@media (min-width:761px) and (max-width:1279px){.hero-photo{align-self:stretch;aspect-ratio:auto}}@media (max-width:760px){.hero{padding-top:28px}.about h2{margin-bottom:22px}}'
		. '</style>';
	$html = (string) preg_replace('#<main>#', '<main>' . $css, $html, 1);

	return $html;
}
