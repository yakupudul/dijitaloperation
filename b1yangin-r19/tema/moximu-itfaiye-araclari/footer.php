<?php
defined('ABSPATH') || exit;
$b1t_sosyal = b1t_sosyal();
$b1t_adres = array_filter([(string) b1t_f('adres1'), (string) b1t_f('adres2')]);
?>
</main>
<footer class="alt">
<div class="alt-ic">
<div class="alt-ust">
<div class="alt-soz"><span class="acilis-cizgi" aria-hidden="true"></span><?php echo b1t_t(b1t_o('soz')) !== '' ? '<p>'.b1t_t(b1t_o('soz')).'</p>' : ''; ?></div>
<div class="alt-sutunlar">
<?php foreach (['u', 'k'] as $b1t_s) { ?>
<nav class="alt-sutun" aria-label="<?php echo esc_attr((string) b1t_o($b1t_s.'_baslik')); ?>"><h2><?php echo b1t_t(b1t_o($b1t_s.'_baslik')); ?></h2><ul>
<?php foreach (b1t_ol($b1t_s.'_liste') as $b1t_x) {
    $b1t_u = b1t_link($b1t_x['link'] ?? '');
    if ($b1t_u !== '' && b1t_t($b1t_x['yazi'] ?? '') !== '') {
        echo '<li><a href="'.esc_url($b1t_u).'"'.b1t_hedef($b1t_u).'>'.b1t_t($b1t_x['yazi']).'</a></li>';
    }
} ?>
</ul></nav>
<?php } ?>
<div class="alt-sutun"><h2><?php echo b1t_t(b1t_o('i_baslik')); ?></h2><ul>
<?php if ($b1t_adres) { ?>
<li><?php echo ($b1t_yol = (string) b1t_f('yol')) !== '' ? '<a href="'.esc_url($b1t_yol).'" target="_blank" rel="noopener">'.esc_html(implode(', ', $b1t_adres)).'</a>' : '<span>'.esc_html(implode(', ', $b1t_adres)).'</span>'; ?></li>
<?php } if ((string) b1t_f('telefon') !== '') { ?>
<li><a href="<?php echo esc_url(b1t_tel()); ?>"><?php echo esc_html((string) b1t_f('telefon')); ?></a></li>
<?php } if ((string) b1t_f('eposta') !== '') { ?>
<li><a href="<?php echo esc_url('mailto:'.b1t_f('eposta')); ?>"><?php echo esc_html((string) b1t_f('eposta')); ?></a></li>
<?php } ?>
</ul>
<?php if ($b1t_sosyal) { ?>
<div class="sosyal"><?php foreach ($b1t_sosyal as $b1t_k => [$b1t_ad, $b1t_u]) {
    echo '<a class="sosyal-'.esc_attr($b1t_k).'" href="'.esc_url($b1t_u).'" target="_blank" rel="noopener" aria-label="'.esc_attr($b1t_ad).'">'.b1t_simge($b1t_k, 20).'</a>';
} ?></div>
<?php } ?>
</div>
</div>
</div>
<?php echo b1t_t(b1t_o('dev')) !== '' ? '<div class="alt-dev" aria-hidden="true">'.b1t_t(b1t_o('dev')).'</div>' : ''; ?>
<div class="alt-son"><p><?php echo b1t_t(b1t_o('hak')); ?></p><?php
$b1t_u = b1t_link(b1t_o('hakll'));
echo $b1t_u !== '' && b1t_t(b1t_o('hakl')) !== '' ? '<a href="'.esc_url($b1t_u).'">'.b1t_t(b1t_o('hakl')).'</a>' : '';
?></div>
</div>
</footer>
<div class="halka" aria-hidden="true"></div>
<?php wp_footer(); ?>
</body>
</html>
