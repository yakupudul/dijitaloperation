<?php defined('ABSPATH') || exit; ?>
</main>
<footer class="ft"><div class="w"><div class="f5" id="f5"><?php
$mx_liste = static function (string $ad, array $L): void {
    echo '<div><p class="fbs">'.esc_html($ad).'</p>';
    foreach ($L as [$yazi, $url]) {
        $dis = ! str_starts_with($url, home_url());
        echo '<a href="'.esc_url($url).'"'.($dis ? ' '.MX_DIS : '').'>'.esc_html($yazi).'</a>';
    }
    echo '</div>';
};
$mx_s = mx_veri('sayfa');
$mx_liste('Hizmetler', [['Sağlık reklam ajansı', home_url('/saglik-reklam-ajansi/')], ['Klinik SEO', mx_u('seo')], ['Yapay zekâ görünürlüğü (GEO)', mx_u('geo')], ['Google Harita kaydı', mx_u('gbp')], ['Google Ads', mx_u('ads')], ['Instagram ve Facebook reklamı', mx_u('meta')], ['Klinik web sitesi', mx_u('web')], ['Fiyatlar', mx_u('fiyatlar')], ['Mevzuat taraması', mx_u('mev')], ['Ücretsiz ön değerlendirme', mx_u('on')]]);
$mx_liste('Branşlar', array_map(static fn (string $k): array => [mx_veri('brans')[$k]['a'], mx_u($k)], array_keys(mx_veri('brans'))));
$mx_liste('En çok aranan sayfalar', array_map(static fn (string $k): array => [$mx_s[$k]['a'], mx_u($k)], ['dis/seo', 'dis/web', 'dis/reklam', 'doktor/web', 'doktor/seo', 'psi/seo', 'diyet/seo', 'sac/reklam', 'tur/seo']));
$mx_liste('Şehirler', [...array_map(static fn (string $s): array => [mx_iller()[$s]['a'], mx_il_url($s)], [...MX_BUYUK_IL, 'konya', 'gaziantep']), ['81 ilin tamamı', mx_u('sehirler')]]);
$mx_liste('Moximu', [['Başarı hikâyeleri', mx_u('calismalar')], ['Rehber', mx_u('rehber')], ['Araçlar', mx_u('araclar')], ['Reklam Kurulu kararları', mx_u('kararlar')], ['Hakkımızda', mx_u('hakkimizda')], ['İletişim', mx_u('iletisim')], ['Bütün sayfalar', home_url('/site-haritasi/')], ['Giriş yapın', mx_hesap_url('/hesabim/')], ['WhatsApp’tan yazın', mx_wa()]]);
?></div><div class="al"><img src="<?php echo esc_url(MX_URI); ?>/assets/img/moximu-wordmark.webp" width="474" height="96" alt="Moximu" loading="lazy"><p><?php
foreach (['kvkk-aydinlatma-metni' => 'KVKK aydınlatma metni', 'gizlilik-politikasi' => 'Gizlilik', 'cerez-politikasi' => 'Çerezler'] as $mx_yol => $mx_ad) {
    $mx_p = get_page_by_path($mx_yol);
    echo $mx_p && $mx_p->post_status === 'publish' ? '<a href="'.esc_url(get_permalink($mx_p)).'">'.esc_html($mx_ad).'</a>' : '';
}
?><button type="button" data-cerez>Çerez tercihleri</button></p><p>Harita verisi OpenStreetMap katkıcılarına aittir.</p><p>© <?php echo esc_html(wp_date('Y')); ?> Moximu, Manisa</p></div></div></footer>
<nav class="ab" id="ab" aria-label="Alt menü"><a href="<?php echo esc_url(mx_u('seo')); ?>"<?php echo mx_acik('seo') ?: (mx_acik('geo') ? ' class="cur"' : ''); ?>><?php echo mx_ic('ara'); ?>SEO ve GEO</a><a href="<?php echo esc_url(mx_u('gbp')); ?>"<?php echo mx_acik('gbp'); ?>><?php echo mx_ic('igne'); ?>Harita</a><a class="wa" href="<?php echo esc_url(mx_wa()); ?>" <?php echo MX_DIS; ?>><i><?php echo mx_ic('wa'); ?></i>WhatsApp</a><a href="<?php echo esc_url(mx_u('ads')); ?>"<?php echo mx_acik('ads'); ?>><?php echo mx_ic('megafon'); ?>Reklam</a><a href="<?php echo esc_url(mx_u('web')); ?>"<?php echo mx_acik('web'); ?>><?php echo mx_ic('ekran'); ?>Web sitesi</a></nav>
<div class="tray" id="tray"></div><div class="toast" id="toast" role="status"></div>
<dialog id="pal" aria-label="Sitede arama"></dialog>
<dialog id="mob" aria-label="Menü"><div><div class="x"><button data-kapat aria-label="Kapat"><?php echo mx_ic('x'); ?></button></div><div id="mbl"><?php get_template_part('parca/menu-telefon'); ?></div></div></dialog>
<?php wp_footer(); ?>
</body>
</html>
