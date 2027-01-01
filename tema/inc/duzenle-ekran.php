<?php
/**
 * Site düzenle ekranları: sayfa listesi, sayfa düzenleme, ortak parçalar, ortak yazılar ve renkler.
 */
if (! defined('ABSPATH')) {
	exit;
}

const MXP_BAG = [
	'{{WA}}' => 'WhatsApp',
	'{{TELL}}' => 'Telefon',
	'{{MAPS}}' => 'Yol tarifi',
	'{{IG}}' => 'Instagram',
	'{{IG2}}' => 'Instagram (video hesabı)',
	'{{YT}}' => 'YouTube',
	'{{TT}}' => 'TikTok',
	'mailto:{{MAIL}}' => 'E-posta',
];

add_action('admin_menu', function () {
	add_menu_page('Site düzenle', 'Site düzenle', 'edit_pages', 'mxp-duzenle', 'mxp_dz_ekran', 'dashicons-edit-large', 2);
	add_submenu_page('mxp-duzenle', 'Site düzenle', 'Sayfalar', 'edit_pages', 'mxp-duzenle', 'mxp_dz_ekran');
	add_submenu_page('mxp-duzenle', 'Ortak yazılar ve renkler', 'Ortak yazılar ve renkler', 'manage_options', 'mxp-yazilar', 'mxp_dz_yazilar_ekrani');
}, 5);

add_action('admin_enqueue_scripts', function () {
	if (! in_array($_GET['page'] ?? '', ['mxp-duzenle', 'mxp-yazilar'], true)) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	wp_enqueue_media();
	wp_enqueue_style('mxp-yonetim', MXP_URI . '/assets/yonetim.css', [], (string) filemtime(MXP_DIR . '/assets/yonetim.css'));
	wp_enqueue_script('mxp-yonetim', MXP_URI . '/assets/yonetim.js', ['jquery'], (string) filemtime(MXP_DIR . '/assets/yonetim.js'), true);
});

add_filter('page_row_actions', function (array $a, WP_Post $p): array {
	return current_user_can('edit_page', $p->ID) ? ['mxp' => '<a href="' . esc_url(mxp_dz_url(['sayfa' => $p->ID])) . '">Site düzenle</a>'] + $a : $a;
}, 10, 2);

add_action('wp_dashboard_setup', function () {
	if (current_user_can('edit_pages')) {
		wp_add_dashboard_widget('mxp-duzenle', 'Site düzenle', function () {
			echo '<p>Sitedeki yazıları, fotoğrafları ve düğmeleri buradan değiştirirsiniz.</p><p><a class="button button-primary" href="' . esc_url(mxp_dz_url()) . '">Siteyi düzenle</a> <a class="button" href="' . esc_url(mxp_dz_url(['sayfa' => (int) get_option('page_on_front')])) . '">Ana sayfayı düzenle</a></p>';
		}, null, null, 'normal', 'high');
	}
});

function mxp_dz_url(array $q = []): string
{
	return add_query_arg($q, admin_url('admin.php?page=mxp-duzenle'));
}

/** Sayfanın kalıpları. */
function mxp_dz_parcalar(int $id): array
{
	$row = mxp_pages()[(string) mxp_sayfa_anahtar($id)] ?? null;
	return $row ? ($row['part'] === 'home' ? ['home', 'home-konya'] : [$row['part']]) : [];
}

/** Sayfadaki sırasıyla bölümler; her birine 'part' eklenir. */
function mxp_dz_bolumler(array $parts): array
{
	$out = [];
	foreach ($parts as $part) {
		$h = mxp_kaynak($part);
		$yeni = array_map(static fn ($b) => $b + ['part' => $part], mxp_bolumler($h));
		if ($part === 'home-konya') {
			$yer = (int) strpos(mxp_kaynak('home'), '{{KONYA}}');
			$n = 0;
			while (isset($out[$n]) && $out[$n]['s'] < $yer) {
				$n++;
			}
			array_splice($out, $n, 0, $yeni);
			continue;
		}
		$out = array_merge($out, $yeni);
	}
	return $out;
}

/* ------------------------------------------------------------------ bağlantı gösterimi */

function mxp_bag_goster(string $h): string
{
	if (isset(MXP_BAG[$h])) {
		return MXP_BAG[$h];
	}
	if (strpos($h, '{{WAM:') === 0) {
		return 'WhatsApp';
	}
	return strpos($h, '{{H}}/') === 0 ? substr($h, 5) : html_entity_decode($h, ENT_QUOTES, 'UTF-8');
}

function mxp_bag_oku(string $v): string
{
	$v = trim($v);
	$t = array_search($v, MXP_BAG, true);
	if ($t !== false) {
		return (string) $t;
	}
	$ev = untrailingslashit(home_url());
	if (strpos($v, $ev . '/') === 0) {
		$v = substr($v, strlen($ev));
	}
	if ($v === '' || $v[0] === '#' || strpos($v, '{{') === 0) {
		return $v;
	}
	if ($v[0] === '/') {
		return '{{H}}' . $v;
	}
	if (is_email($v)) {
		return 'mailto:' . $v;
	}
	if (preg_match('/^[+\d][\d\s()]{8,}$/', $v)) {
		return 'tel:' . mxp_e164($v);
	}
	return esc_url_raw(preg_match('#^[a-z][a-z0-9+.-]*:#i', $v) ? $v : 'https://' . $v);
}

/* ------------------------------------------------------------------ alanlar */

function mxp_dz_id(string $part, string $k): string
{
	return 'o-' . substr(md5($part . '|' . $k), 0, 10);
}

