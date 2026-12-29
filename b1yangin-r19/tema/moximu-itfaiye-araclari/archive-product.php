<?php
defined('ABSPATH') || exit;
get_header();
b1t_acilis([
    'sinif' => 'acilis-orta-alcak', 'ust' => b1t_o('pu_ust'), 'baslik' => b1t_o('pu_baslik'), 'metin' => b1t_o('pu_metin'), 'gorsel' => b1t_o('pu_gorsel'),
    'dugmeler' => b1t_dugme(b1t_o('pu_katalog'), '{katalog}', 'acik'),
]);
$h = '';
foreach (b1t_ol('pu_kartlar') as $n => $k) {
    $h .= b1t_kart((array) $k, $n % 3, 'h2', 'kart-urun');
}
if ($h !== '') {
    echo '<section class="urunler"><div class="sar"><div class="kart-sira">'.$h.'</div></div></section>';
}
b1t_kurulus();
get_footer();
