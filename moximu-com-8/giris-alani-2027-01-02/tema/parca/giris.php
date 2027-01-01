<?php
defined('ABSPATH') || exit;

/* Ana sayfanın giriş alanı: daire, başlık, tek cümle, WhatsApp düğmesi ve akan logolar. $h1 ile $giris front-page.php'den gelir. */
$satir = static fn (string $x): string => '<span class="st"><span>'.esc_html($x).'</span></span>';

// Başlık bilgisayarda üç, telefonda dört satırdır. Metin panelden değişirse satırları tarayıcı böler.
$baslik = preg_match('~^(Klinikler için )(SEO, GEO )(ve reklam )(danışmanlığı)$~u', $h1, $m)
    ? $satir($m[1]).'<span class="sat">'.$satir($m[2]).$satir($m[3]).'</span>'.$satir($m[4])
    : '<span class="st duz"><span>'.esc_html($h1).'</span></span>';

// İlk ekranda görünen logolar hemen, kalanı sayfa açılınca yüklenir. İkinci sıra akışı tamamlar.
$logo = array_column(mx_veri('logo'), null, 'f');
$sira = $bos = '';
$n = 0;
foreach (mx_veri('eser')['LOG'] as $f) {
    if ($l = $logo['logo-'.$f] ?? null) {
        $g = '<img src="'.esc_url(MX_URI.'/assets/img/'.$l['f']).'" width="'.(int) $l['w'].'" height="'.(int) $l['h'].'" alt="';
        $sira .= $g.esc_attr($l['a']).'" '.(++$n < 9 ? 'fetchpriority="low"' : 'loading="lazy"').'>';
        $bos .= $g.'" loading="lazy">';
    }
}
?>
<section class="mxg" aria-labelledby="mxg-b"><div class="mxg-z" aria-hidden="true"><i class="mxg-i"></i><canvas class="mxg-c"></canvas></div>
<h1 id="mxg-b"><?php echo $baslik; ?></h1>
<div class="mxg-s"><p><?php echo esc_html($giris); ?></p><div class="mxg-d"><a class="mxg-wa" href="<?php echo esc_url(mx_wa(['seo', 'gbp'])); ?>" <?php echo MX_DIS; ?>><img src="<?php echo esc_url(MX_URI); ?>/assets/img/yakup-yuz.webp" width="192" height="192" alt="Yakup Udül" loading="eager"><span><?php echo mx_ic('wa'); ?>WhatsApp’tan başlayın</span></a><a class="mxg-a" href="#hizmetler">Hizmetler<?php echo mx_ic('asa'); ?></a></div></div>
<div class="mxg-l" role="group" aria-label="Birlikte çalıştığımız klinikler"><div class="mxg-k"><div><?php echo $sira; ?></div><div aria-hidden="true"><?php echo $bos; ?></div></div></div></section>