function mxp_dz_alanlar(string $part, array $ogeler, array $d): string
{
	$h = '';
	foreach ($ogeler as $n => $o) {
		$a = $o['tur'] === 'liste' ? mxp_dz_liste($part, $o, $d) : mxp_dz_alan($part, $o, $d);
		/* Düğmenin yazısı ve gideceği yer yan yana. */
		$dugme = static fn ($x) => $x && $x['tur'] === 'metin' && in_array($x['ad'], ['Düğme yazısı', 'Bağlantı yazısı'], true);
		if ($dugme($o) && ($ogeler[$n + 1]['tur'] ?? '') === 'link') {
			$a = '<div class="dz-cift">' . $a;
		} elseif ($o['tur'] === 'link' && $dugme($ogeler[$n - 1] ?? null)) {
			$a .= '</div>';
		}
		$h .= $a;
	}
	return $h;
}

function mxp_dz_alan(string $part, array $o, array $d): string
{
	$var = isset($d['f']) && array_key_exists($o['k'], $d['f']);
	$v = $var ? $d['f'][$o['k']] : null;
	$id = mxp_dz_id($part, $o['k']);
	$ad = 'f[' . $part . '][' . $o['k'] . ']';
	$bas = '<div class="dz-a dz-' . $o['tur'] . ($var ? ' dz-degisik' : '') . '" id="' . $id . '"><label for="' . $id . '-i">' . esc_html($o['ad']) . ($var ? ' <em>değiştirildi</em>' : '') . '</label>';
	switch ($o['tur']) {
		case 'metin':
			$y = $var ? (string) $v : $o['v'];
			$uzun = mb_strlen($y) > 70;
			$bas .= $uzun
				? '<textarea id="' . $id . '-i" name="' . esc_attr($ad) . '" rows="2">' . esc_textarea($y) . '</textarea>'
				: '<input type="text" id="' . $id . '-i" name="' . esc_attr($ad) . '" value="' . esc_attr($y) . '">';
			if (strpos($o['v'], '{{') !== false) {
				$bas .= '<p class="description">{{ }} içindeki işaretin yerine Site bilgileri\'ndeki değer yazılır, olduğu gibi bırakın.</p>';
			}
			return $bas . '</div>';
		case 'zengin':
			$y = $var ? (string) $v : $o['v'];
			return $bas . '<div class="dz-z"><div class="dz-z-arac"><button type="button" data-z="bold"><b>Kalın</b></button><button type="button" data-z="link">Bağlantı ekle</button><button type="button" data-z="unlink">Bağlantıyı kaldır</button></div>'
				. '<div class="dz-z-ic" id="' . $id . '-i" contenteditable="true" role="textbox" aria-multiline="true">' . mxp_zengin_temizle($y) . '</div><textarea name="' . esc_attr($ad) . '" hidden>' . esc_textarea($y) . '</textarea></div></div>';
		case 'link':
			$g = mxp_bag_goster($var ? (string) $v : $o['v']);
			return $bas . '<input type="text" id="' . $id . '-i" name="' . esc_attr($ad) . '" value="' . esc_attr($g) . '" list="dz-baglar" autocomplete="off"></div>';
		case 'gorsel':
			$v = is_array($v) ? $v : [];
			$asil = mxp_fill($o['src']);
			$gid = (int) ($v['id'] ?? 0);
			$src = $gid ? (string) wp_get_attachment_image_url($gid, 'medium') : $asil;
			$alt = array_key_exists('alt', $v) ? (string) $v['alt'] : $o['alt'];
			return $bas . '<div class="dz-g"><img src="' . esc_url($src) . '" data-asil="' . esc_url($asil) . '" alt="" loading="lazy"><div><input type="hidden" name="' . esc_attr($ad) . '[id]" value="' . $gid . '">'
				. '<p><button type="button" class="button dz-g-sec">Görseli değiştir</button> <button type="button" class="button-link dz-g-don"' . ($gid ? '' : ' hidden') . '>Önceki görsele dön</button></p>'
				. '<label for="' . $id . '-i">Görselin açıklaması <span>(Google ve görme engelliler için)</span></label><input type="text" id="' . $id . '-i" name="' . esc_attr($ad) . '[alt]" value="' . esc_attr($alt) . '"></div></div></div>';
	}
	return '';
}

/** Listedeki kalemin adı: ilk anlamlı yazısı. */
function mxp_dz_kalem_adi(array $ogeler, array $d): string
{
	$ilk = '';
	foreach ($ogeler as $o) {
		if (! in_array($o['tur'], ['metin', 'zengin'], true)) {
			continue;
		}
		$v = mxp_ic_yazi((string) ($d['f'][$o['k']] ?? $o['v']));
		if ($v === '') {
			continue;
		}
		if ($o['ad'] === 'Başlık') {
			return $v;
		}
		$ilk = $ilk !== '' ? $ilk : $v;
	}
	return $ilk;
}

function mxp_dz_liste(string $part, array $o, array $d): string
{
	$asil = array_map('strval', array_keys($o['kalem']));
	$sira = isset($d['l'][$o['k']]) ? array_map('strval', (array) $d['l'][$o['k']]) : $asil;
	$son = (string) end($o['kalem']);
	$h = '<div class="dz-l" data-part="' . esc_attr($part) . '" data-l="' . esc_attr($o['k']) . '"><input type="hidden" name="lv[' . esc_attr($part) . '][' . esc_attr($o['k']) . ']" value="1"><div class="dz-l-ic">';
	foreach (array_merge($sira, array_diff($asil, $sira)) as $id) {
		$kaynak = $o['kalem'][$id] ?? (mxp_ek_mi($id) ? $son : null);
		if ($kaynak !== null) {
			$h .= mxp_dz_kalem($part, $o['k'], $id, $kaynak, $d, ! in_array($id, $sira, true));
		}
	}
	return $h . '</div><template>' . mxp_dz_kalem($part, $o['k'], 'YENIKALEM', $son, [], false) . '</template><button type="button" class="button dz-l-ekle">Yeni ekle</button></div>';
}

