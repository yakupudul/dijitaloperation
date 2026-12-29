<?php
/* Template Name: KVKK belgeleri */
defined('ABSPATH') || exit;
$id = (int) get_queried_object_id();
get_header();
b1t_sayfa_acilisi($id, ['sinif' => 'acilis-kisa']);
?>
<section class="belgeler"><div class="sar"><ul>
<?php $n = 0;
foreach (b1t_vl('belgeler', $id) as $x) {
    $u = (string) wp_get_attachment_url(absint($x['dosya'] ?? 0));
    if ($u !== '' && b1t_t($x['ad'] ?? '') !== '') {
        echo '<li class="gel" style="--sira:'.($n++ % 2).'"><a href="'.esc_url($u).'" target="_blank" rel="noopener">'.b1t_simge('belge', 22).'<span>'.b1t_t($x['ad']).'</span></a></li>';
    }
} ?>
</ul></div></section>
<?php get_footer();
