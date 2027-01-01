<?php
defined('ABSPATH') || exit;

// Giriş alanının küçük stil ve betik dosyası yalnız bu sayfada yüklenir.
add_action('wp_enqueue_scripts', static function (): void {
    wp_enqueue_style('moximu-giris', MX_URI.'/assets/giris.css', ['moximu'], mx_dosya('giris.css'));
    wp_enqueue_script('moximu-giris', MX_URI.'/assets/giris.js', [], mx_dosya('giris.js'), ['in_footer' => false, 'strategy' => 'defer']);
}, 101);

get_header();
$GLOBALS['mx_yol'] = [];
$giris = (string) get_post_meta((int) get_option('page_on_front'), '_mx_giris', true) ?: 'Kliniğinizin Google, harita ve yapay zekâ görünürlüğünü yönetiyor, hastaların sizi bulmasını ve size yazmasını sağlıyoruz.';
$h1 = (string) get_post_meta((int) get_option('page_on_front'), '_mx_h1', true) ?: 'Klinikler için SEO, GEO ve reklam danışmanlığı';
?>
<?php require MX_DIR.'/parca/giris.php'; ?>
<div class="w"><div class="sec s1" id="hizmetler"><div class="hh"><div><h2>Kliniğiniz arama motorlarında ve yapay zekâda görünsün</h2><p>SEO, harita, reklam ve web sitesi tek planda yürür. Hizmetleri ayrı ayrı ya da birlikte alabilirsiniz.</p></div><a class="b o" href="<?php echo esc_url(mx_u('fiyatlar')); ?>">Fiyatlar</a></div><div class="kt6"><?php
$kart = [
    ['seo', 't0', 'k-arama', '<span class="pq">'.mx_ic('ara').'implant kadıköy</span><span class="ps"><b>Kliniğiniz</b>İmplant tedavisi, Kadıköy</span>', 'Klinik SEO', 'Tedavi ve ilçe yazan hasta, arama sonuçlarında kliniğinizi görür.'],
    ['geo', 't5', 'k-geo', '<span class="pq">'.mx_ic('yz').'implant için kime gideyim?</span><span class="ps y2"><b>Yapay zekâ yanıtı</b>“Kadıköy’de Kliniğiniz implant uyguluyor.”</span>', 'GEO, yapay zekâ görünürlüğü', 'ChatGPT, Gemini ve Google yapay zekâsı yanıtında kliniğinizden söz eder.'],
    ['gbp', 't2', 'k-harita', '<span class="pq">'.mx_ic('igne').'yakınımdaki diş kliniği</span><span class="ph1"><b>Kliniğiniz</b>Diş kliniği<i>'.mx_ic('yol').'Yol tarifi</i></span>', 'Google Harita kaydı', 'Yakınındaki kliniği arayan hasta sizi haritada bulur, arar, yol tarifi alır.'],
    ['ads', 't3', 'k-reklam', '<span class="pq">'.mx_ic('ara').'dental clinic istanbul</span><span class="ps"><i>Sponsored</i><b>Your Clinic</b>Dental care in İstanbul</span>', 'Google Ads', 'Yurt dışından tedavi arayan hasta, kendi dilinde yaptığı aramada kliniğinizi görür.'],
    ['meta', 'dolu', 'k-meta', '', 'Instagram ve Facebook reklamı', 'Yurt dışındaki hasta, akışında gezinirken kliniğinizle tanışır.'],
    ['web', 't4k', 'k-web', '', 'Klinik web sitesi', 'Tedaviyi, hekimi ve yolu gösterir, hastayı tek dokunuşla WhatsApp’a getirir.'],
];
foreach ($kart as [$k, $ton, $img, $ic, $ad, $m]) {
    echo '<a href="'.esc_url(mx_u($k)).'" class="k-'.$k.'"><span class="p '.$ton.'">'.mx_img($img, '', 760, 560).$ic.'</span><span class="c"><b>'.esc_html($ad).'</b><small>'.esc_html($m).'</small></span></a>';
}
?></div></div></div>
<div class="bsr"><div class="w"><h2>Başarı hikâyelerimiz</h2><p>Veriler kliniklerin Search Console, İşletme Profili ve reklam hesaplarından alınmıştır.</p><div class="hks"><?php
foreach (array_keys(mx_veri('calisma')) as $k) {
    echo mx_hikaye($k);
}
?></div></div></div>
<div class="w"><div class="sec"><div class="hh"><div><h2>Kliniklerin yorumları</h2><p>Müşterilerimiz Google’da yazdı. Google puanımız <?php echo esc_html(mx_veri('yorum')['puan']); ?>.</p></div><a class="b o kal" href="<?php echo esc_url(home_url('/yorumlar/')); ?>">Bütün yorumlar</a></div><?php echo mx_yorumlar('klinik', 3); ?></div></div>
<div class="w"><?php echo mx_partner('div'); ?></div>
<div class="w"><div class="sec"><div class="hh"><div><h2>Branşınızda hasta ne arıyor?</h2><p>Branşınızı seçin, hastaların yaptığı aramaları ve önerdiğimiz hizmetleri inceleyin.</p></div></div><div class="ci"><?php
$pan = '';
foreach (mx_veri('brans') as $k => $b) {
    echo '<button data-br="'.esc_attr($k).'" aria-expanded="false">'.mx_img('d-'.$k, '', 240, 240).'<span>'.esc_html($b['a']).'</span></button>';
    $pan .= mx_brans_panel($k);
}
?></div><div class="cix"><div><?php echo $pan; ?></div></div></div>
<div class="sec"><div class="hh"><div><h2>Nasıl başlıyoruz?</h2><p>İlk mesajdan ilk sonuçlara dört adım.</p></div></div><?php get_template_part('parca/adimlar'); ?></div>
<div class="sec s5"><div id="sorular"><h2>Sık sorulan sorular</h2><?php echo mx_sorular(mx_veri('sss'), 1); ?></div><div class="yn"><h2>Rehberden</h2><?php
foreach (mx_yazilar(['adet' => 3]) as $i => $y) {
    echo '<a href="'.esc_url($y['u']).'">'.mx_img(mx_yazi_gorsel($y, $i), '', 900, 600).'<span><b>'.esc_html($y['t']).'</b><small>'.esc_html(mx_veri('konu')[$y['c']]['a'] ?? 'Rehber').'</small></span></a>';
}
?><a class="ln" href="<?php echo esc_url(mx_u('rehber')); ?>">Bütün yazılar</a></div></div></div>
<?php
echo mx_kurucu();
get_footer();