function mxp_dz_kalem(string $part, string $lk, string $id, string $kaynak, array $d, bool $yok): string
{
	$og = mxp_kalem($kaynak, $lk, $id);
	$tek = $og && count(array_filter($og, static fn ($o) => $o['tur'] !== 'link')) < 2 && count($og) < 3;
	return '<div class="dz-k' . ($tek ? ' dz-tek' : '') . ($yok ? ' dz-yok' : '') . '"><div class="dz-k-ust"><b>' . esc_html(mxp_dz_kalem_adi($og, $d) ?: mxp_ic_yazi(mxp_fill($kaynak))) . '</b>'
		. '<button type="button" class="dz-yukari" aria-label="Yukarı taşı" title="Yukarı taşı">↑</button><button type="button" class="dz-asagi" aria-label="Aşağı taşı" title="Aşağı taşı">↓</button><button type="button" class="dz-sil">' . ($yok ? 'Geri getir' : 'Kaldır') . '</button></div>'
		. '<input type="hidden" class="dz-k-id" name="l[' . esc_attr($part) . '][' . esc_attr($lk) . '][]" value="' . esc_attr($id) . '"' . ($yok ? ' disabled' : '') . '>'
		. '<div class="dz-k-ic">' . mxp_dz_alanlar($part, $og, $d) . '</div></div>';
}

/* ------------------------------------------------------------------ bölüm kutuları */

function mxp_dz_notlar(array $slot): string
{
	$n = [];
	$l = static fn (string $u, string $a): string => '<a href="' . esc_url(admin_url($u)) . '">' . $a . '</a>';
	foreach ($slot as $s) {
		if ($s === 'V' || $s === 'BUB') {
			$n['v'] = 'Videolar ' . $l('edit.php?post_type=video', 'Videolar') . ' bölümünden gelir.';
		} elseif (in_array($s, ['NUMS', 'EDU', 'PRN', 'EDU_KISA', 'FOOT'], true)) {
			$n['b'] = 'Sayılar, eğitimler, çalışma yaklaşımı ve alt alandaki tanıtım cümlesi ' . $l('admin.php?page=mxp-site', 'Site bilgileri') . ' ekranındadır.';
		} elseif (in_array($s, ['TEL', 'SOKAK', 'ILCE', 'MAIL', 'SAAT_C', 'SAAT_F'], true)) {
			$n['t'] = 'Telefon, adres, e-posta ve saatler ' . $l('admin.php?page=mxp-site', 'Site bilgileri') . ' ekranından bütün sitede birden değişir.';
		} elseif ($s === 'NAV' || $s === 'FM') {
			$n['m'] = 'Menüler ' . $l('nav-menus.php', 'Görünüm › Menüler') . ' ekranındadır.';
		} elseif ($s === 'BLOG6') {
			$n['y'] = 'Yazılar ' . $l('edit.php', 'Yazılar') . ' bölümünden kendiliğinden gelir.';
		} elseif ($s === 'ORTAK_CTA' || $s === 'ORTAK_YAN') {
			$p = $s === 'ORTAK_CTA' ? 'cta' : 'yan-iletisim';
			$n[$p] = ($p === 'cta' ? 'Bu kutu' : 'Yan sütundaki iletişim kutusu') . ' bütün sayfalarda ortaktır: <a href="' . esc_url(mxp_dz_url(['ortak' => $p])) . '">ortak kutuyu düzenle</a>.';
		} elseif ($s === 'P_H1' || $s === 'P_LEAD' || $s === 'P_FAQ') {
			$n['u'] = $s === 'P_FAQ' ? 'Sorular bu sayfadaki <a href="#dz-ust">Başlık ve sık sorulan sorular</a> kutusundadır.' : 'Ana başlık ve giriş metni bu sayfadaki <a href="#dz-ust">Başlık ve sık sorulan sorular</a> kutusundadır.';
		} elseif ($s === 'CONTENT') {
			$n['c'] = 'Uzun metin bu sayfadaki <a href="#dz-metin">Ana metin</a> kutusundadır.';
		}
	}
	return $n ? '<ul class="dz-not"><li>' . implode('</li><li>', $n) . '</li></ul>' : '';
}

function mxp_dz_bolum(array $b, array $d, bool $ac): string
{
	$gizli = ! empty($d['gizli'][$b['k']]);
	$ic = mxp_dz_alanlar($b['part'], $b['ogeler'], $d);
	$not = mxp_dz_notlar($b['slot']);
	if ($ic === '' && $not === '') {
		return '';
	}
	$n = 'gizli[' . $b['part'] . '][' . $b['k'] . ']';
	$gizlenir = ! isset(MXP_ORTAK[$b['part']]);
	return '<details class="dz-b' . ($gizli ? ' dz-gizli' : '') . '"' . ($ac ? ' open' : '') . ' id="' . mxp_dz_id($b['part'], $b['k']) . '"><summary><span>' . esc_html($b['ad']) . '</span>' . ($gizli ? '<em>gizli</em>' : '') . '</summary><div class="dz-b-ic">'
		. $not . $ic
		. '<div class="dz-b-alt">' . ($gizlenir ? '<label><input type="hidden" name="' . esc_attr($n) . '" value="0"><input type="checkbox" name="' . esc_attr($n) . '" value="1"' . checked($gizli, true, false) . '> Bu bölümü sitede gizle</label>' : '<span></span>')
		. '<button type="submit" class="button-link dz-sifirla" name="sifirla" value="' . esc_attr($b['part'] . '|' . $b['k']) . '">Bu bölümü temanın ilk haline getir</button></div></div></details>';
}

function mxp_dz_baglar(): string
{
	$h = '<datalist id="dz-baglar">';
	foreach (array_unique(array_values(MXP_BAG)) as $a) {
		$h .= '<option value="' . esc_attr($a) . '">';
	}
	foreach (get_pages(['sort_column' => 'post_title']) as $p) {
		$h .= '<option value="' . esc_attr((string) wp_parse_url(get_permalink($p), PHP_URL_PATH)) . '">' . esc_html(get_the_title($p)) . '</option>';
	}
	return $h . '<option value="/videolar/">Videolar</option></datalist>';
}

