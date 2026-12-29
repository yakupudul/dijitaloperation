<?php
/* Template Name: Hakkımızda */
defined('ABSPATH') || exit;
$id = (int) get_queried_object_id();
get_header();
b1t_sayfa_acilisi($id);
if (b1t_t(b1t_v('a_baslik', $id)) !== '' || trim((string) b1t_v('a_metin', $id)) !== '') { ?>
<section class="bolum biz"><div class="sar biz-ic">
<div class="gel"><?php echo b1t_ust_yazi(b1t_v('a_ust', $id)); ?><h2 class="baslik-orta"><?php echo b1t_t(b1t_v('a_baslik', $id)); ?></h2></div>
<div class="biz-metin metin gel" style="--sira:1"><?php echo b1t_zengin(b1t_v('a_metin', $id)); ?></div>
</div></section>
<?php }
$logolar = array_filter(b1t_vl('logolar', $id), function ($x) { return ! empty($x['gorsel']); });
if ($logolar) { ?>
<section class="bolum referans"><div class="sar referans-ic">
<div class="gel"><?php echo b1t_ust_yazi(b1t_v('r_ust', $id)); ?><h2 class="baslik-orta"><?php echo b1t_t(b1t_v('r_baslik', $id)); ?></h2></div>
<ul class="logolar gel" style="--sira:1">
<?php foreach ($logolar as $x) {
    $g = b1t_gorsel($x['gorsel'], '180px');
    $u = b1t_link($x['link'] ?? '');
    echo '<li>'.($u !== '' ? '<a href="'.esc_url($u).'"'.b1t_hedef($u).'>'.$g.'</a>' : $g).'</li>';
} ?>
</ul>
</div></section>
<?php }
if (b1t_t(b1t_v('c_baslik', $id)) !== '') { ?>
<section class="bolum cevre"><div class="sar gel"><?php echo b1t_ust_yazi(b1t_v('c_ust', $id)); ?><h2 class="baslik-orta"><?php echo b1t_t(b1t_v('c_baslik', $id)); ?></h2><p><?php echo b1t_t(b1t_v('c_metin', $id)); ?></p></div></section>
<?php }
b1t_kurumsal_kartlari();
get_footer();
