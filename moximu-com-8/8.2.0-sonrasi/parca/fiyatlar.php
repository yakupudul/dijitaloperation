<?php
defined('ABSPATH') || exit;

$id = (int) get_queried_object_id();
$H = mx_veri('hizmet');
$P = mx_fiyatlar();
$gruplar = ['paket' => 'Paketler', 'aylik' => 'Aylık hizmetler', 'site' => 'Web sitesi', 'denetim' => 'Denetim'];
$gorsel = ['seo' => 'f-telefon', 'gbp' => 'f-harita', 'ads' => 'f-danisma', 'meta' => 'f-banko', 'seodil' => 'b-dis', 'p1' => 'b-kadin', 'p2' => 'f-iki', 'p3' => 'b-tur', 'web' => 'f-masa', 'dil' => 'b-psi', 'on' => 'f-portre', 'mev' => 'b-derma', 'dd' => 'f-rontgen', 'cok' => 'f-hekim'];
$sonuc = ['seo' => ['panorama', 0], 'gbp' => ['opc', 0], 'ads' => ['demiderm', 2], 'web' => ['panorama', 2]];
$say = array_count_values(array_column($H, 'g'));
$tur = [['', 'Tüm hizmetler', count(array_filter($H, static fn (array $h): bool => isset($gruplar[$h['g']])))]];
foreach ($gruplar as $k => $ad) {
    $tur[] = [$k, $ad, $say[$k] ?? 0];
}
$brans = [['', 'Tüm branşlar']];
$oneri = [];
foreach (mx_veri('brans') as $k => $x) {
    $brans[] = [$k, $x['a']];
    $oneri[$k] = [$x['a'], explode(',', $x['oneri'])];
}
?>
<div class="fb" data-fiyat="<?php echo esc_attr((string) wp_json_encode($oneri, JSON_UNESCAPED_UNICODE)); ?>"><div class="w"><span class="fbd"><?php echo mx_acilir('Tüm hizmetler', 'f-tur', $tur).mx_acilir('Tüm branşlar', 'f-br', $brans); ?></span><?php if (mx_kampanya()) { ?><button class="tg" type="button" data-alti aria-pressed="false"><span class="sw"></span>6 aylık plan, pakete web sitesi hediye</button><?php } ?></div></div>
<div class="g"><div class="w"><?php echo mx_yol_satiri(mx_sayfa_yolu($id)); ?><div class="dg"><div class="pa"><h1 id="hh" data-h1="<?php echo esc_attr($bas = (string) get_post_meta($id, '_mx_h1', true) ?: 'Klinik SEO, harita, reklam ve web sitesi fiyatları'); ?>"><?php echo esc_html($bas); ?></h1><p>Fiyatlara KDV dahil değildir. Aylık çalışmada taahhüt yoktur. 6 aylık planda dönem başında tek fatura kesilir, taksit seçenekleri vardır.</p><div class="lst" id="hl"><h2 class="gr2" data-oneri hidden></h2><?php
foreach ($gruplar as $g => $ad) {
    echo '<h2 class="gr2" data-grup="'.$g.'">'.$ad.'</h2>';
    foreach ($H as $k => $h) {
        if ($h['g'] !== $g) {
            continue;
        }
        $f = mx_fiyat_satir($k);
        $url = mx_u($k);
        $kendi = in_array($k, ['p1'], true);
        $dis = str_starts_with($url, MX_HESAP) ? ' '.MX_DIS : '';
        $w = isset($sonuc[$k]) ? mx_veri('calisma')[$sonuc[$k][0]] : null;
        $ilk = $k === 'p1';
        echo '<div class="rw f'.($ilk ? ' one' : '').'" id="fiyat-'.$k.'" data-hz="'.$k.'" data-g="'.$g.'">'.($kendi ? '<span class="ph">' : '<a class="ph" href="'.esc_url($url).'"'.$dis.' tabindex="-1">').mx_img($gorsel[$k] ?? 'f-danisma').($kendi ? '</span>' : '</a>')
            .'<div>'.($kendi ? '<span class="nm">'.esc_html($h['a']).'</span>' : '<a class="nm" href="'.esc_url($url).'"'.$dis.'>'.esc_html($h['a']).'</a>').'<p>'.esc_html($h['m']).'</p>'
            .($ilk ? '<ul class="tks"><li>'.mx_ic('ok').'Tedavi ve ilçe sayfaları, haftalık yazı</li><li>'.mx_ic('ok').'Harita kaydı bakımı, haftalık gönderi ve yorum yanıtları</li><li>'.mx_ic('ok').'ChatGPT, Gemini ve Google yapay zekâ görünürlüğü</li></ul>' : '')
            .($w ? '<div class="dt"><span>'.esc_html($w['a']).', <b>'.esc_html($w['so'][$sonuc[$k][1]][0]).'</b> '.esc_html($w['so'][$sonuc[$k][1]][1]).'</span><a href="'.esc_url(mx_hikaye_url($sonuc[$k][0])).'">Hikâyeyi açın</a></div>' : '')
            .'</div><div class="ac"><div class="fi" data-fi="'.$k.'">'.($ilk && $P['paket_liste'] > $P['paket'] ? '<s>'.mx_tl($P['paket_liste']).'</s>' : '').$f['f'].'<small>'.$f['b'].'</small></div>'.mx_ekle($k).($kendi ? '' : '<a class="b k o" href="'.esc_url($url).'"'.$dis.'>Sayfasını açın</a>').'</div></div>';
    }
}
?></div></div><div class="as"><?php echo mx_secim_kutu(); ?></div></div><?php
$govde = mx_govde($id);
echo $govde !== '' ? '<div class="ana8 tekk">'.$govde.'</div>' : '';
?></div></div>
<?php
echo mx_kurucu();
