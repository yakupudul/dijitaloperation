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

	/* Hero: üstteki ad satırı H1'in içine alınır, slogan H1'in altına iner. */
	$html = (string) preg_replace_callback(
		'#(?:<p class="who">(.*?)</p>\s*)?<h1>(.*?)</h1>#s',
		static function (array $m): string {
			return '<h1 class="h1-kp"><span class="h1-ana">' . esc_html(mxp_yazi('h1_ana')) . '</span>'
				. (trim($m[1]) !== '' ? '<span class="h1-ayrac"> – </span><span class="who">' . $m[1] . '</span>' : '') . '</h1>'
				. "\n      " . '<p class="slogan">' . $m[2] . '</p>';
		},
		$html,
		1
	);

	ob_start();
	mxp_part('home-konya');
	$html = str_replace('{{KONYA}}', (string) ob_get_clean(), $html);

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
