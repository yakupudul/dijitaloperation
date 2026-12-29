<?php
/* Template Name: Kariyer */
defined('ABSPATH') || exit;
$id = (int) get_queried_object_id();
get_header();
b1t_sayfa_acilisi($id);
$sosyal = array_map(function ($x) {
    return '<a href="'.esc_url($x[1]).'" target="_blank" rel="noopener">'.esc_html($x[0]).'</a>';
}, b1t_sosyal());
?>
<section class="bolum kariyer"><div class="sar kariyer-ic">
<div class="kariyer-sol gel">
<?php echo b1t_ust_yazi(b1t_v('a_ust', $id)); ?>
<h2 class="baslik-orta"><?php echo b1t_t(b1t_v('a_baslik', $id)); ?></h2>
<?php echo b1t_t(b1t_v('a_metin', $id)) !== '' ? '<p>'.b1t_t(b1t_v('a_metin', $id)).'</p>' : ''; ?>
<?php if (b1t_t(b1t_v('a_yer', $id)) !== '') { ?><p><b><?php echo b1t_t(b1t_v('a_yer', $id)); ?></b><br><?php echo implode('<br>', array_map('esc_html', array_filter([(string) b1t_f('adres1'), (string) b1t_f('adres2')]))); ?></p><?php } ?>
<?php if (b1t_t(b1t_v('a_ilet', $id)) !== '') { ?><p><b><?php echo b1t_t(b1t_v('a_ilet', $id)); ?></b><br><a href="<?php echo esc_url('mailto:'.b1t_f('eposta')); ?>"><?php echo esc_html((string) b1t_f('eposta')); ?></a></p><?php } ?>
<?php if ($sosyal && b1t_t(b1t_v('a_sosyal', $id)) !== '') { ?><p><b><?php echo b1t_t(b1t_v('a_sosyal', $id)); ?></b><br><?php echo implode(' · ', $sosyal); ?></p><?php } ?>
</div>
<div class="kariyer-kutu gel" style="--sira:1" id="basvuru">
<h2 class="baslik-orta"><?php echo b1t_t(b1t_v('f_baslik', $id)); ?></h2>
<?php echo b1t_t(b1t_v('f_metin', $id)) !== '' ? '<p class="kariyer-not">'.b1t_t(b1t_v('f_metin', $id)).'</p>' : ''; ?>
<?php if (b1t_t(b1t_v('f_ac', $id)) !== '') { ?><button type="button" class="dugme dugme-ana form-ac" aria-expanded="false" aria-controls="form-kariyer"><span><?php echo b1t_t(b1t_v('f_ac', $id)); ?></span><?php echo b1t_simge('ok', 18); ?></button><?php } ?>
<?php b1t_form('kariyer', $id); ?>
</div>
</div></section>
<?php
b1t_kurumsal_kartlari();
get_footer();
