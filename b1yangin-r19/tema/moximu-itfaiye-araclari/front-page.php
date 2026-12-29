<?php
defined('ABSPATH') || exit;
if (get_option('show_on_front') !== 'page') {
    require __DIR__.'/home.php';

    return;
}
$id = (int) get_queried_object_id();
get_header();

b1t_acilis([
    'sinif' => 'acilis-ana', 'ust' => b1t_v('ust', $id), 'baslik' => b1t_v('baslik', $id) ?: get_the_title($id), 'metin' => b1t_v('metin', $id),
    'gorsel' => b1t_v('gorsel', $id), 'video' => b1t_v('video', $id),
    'dugmeler' => b1t_dugme(b1t_v('d1', $id), b1t_v('d1l', $id)).b1t_dugme(b1t_v('d2', $id), b1t_v('d2l', $id), 'acik'),
]);

$aileler = array_values(array_filter(b1t_vl('aileler', $id), function ($x) { return b1t_t($x['ad'] ?? '') !== ''; }));
if ($aileler) { ?>
<section class="bolum gruplar"><div class="sar">
<?php echo b1t_bolum_adi(b1t_v('a_etiket', $id)); ?>
<div class="gruplar-ic">
<div class="gruplar-sol">
<ul class="gruplar-liste">
<?php foreach ($aileler as $i => $x) { ?>
<li><a href="<?php echo esc_url(b1t_link($x['link'] ?? '')); ?>" data-grup="<?php echo (int) $i; ?>"<?php echo $i ? '' : ' class="secili"'; ?>><?php echo b1t_simge('ok', 18); ?><span><?php echo b1t_t($x['ad']); ?></span></a></li>
<?php } ?>
</ul>
<?php echo b1t_t(b1t_v('a_metin', $id)) !== '' ? '<p class="gruplar-metin">'.b1t_t(b1t_v('a_metin', $id)).'</p>' : ''; ?>
<?php echo b1t_dugme(b1t_v('a_d', $id), b1t_v('a_dl', $id), 'koyu'); ?>
</div>
<div class="gruplar-sag gel">
<?php foreach ($aileler as $i => $x) { ?>
<a class="grup<?php echo $i ? '' : ' secili'; ?>" href="<?php echo esc_url(b1t_link($x['link'] ?? '')); ?>">
<span class="grup-foto"><?php echo b1t_gorsel($x['gorsel'] ?? 0, '(max-width:1024px) 100vw, 767px', ['alt' => '']); ?></span>
<span class="grup-ic"><b class="grup-ad"><?php echo b1t_t($x['ad']); ?></b>
<?php if (b1t_t($x['sayi'] ?? '') !== '') { ?><span class="grup-sayi"><span data-say><?php echo b1t_t($x['sayi']); ?></span><?php echo b1t_t($x['birim'] ?? '') !== '' ? '<small>'.b1t_t($x['birim']).'</small>' : ''; ?></span><?php } ?>
<?php echo b1t_t($x['not'] ?? '') !== '' ? '<span class="grup-not">'.b1t_t($x['not']).'</span>' : ''; ?>
<?php echo b1t_t($x['metin'] ?? '') !== '' ? '<span class="grup-metin">'.b1t_t($x['metin']).'</span>' : ''; ?></span>
</a>
<?php } ?>
</div>
</div>
</div></section>
<?php }

