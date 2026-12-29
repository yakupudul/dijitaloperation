<?php
/* Template Name: İletişim */
defined('ABSPATH') || exit;
$id = (int) get_queried_object_id();
$satirlar = [
    ['yer', 'a_adres', implode('<br>', array_map('esc_html', array_filter([(string) b1t_f('adres1'), (string) b1t_f('adres2')]))), (string) b1t_f('yol')],
    ['telefon', 'a_tel', esc_html((string) b1t_f('telefon')), (string) b1t_f('telefon') !== '' ? b1t_tel() : ''],
    ['posta', 'a_posta', esc_html((string) b1t_f('eposta')), (string) b1t_f('eposta') !== '' ? 'mailto:'.b1t_f('eposta') : ''],
];
$harita = trim((string) b1t_v('harita', $id));
get_header();
b1t_sayfa_acilisi($id, ['sinif' => 'acilis-alcak']);
?>
<section class="iletisim"><div class="sar iletisim-ic">
<div class="iletisim-kutu gel">
<?php echo b1t_ust_yazi(b1t_v('a_ust', $id)); ?>
<h2><?php echo b1t_t(b1t_v('a_baslik', $id)); ?></h2>
<ul>
<?php foreach ($satirlar as [$simge, $k, $deger, $u]) {
    if ($deger === '') {
        continue;
    }
    echo '<li><span class="iletisim-simge">'.b1t_simge($simge, 18).'</span><div>'.b1t_ust_yazi(b1t_v($k, $id)).($u !== '' ? '<a href="'.esc_url($u).'"'.b1t_hedef($u).'>'.$deger.'</a>' : '<span>'.$deger.'</span>').'</div></li>';
} ?>
</ul>
</div>
<div class="iletisim-form gel" style="--sira:1">
<?php echo b1t_ust_yazi(b1t_v('f_ust', $id)); ?>
<h2><?php echo b1t_t(b1t_v('f_baslik', $id)); ?></h2>
<?php b1t_form('iletisim', $id); ?>
</div>
</div></section>
<?php if ($harita !== '') { ?>
<div class="harita"><iframe src="<?php echo esc_url('https://maps.google.com/maps?q='.rawurlencode($harita).'&t=m&z='.(absint(b1t_v('harita_yakinlik', $id)) ?: 16).'&output=embed&iwloc=near&hl='.b1t_dil()); ?>" title="<?php echo esc_attr($harita); ?>" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade"></iframe></div>
<?php }
b1t_kurulus(['ust' => b1t_v('k_ust', $id), 'baslik' => b1t_v('k_baslik', $id), 'metin' => b1t_v('k_metin', $id)]);
get_footer();