/* ------------------------------------------------------------------ ekranlar */

function mxp_dz_ekran(): void
{
	$id = absint($_GET['sayfa'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification
	$ortak = sanitize_key($_GET['ortak'] ?? ''); // phpcs:ignore WordPress.Security.NonceVerification
	echo '<div class="wrap dz">';
	if ($id && get_post_type($id) === 'page' && current_user_can('edit_page', $id)) {
		mxp_dz_sayfa_ekrani($id);
	} elseif (isset(MXP_ORTAK[$ortak]) && current_user_can('manage_options')) {
		mxp_dz_ortak_ekrani($ortak);
	} else {
		mxp_dz_liste_ekrani();
	}
	echo '</div>';
}

function mxp_dz_bildirim(string $gor): void
{
	$m = ['kaydedildi' => 'Kaydedildi.', 'sifirlandi' => 'Bölüm temanın ilk haline döndü.', 'geri' => 'Son kayıttan önceki hale dönüldü.', 'eksik' => 'Form sunucuya eksik ulaştı, hiçbir şey değişmedi. Sayfayı yenileyip yeniden deneyin.'][sanitize_key($_GET['durum'] ?? '')] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ($m !== '') {
		$hata = ($_GET['durum'] ?? '') === 'eksik'; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-' . ($hata ? 'error' : 'success') . ' is-dismissible"><p>' . esc_html($m) . ($hata ? '' : ' <a href="' . esc_url($gor) . '" target="_blank" rel="noopener">Sitede görün</a>') . '</p></div>';
	}
}

function mxp_dz_form_ac(array $alan): void
{
	echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="dz-form"><input type="hidden" name="action" value="mxp_duzenle">';
	/* Enter tuşu sıfırlama düğmesine değil kaydetmeye gider. */
	echo '<button type="submit" name="kaydet" value="1" class="dz-ilk" tabindex="-1" aria-hidden="true"></button>';
	foreach ($alan as $k => $v) {
		echo '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr((string) $v) . '">';
	}
	wp_nonce_field('mxp_duzenle', 'mxp_dz_n');
}

function mxp_dz_form_kapat(string $gor, bool $geri): void
{
	echo '<div class="dz-kaydet"><button type="submit" class="button button-primary button-large" name="kaydet" value="1">Kaydet</button> <a class="button button-large" href="' . esc_url($gor) . '" target="_blank" rel="noopener">Sitede gör</a>'
		. ($geri ? '<button type="submit" class="button-link dz-geri" name="geri" value="1">Son kaydı geri al</button>' : '') . '<span class="dz-durum" aria-live="polite"></span></div><input type="hidden" name="son" value="1"></form>';
	echo mxp_dz_baglar(); // phpcs:ignore
}

function mxp_dz_ust(string $baslik, string $ek = ''): void
{
	echo '<p class="dz-yol"><a href="' . esc_url(mxp_dz_url()) . '">← Bütün sayfalar</a></p><h1>' . esc_html($baslik) . '</h1>' . $ek; // phpcs:ignore
}

function mxp_dz_sayfa_ekrani(int $id): void
{
	$p = get_post($id);
	$parts = mxp_dz_parcalar($id);
	$gor = (string) get_permalink($id);
	mxp_dz_ust(get_the_title($id));
	mxp_dz_bildirim($gor);
	if ($id === (int) get_option('page_for_posts')) {
		echo '<p>Blog sayfasının başlığı ve giriş metni <a href="' . esc_url(admin_url('admin.php?page=mxp-yazilar')) . '">Ortak yazılar ve renkler</a> ekranındadır. Yazılar <a href="' . esc_url(admin_url('edit.php')) . '">Yazılar</a> bölümündedir.</p>';
		return;
	}
	echo '<div class="dz-arac"><input type="search" id="dz-suz" placeholder="Bu sayfada ara: değiştirmek istediğiniz yazıdan birkaç kelime yazın" aria-label="Bu sayfada ara"><button type="button" class="button" id="dz-hepsi">Hepsini aç</button></div>';
	mxp_dz_form_ac(['sayfa' => $id]);
	$key = mxp_sayfa_anahtar($id);
	if ($parts) {
		$row = mxp_pages()[$key] ?? [];
		echo '<details class="dz-b" id="dz-ust" open><summary><span>Başlık ve sık sorulan sorular</span></summary><div class="dz-b-ic dz-ust">';
		if ($key === '') {
			echo '<ul class="dz-not"><li>Ana sayfanın en büyük yazısı ("' . esc_html(mxp_yazi('h1_ana')) . '") <a href="' . esc_url(admin_url('admin.php?page=mxp-yazilar')) . '">Ortak yazılar ve renkler</a> ekranındadır. Buradaki başlık onun altındaki cümledir.</li></ul>';
		}
		mxp_sayfa_kutusu($p);
		if (! empty($row['menu']) && array_key_exists('short', $row)) {
			echo '<p><b>Video sayfalarındaki kart</b></p><p class="dz-iki"><label>Kartın başlığı<input type="text" name="kart[menu]" value="' . esc_attr($row['menu']) . '"></label><label>Kısa açıklama<input type="text" name="kart[short]" value="' . esc_attr($row['short']) . '"></label></p>';
		}
		echo '</div></details>';
	}
	if (! $parts || strpos(mxp_kalip($parts[0]), '{{CONTENT}}') !== false) {
		echo '<details class="dz-b" id="dz-metin"' . ($parts ? '' : ' open') . '><summary><span>Ana metin</span></summary><div class="dz-b-ic"><input type="hidden" name="icerik_degisti" id="dz-icerik-degisti" value="0">';
		wp_editor($p->post_content, 'dz_icerik', ['textarea_name' => 'icerik', 'textarea_rows' => 22, 'media_buttons' => true]);
		echo '</div></details>';
	}
	foreach (mxp_dz_bolumler($parts) as $b) {
		echo mxp_dz_bolum($b, mxp_degisen($b['part'], $id), false); // phpcs:ignore
	}
	mxp_dz_form_kapat($gor, (bool) get_post_meta($id, '_mxp_onceki', true));
}

function mxp_dz_ortak_ekrani(string $part): void
{
	mxp_dz_ust(MXP_ORTAK[$part], '<p>Burada yapılan değişiklik kutunun göründüğü bütün sayfalara birden yansır.</p>');
	mxp_dz_bildirim(home_url('/'));
	mxp_dz_form_ac(['ortak' => $part]);
	foreach (mxp_dz_bolumler([$part]) as $b) {
		echo mxp_dz_bolum($b, mxp_degisen($part), true); // phpcs:ignore
	}
	mxp_dz_form_kapat(home_url('/'), (bool) get_option('mxp_ortak_onceki'));
}

/** Türkçe küçük harf. */
function mxp_kucuk(string $s): string
{
	return mb_strtolower(strtr($s, ['İ' => 'i', 'I' => 'ı']), 'UTF-8');
}

/** Kayıtlı değerleriyle bütün yazılar: [[anahtar, yazı]]. */
function mxp_dz_yazilar(array $ogeler, array $d): array
{
	$out = [];
	foreach ($ogeler as $o) {
		if ($o['tur'] === 'liste') {
			$son = (string) end($o['kalem']);
			foreach ((array) ($d['l'][$o['k']] ?? array_keys($o['kalem'])) as $id) {
				$kaynak = $o['kalem'][$id] ?? (mxp_ek_mi((string) $id) ? $son : null);
				if ($kaynak !== null) {
					$out = array_merge($out, mxp_dz_yazilar(mxp_kalem($kaynak, $o['k'], (string) $id), $d));
				}
			}
		} elseif ($o['tur'] === 'metin' || $o['tur'] === 'zengin') {
			$out[] = [$o['k'], mxp_ic_yazi((string) ($d['f'][$o['k']] ?? $o['v']))];
		}
	}
	return $out;
}

function mxp_dz_ara(string $q): array
{
	$ara = mxp_kucuk($q);
	$son = [];
	$bak = static function (string $yazi, string $yer, string $url) use ($ara, &$son): void {
		$n = mb_strpos(mxp_kucuk($yazi), $ara);
		if ($n !== false) {
			$son[] = [$yer, ($n > 60 ? '… ' : '') . mb_substr($yazi, max(0, $n - 60), 170), $url];
		}
	};
	foreach (get_pages() as $p) {
		$u = ['sayfa' => $p->ID];
		$ad = get_the_title($p);
		$parts = mxp_dz_parcalar($p->ID);
		if ($parts) {
			$sss = '';
			foreach (mxp_sayfa_alan('faq', $p->ID) as $f) {
				$sss .= ' ' . implode(' ', $f);
			}
			foreach ([(string) mxp_sayfa_alan('h1', $p->ID), (string) mxp_sayfa_alan('lead', $p->ID), trim($sss)] as $y) {
				$bak($y, $ad, mxp_dz_url($u) . '#dz-ust');
			}
		}
		$bak(mxp_ic_yazi($p->post_content), $ad, mxp_dz_url($u) . '#dz-metin');
		foreach ($parts as $part) {
			$d = mxp_degisen($part, $p->ID);
			foreach (mxp_bolumler(mxp_kaynak($part)) as $b) {
				foreach (mxp_dz_yazilar($b['ogeler'], $d) as [$k, $y]) {
					$bak($y, $ad . ' › ' . $b['ad'], mxp_dz_url($u) . '#' . mxp_dz_id($part, $k));
				}
			}
		}
	}
	foreach (MXP_ORTAK as $part => $ad) {
		foreach (mxp_bolumler(mxp_kaynak($part)) as $b) {
			foreach (mxp_dz_yazilar($b['ogeler'], mxp_degisen($part)) as [$k, $y]) {
				$bak($y, $ad, mxp_dz_url(['ortak' => $part]) . '#' . mxp_dz_id($part, $k));
			}
		}
	}
	foreach (mxp_yazi_listesi() as $grup => $alanlar) {
		foreach ($alanlar as $k => $a) {
			$bak(mxp_yazi($k), 'Ortak yazılar › ' . $grup, admin_url('admin.php?page=mxp-yazilar') . '#y-' . $k);
		}
	}
	foreach (mxp_ayar_alanlari() as $grup => $alanlar) {
		foreach ($alanlar as $k => $a) {
			if (in_array($a[1], ['text', 'textarea', 'email', 'url'], true)) {
				$bak(mxp_duz((string) mxp_ayar($k)), 'Site bilgileri › ' . $grup, admin_url('admin.php?page=mxp-site') . '#mxp-' . $k);
			}
		}
	}
	foreach (get_posts(['post_type' => ['post', 'video'], 'numberposts' => 30, 's' => $q]) as $p) {
		$son[] = [$p->post_type === 'video' ? 'Video' : 'Blog yazısı', get_the_title($p), (string) get_edit_post_link($p, 'raw')];
	}
	return $son;
}

function mxp_dz_liste_ekrani(): void
{
	$q = trim(sanitize_text_field(wp_unslash($_GET['ara'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification
	echo '<h1>Site düzenle</h1><p class="dz-giris">Değiştirmek istediğiniz yazıyı arayın ya da sayfayı listeden açın.</p>';
	echo '<form method="get" class="dz-arac"><input type="hidden" name="page" value="mxp-duzenle"><input type="search" name="ara" value="' . esc_attr($q) . '" placeholder="Sitede gördüğünüz yazıdan birkaç kelime yazın" aria-label="Sitede yazı ara"><button class="button button-primary">Ara</button></form>';
	if (mb_strlen($q) > 1) {
		$son = mxp_dz_ara($q);
		echo '<div class="dz-kutu"><h2>"' . esc_html($q) . '" için ' . count($son) . ' sonuç</h2>';
		if (! $son) {
			echo '<p>Bu yazı bulunamadı. Daha kısa bir parçasını, ör. tek kelimeyi deneyin.</p>';
		}
		echo '<table class="dz-t">';
		foreach (array_slice($son, 0, 80) as [$yer, $y, $u]) {
			echo '<tr><th>' . esc_html($yer) . '<span>' . esc_html($y) . '</span></th><td><a class="button" href="' . esc_url($u) . '">Düzenle</a></td></tr>';
		}
		echo '</table></div>';
	}
	$on = (int) get_option('page_on_front');
	$grup = ['Ana sayfa' => [], 'Diğer sayfalar' => [], 'Çalışma alanları' => [], 'Terapi yöntemleri' => []];
	foreach (get_pages(['sort_column' => 'post_title', 'post_status' => 'publish,draft,private']) as $p) {
		$kind = mxp_pages()[(string) mxp_sayfa_anahtar($p->ID)]['kind'] ?? '';
		$grup[$p->ID === $on ? 'Ana sayfa' : ($kind === 'alan' ? 'Çalışma alanları' : ($kind === 'yontem' ? 'Terapi yöntemleri' : 'Diğer sayfalar'))][] = $p;
	}
	$satir = static function (string $ad, string $alt, string $d, string $g = ''): string {
		return '<tr><th>' . esc_html($ad) . ($alt !== '' ? '<span>' . esc_html($alt) . '</span>' : '') . '</th><td><a class="button button-primary" href="' . esc_url($d) . '">Düzenle</a> ' . ($g !== '' ? '<a class="button" href="' . esc_url($g) . '" target="_blank" rel="noopener">Gör</a>' : '') . '</td></tr>';
	};
	echo '<div class="dz-sut"><div>';
	$tablo = static function (string $ad, array $sayfalar) use ($satir): void {
		if (! $sayfalar) {
			return;
		}
		echo '<div class="dz-kutu"><h2>' . esc_html($ad) . '</h2><table class="dz-t">';
		foreach ($sayfalar as $p) {
			echo $satir(get_the_title($p), ($p->post_status === 'publish' ? '' : 'Taslak · ') . (string) wp_parse_url((string) get_permalink($p), PHP_URL_PATH), mxp_dz_url(['sayfa' => $p->ID]), (string) get_permalink($p)); // phpcs:ignore
		}
		echo '</table></div>';
	};
	$tablo('Ana sayfa', $grup['Ana sayfa']);
	$tablo('Diğer sayfalar', $grup['Diğer sayfalar']);
	if (current_user_can('manage_options')) {
		echo '<div class="dz-kutu"><h2>Bütün sayfalarda görünenler</h2><table class="dz-t">';
		echo $satir('Site bilgileri', 'Telefon, WhatsApp, adres, sosyal hesaplar, sayılar, eğitimler', admin_url('admin.php?page=mxp-site')); // phpcs:ignore
		foreach (MXP_ORTAK as $part => $ad) {
			echo $satir($ad, '', mxp_dz_url(['ortak' => $part])); // phpcs:ignore
		}
		echo $satir('Ortak yazılar ve renkler', 'Blog ve video sayfası başlıkları, çerez kutusu, site renkleri', admin_url('admin.php?page=mxp-yazilar')); // phpcs:ignore
		echo $satir('Menüler', 'Üst menü ve alt alandaki bağlantılar', admin_url('nav-menus.php')); // phpcs:ignore
		echo $satir('Videolar', 'Video ekleme, sıralama ve hangi sayfada görüneceği', admin_url('edit.php?post_type=video'), (string) get_post_type_archive_link('video')); // phpcs:ignore
		echo $satir('Blog yazıları', '', admin_url('edit.php'), (string) get_permalink((int) get_option('page_for_posts'))); // phpcs:ignore
		echo '</table></div>';
	}
	echo '</div><div>';
	$tablo('Çalışma alanları', $grup['Çalışma alanları']);
	$tablo('Terapi yöntemleri', $grup['Terapi yöntemleri']);
	echo '</div></div>';
}

/* ------------------------------------------------------------------ kaydetme */

/** Bütün olası alanlar: [anahtar => öğe], gönderilen listelerdeki yeni kalemler dahil. */
function mxp_dz_harita(array $ogeler, array $listeler): array
{
	$out = [];
	foreach ($ogeler as $o) {
		$out[$o['k']] = $o;
		if ($o['tur'] !== 'liste') {
			continue;
		}
		$son = (string) end($o['kalem']);
		$kalem = $o['kalem'];
		foreach ((array) ($listeler[$o['k']] ?? []) as $id) {
			if (is_string($id) && mxp_ek_mi($id)) {
				$kalem[$id] = $son;
			}
		}
		foreach ($kalem as $id => $kaynak) {
			$out += mxp_dz_harita(mxp_kalem($kaynak, $o['k'], (string) $id), $listeler);
		}
	}
	return $out;
}

function mxp_dz_yazi_temizle(string $v): string
{
	$v = wp_check_invalid_utf8($v);
	return trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $v));
}

/** Gönderilen değerleri kalıpla karşılaştırıp yalnız farkları döndürür. */
function mxp_dz_oku(string $part, array $eski, array $g): array
{
	$d = $eski + ['f' => [], 'l' => [], 'gizli' => []];
	$gf = (array) ($g['f'][$part] ?? []);
	$gl = (array) ($g['l'][$part] ?? []);
	$bolum = mxp_bolumler(mxp_kaynak($part));
	$harita = [];
	foreach ($bolum as $b) {
		$harita += mxp_dz_harita($b['ogeler'], $gl);
		if (isset($g['gizli'][$part][$b['k']])) {
			if ($g['gizli'][$part][$b['k']] === '1') {
				$d['gizli'][$b['k']] = 1;
			} else {
				unset($d['gizli'][$b['k']]);
			}
		}
	}
	foreach ($gf as $k => $v) {
		$o = $harita[$k] ?? null;
		if (! $o) {
			continue;
		}
		if ($o['tur'] === 'gorsel') {
			$v = (array) $v;
			$y = [];
			$gid = absint($v['id'] ?? 0);
			if ($gid && wp_attachment_is_image($gid)) {
				$y['id'] = $gid;
			}
			$alt = mxp_dz_yazi_temizle((string) ($v['alt'] ?? ''));
			if ($alt !== $o['alt']) {
				$y['alt'] = $alt;
			}
			$ayni = ! $y;
		} elseif ($o['tur'] === 'link') {
			$y = mxp_bag_oku((string) $v);
			$ayni = $y === '' || trim((string) $v) === mxp_bag_goster($o['v']);
		} elseif ($o['tur'] === 'zengin') {
			$y = mxp_zengin_temizle(str_replace(["\xc2\xa0", '&nbsp;'], ' ', wp_check_invalid_utf8((string) $v)));
			$y = mxp_ic_yazi($y) === '' ? '' : $y;
			$ayni = $y === mxp_zengin_temizle($o['v']);
		} elseif ($o['tur'] === 'metin') {
			$y = mxp_dz_yazi_temizle((string) $v);
			$ayni = $y === $o['v'];
		} else {
			continue;
		}
		if ($ayni) {
			unset($d['f'][$k]);
		} else {
			$d['f'][$k] = $y;
		}
	}
	/* Listeler: gönderilen sıra; hiç kalem kalmadıysa boş liste. */
	$gorulen = (array) ($g['lv'][$part] ?? []);
	foreach ($harita as $k => $o) {
		if ($o['tur'] !== 'liste' || (! isset($gl[$k]) && ! isset($gorulen[$k]))) {
			continue;
		}
		$asil = array_map('strval', array_keys($o['kalem']));
		$sira = [];
		foreach ((array) ($gl[$k] ?? []) as $id) {
			$id = (string) $id;
			if ((in_array($id, $asil, true) || mxp_ek_mi($id)) && ! in_array($id, $sira, true)) {
				$sira[] = $id;
			}
		}
		if ($sira === $asil) {
			unset($d['l'][$k]);
		} else {
			$d['l'][$k] = $sira;
		}
		/* Silinen yeni kalemin yazıları da gider. */
		foreach (array_keys($d['f']) as $fk) {
			if (preg_match('/^' . preg_quote($k, '/') . '\.(yeni\d+)\./', $fk, $m) && ! in_array($m[1], $sira, true)) {
				unset($d['f'][$fk]);
			}
		}
	}
	return array_filter($d);
}

function mxp_dz_sifirla(string $part, string $bk, array $d): array
{
	foreach (mxp_bolumler(mxp_kaynak($part)) as $b) {
		if ($b['k'] !== $bk) {
			continue;
		}
		unset($d['gizli'][$bk]);
		foreach ($b['ogeler'] as $o) {
			foreach (['f', 'l'] as $t) {
				foreach (array_keys($d[$t] ?? []) as $k) {
					if ($k === $o['k'] || ($o['tur'] === 'liste' && strpos($k, $o['k'] . '.') === 0)) {
						unset($d[$t][$k]);
					}
				}
			}
		}
	}
	return array_filter($d);
}

const MXP_DZ_ALAN = ['_mxp_yazi', '_mxp_h1', '_mxp_lead', '_mxp_wa', '_mxp_faq', '_mxp_kart'];

function mxp_dz_anlik(int $id): array
{
	$o = [];
	foreach (MXP_DZ_ALAN as $k) {
		$o[$k] = get_post_meta($id, $k, true);
	}
	return $o;
}

add_action('admin_post_mxp_duzenle', function () {
	check_admin_referer('mxp_duzenle', 'mxp_dz_n');
	$g = wp_unslash($_POST);
	$id = absint($g['sayfa'] ?? 0);
	$ortak = sanitize_key($g['ortak'] ?? '');
	$don = $id ? mxp_dz_url(['sayfa' => $id]) : mxp_dz_url(['ortak' => $ortak]);
	$git = static function (string $durum) use ($don): void {
		wp_safe_redirect(add_query_arg('durum', $durum, $don));
		exit;
	};
	if ($id ? get_post_type($id) !== 'page' || ! current_user_can('edit_page', $id) : ! isset(MXP_ORTAK[$ortak]) || ! current_user_can('manage_options')) {
		wp_die('Bu sayfayı düzenleme yetkiniz yok.', '', ['response' => 403]);
	}
	if (empty($g['son'])) {
		$git('eksik');
	}
	$parts = $id ? mxp_dz_parcalar($id) : [$ortak];
	$oku = static function () use ($id) {
		$o = $id ? get_post_meta($id, '_mxp_yazi', true) : get_option('mxp_ortak', []);
		return is_array($o) ? $o : [];
	};
	$eski = $oku();
	$anlik = $id ? mxp_dz_anlik($id) : $eski;
	$gecmis = $id ? get_post_meta($id, '_mxp_onceki', true) : get_option('mxp_ortak_onceki', []);
	$gecmis = is_array($gecmis) ? $gecmis : [];

	if (! empty($g['geri'])) {
		$son = array_pop($gecmis);
		if (is_array($son)) {
			if ($id) {
				foreach (MXP_DZ_ALAN as $k) {
					if (($son[$k] ?? '') === '') {
						delete_post_meta($id, $k);
					} else {
						update_post_meta($id, $k, wp_slash($son[$k]));
					}
				}
			} else {
				update_option('mxp_ortak', $son);
			}
			$gecmis ? ($id ? update_post_meta($id, '_mxp_onceki', wp_slash($gecmis)) : update_option('mxp_ortak_onceki', $gecmis, false)) : ($id ? delete_post_meta($id, '_mxp_onceki') : delete_option('mxp_ortak_onceki'));
		}
		mxp_dz_onbellek();
		$git('geri');
	}

	$yeni = $eski;
	$durum = 'kaydedildi';
	if (! empty($g['sifirla'])) {
		[$sp, $sk] = array_pad(explode('|', (string) $g['sifirla'], 2), 2, '');
		if (in_array($sp, $parts, true)) {
			$yeni[$sp] = mxp_dz_sifirla($sp, $sk, $eski[$sp] ?? []);
		}
		$durum = 'sifirlandi';
	} else {
		foreach ($parts as $part) {
			$yeni[$part] = mxp_dz_oku($part, $eski[$part] ?? [], $g);
		}
		if ($id && $parts) {
			mxp_sayfa_kaydet($id);
			mxp_kart_kaydet($id, (array) ($g['kart'] ?? []));
		}
		if ($id && ($g['icerik_degisti'] ?? '') === '1' && isset($g['icerik'])) {
			wp_update_post(['ID' => $id, 'post_content' => wp_slash((string) $g['icerik'])]);
		}
	}
	$yeni = array_filter($yeni);
	if ($id) {
		$yeni ? update_post_meta($id, '_mxp_yazi', wp_slash($yeni)) : delete_post_meta($id, '_mxp_yazi');
		$degisti = mxp_dz_anlik($id) !== $anlik;
	} else {
		update_option('mxp_ortak', $yeni);
		$degisti = $yeni !== $eski;
	}
	if ($degisti) {
		$gecmis[] = $anlik;
		$gecmis = array_slice($gecmis, -10);
		$id ? update_post_meta($id, '_mxp_onceki', wp_slash($gecmis)) : update_option('mxp_ortak_onceki', $gecmis, false);
	}
	mxp_dz_onbellek();
	$git($durum);
});

/** Kurulu önbellek eklentisi varsa temizler. */
function mxp_dz_onbellek(): void
{
	do_action('litespeed_purge_all');
	foreach (['rocket_clean_domain', 'wp_cache_clear_cache', 'w3tc_flush_all'] as $f) {
		if (function_exists($f)) {
			$f();
		}
	}
}

function mxp_kart_kaydet(int $id, array $k): void
{
	$row = mxp_pages_ham()[(string) mxp_sayfa_anahtar($id)] ?? [];
	$y = [];
	foreach (['menu', 'short'] as $a) {
		$v = mxp_dz_yazi_temizle((string) ($k[$a] ?? ''));
		if ($v !== '' && $v !== (string) ($row[$a] ?? '')) {
			$y[$a] = $v;
		}
	}
	$y ? update_post_meta($id, '_mxp_kart', wp_slash($y)) : delete_post_meta($id, '_mxp_kart');
}

/* ------------------------------------------------------------------ ortak yazılar ve renkler ekranı */

function mxp_dz_yazilar_ekrani(): void
{
	echo '<div class="wrap dz"><p class="dz-yol"><a href="' . esc_url(mxp_dz_url()) . '">← Bütün sayfalar</a></p><h1>Ortak yazılar ve renkler</h1><p>Bir kutuyu boş bırakıp kaydederseniz ilk haline döner.</p>';
	mxp_dz_bildirim(home_url('/'));
	echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" id="dz-form"><input type="hidden" name="action" value="mxp_yazilar">';
	wp_nonce_field('mxp_yazilar', 'mxp_dz_n');
	foreach (mxp_yazi_listesi() as $grup => $alanlar) {
		echo '<div class="dz-kutu dz-yz"><h2>' . esc_html($grup) . '</h2>';
		foreach ($alanlar as $k => $a) {
			$v = mxp_yazi($k);
			$tur = $a[2] ?? 'text';
			echo '<div class="dz-a" id="y-' . esc_attr($k) . '"><label for="y-' . esc_attr($k) . '-i">' . esc_html($a[0]) . '</label>';
			if ($tur === 'textarea') {
				echo '<textarea id="y-' . esc_attr($k) . '-i" name="y[' . esc_attr($k) . ']" rows="2">' . esc_textarea($v) . '</textarea>';
			} elseif ($tur === 'renk') {
				echo '<span class="dz-renk"><input type="color" id="y-' . esc_attr($k) . '-i" name="y[' . esc_attr($k) . ']" value="' . esc_attr($v) . '"><button type="button" class="button-link" data-renk="' . esc_attr($a[1]) . '">İlk renge dön</button></span>';
			} else {
				echo '<input type="text" id="y-' . esc_attr($k) . '-i" name="y[' . esc_attr($k) . ']" value="' . esc_attr($v) . '">';
			}
			echo (isset($a[3]) ? '<p class="description">' . esc_html($a[3]) . '</p>' : '') . '</div>';
		}
		echo '</div>';
	}
	echo '<div class="dz-kaydet"><button type="submit" class="button button-primary button-large">Kaydet</button><span class="dz-durum" aria-live="polite"></span></div></form></div>';
}

add_action('admin_post_mxp_yazilar', function () {
	check_admin_referer('mxp_yazilar', 'mxp_dz_n');
	if (! current_user_can('manage_options')) {
		wp_die('Yetkiniz yok.', '', ['response' => 403]);
	}
	$g = (array) wp_unslash($_POST['y'] ?? []); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$o = [];
	foreach (mxp_yazi_listesi() as $alanlar) {
		foreach ($alanlar as $k => $a) {
			$v = mxp_dz_yazi_temizle((string) ($g[$k] ?? ''));
			if ($v === '' || $v === $a[1] || (($a[2] ?? '') === 'renk' && ! preg_match('/^#[0-9a-f]{6}$/i', $v))) {
				continue;
			}
			$o[$k] = $v;
		}
	}
	update_option('mxp_yazilar', $o);
	mxp_dz_onbellek();
	wp_safe_redirect(admin_url('admin.php?page=mxp-yazilar&durum=kaydedildi'));
	exit;
});
