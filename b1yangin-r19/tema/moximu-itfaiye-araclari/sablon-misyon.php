<?php
/* Template Name: Misyon ve Vizyon */
defined('ABSPATH') || exit;
$id = (int) get_queried_object_id();
get_header();
b1t_sayfa_acilisi($id);
foreach ([['a', 'b', ''], ['c', 'd', ' ikili-ters']] as [$s, $i, $sinif]) {
    if (b1t_t(b1t_v($s.'_baslik', $id)) !== '') { ?>
<section class="bolum cumle"><div class="sar"><div class="cumle-ic gel"><?php echo b1t_ust_yazi(b1t_v($s.'_ust', $id)) ?: '<span></span>'; ?><h2><?php echo b1t_t(b1t_v($s.'_baslik', $id)); ?></h2></div></div></section>
<?php }
    $g = b1t_gorsel(b1t_v($i.'_gorsel', $id), '(max-width:1024px) 100vw, 730px');
    if ($g !== '' || b1t_t(b1t_v($i.'_baslik', $id)) !== '') { ?>
<section class="bolum ikili<?php echo $sinif; ?>"><div class="sar ikili-ic">
<?php echo $g !== '' ? '<div class="ikili-foto gel">'.$g.'</div>' : ''; ?>
<div class="ikili-metin gel" style="--sira:1"><?php echo b1t_ust_yazi(b1t_v($i.'_ust', $id)); ?><h2 class="baslik-orta"><?php echo b1t_t(b1t_v($i.'_baslik', $id)); ?></h2><p><?php echo b1t_t(b1t_v($i.'_metin', $id)); ?></p></div>
</div></section>
<?php }
}
b1t_kurumsal_kartlari((string) b1t_v('k_baslik', $id));
b1t_kurulus();
get_footer();