$one = array_values(array_filter(b1t_vl('one', $id), function ($x) { return b1t_t($x['baslik'] ?? '') !== ''; }));
if ($one) { ?>
<section class="bolum one">
<div class="sar">
<?php echo b1t_bolum_adi(b1t_v('b_etiket', $id)); ?>
<div class="one-ust gel"><h2 class="baslik-buyuk"><?php echo b1t_t(b1t_v('b_baslik', $id)); ?></h2><?php echo b1t_t(b1t_v('b_kaydir', $id)) !== '' ? '<span class="one-kaydir">'.b1t_t(b1t_v('b_kaydir', $id)).b1t_simge('ok', 14).'</span>' : ''; ?></div>
</div>
<div class="one-serit" data-serit>
<div class="serit-yol" tabindex="0" role="group" aria-label="<?php echo esc_attr(wp_strip_all_tags(b1t_t(b1t_v('b_etiket', $id)))); ?>">
<?php foreach ($one as $x) {
    $g = absint($x['gorsel'] ?? 0); ?>
<article class="one-kart">
<div class="one-foto<?php echo b1t_beyaz_zemin($g) ? ' one-foto-beyaz' : ''; ?>"><?php echo b1t_gorsel($g, '(max-width:767px) 86vw, 980px'); ?></div>
<div class="one-ic">
<?php echo b1t_t($x['etiket'] ?? '') !== '' ? '<p class="one-etiket">'.b1t_t($x['etiket']).'</p>' : ''; ?>
<h3><?php echo b1t_t($x['baslik']); ?></h3>
<dl class="one-sayilar">
<?php for ($i = 1; $i <= 3; $i++) {
    if (b1t_t($x['s'.$i] ?? '') === '') {
        continue;
    }
    echo '<div><dt>'.b1t_t($x['n'.$i] ?? '').'</dt><dd><span data-say>'.b1t_t($x['s'.$i]).'</span>'.(b1t_t($x['b'.$i] ?? '') !== '' ? '<small>'.b1t_t($x['b'.$i]).'</small>' : '').'</dd></div>';
} ?>
</dl>
<?php echo b1t_dugme($x['dugme'] ?? '', $x['link'] ?? '', 'acik'); ?>
</div>
</article>
<?php } ?>
</div>
<button type="button" class="serit-ok serit-once" aria-label="<?php echo esc_attr(b1t_o('h_once')); ?>" disabled><?php echo b1t_simge('sol', 22); ?></button>
<button type="button" class="serit-ok serit-sonra" aria-label="<?php echo esc_attr(b1t_o('h_sonra')); ?>"><?php echo b1t_simge('sag', 22); ?></button>
</div>
</section>
<?php }

if ($g = b1t_gorsel(b1t_v('c_gorsel', $id), '100vw')) {
    echo '<div class="genis">'.$g.'</div>';
}
if (b1t_t(b1t_v('c_baslik', $id)) !== '') { ?>
<section class="bolum yapim"><div class="sar"><div class="yapim-ic gel">
<?php echo b1t_t(b1t_v('c_etiket', $id)) !== '' ? '<p class="bolum-adi"><span>'.b1t_t(b1t_v('c_etiket', $id)).'</span></p>' : ''; ?>
<h2 class="baslik-dev"><?php echo b1t_t(b1t_v('c_baslik', $id)); ?></h2>
<?php echo b1t_t(b1t_v('c_metin', $id)) !== '' ? '<p class="yapim-metin">'.b1t_t(b1t_v('c_metin', $id)).'</p>' : ''; ?>
<?php echo b1t_dugme(b1t_v('c_d', $id), b1t_v('c_dl', $id), 'acik'); ?>
</div></div></section>
<?php }

if (b1t_t(b1t_v('d_baslik', $id)) !== '') { ?>
<section class="bolum teklif"><div class="sar">
<?php echo b1t_bolum_adi(b1t_v('d_etiket', $id)); ?>
<div class="teklif-ic gel"><h2 class="baslik-teklif"><?php echo b1t_t(b1t_v('d_baslik', $id)); ?></h2>
<div class="teklif-sag"><?php echo b1t_t(b1t_v('d_metin', $id)) !== '' ? '<p>'.b1t_t(b1t_v('d_metin', $id)).'</p>' : ''; ?>
<div class="dugmeler"><?php echo b1t_dugme(b1t_v('d_d', $id), b1t_v('d_dl', $id)).(b1t_v('d_tel', $id) ? b1t_dugme(b1t_f('telefon'), '{telefon}', 'koyu') : ''); ?></div></div></div>
</div></section>
<?php }

get_footer();
