<?php
defined('ABSPATH') || exit;
$id = (int) get_queried_object_id();
get_header();
b1t_sayfa_acilisi($id, ['sinif' => 'acilis-orta-alcak', 'baslik' => $id ? (b1t_v('baslik', $id) ?: get_the_title($id)) : b1t_sec('News', 'Haberler')]);
?>
<section class="haberler"><div class="sar">
<?php if (have_posts()) { ?>
<div class="haber-sira"><?php $n = 0; while (have_posts()) { the_post(); echo b1t_haber_karti(get_post(), $n++ % 3); } ?></div>
<?php b1t_sayfalama(); } else { ?>
<p class="haber-yok"><?php echo b1t_t(b1t_o('h_yok')); ?></p>
<?php } ?>
</div></section>
<?php
b1t_kurumsal_kartlari();
b1t_kurulus();
get_footer();
