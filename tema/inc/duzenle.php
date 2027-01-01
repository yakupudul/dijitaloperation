<?php
/**
 * Site düzenle: kalıplardaki yazı, görsel, bağlantı ve listelerin yönetimden değiştirilmesi.
 * Değişiklik yoksa kalıp olduğu gibi basılır; yalnız temadakinden farklı olan değer saklanır.
 * Sayfalar: _mxp_yazi sayfa alanı. Bütün sayfalarda ortak parçalar: mxp_ortak ayarı.
 */
if (! defined('ABSPATH')) {
	exit;
}

const MXP_ORTAK = [
	'header' => 'Üst alan (logo ve düğmeler)',
	'footer' => 'Alt alan ve telefondaki sabit düğmeler',
	'cta' => 'Sayfa sonundaki iletişim kutusu',
	'yan-iletisim' => 'Yan sütundaki iletişim kutusu',
	'yazar' => 'Yazıların altındaki yazar kutusu',
];

function mxp_kalip(string $part): string
{
	static $c = [];
	if (! isset($c[$part])) {
		$f = MXP_DIR . '/parts/' . $part . '.html';
		$c[$part] = is_file($f) ? (string) file_get_contents($f) : '';
	}
	return $c[$part];
}

/** Sayfa kalıbının içindeki ortak kutular işarete çevrilir. */
function mxp_ortak_isaretle(string $html): string
{
	return strtr($html, [mxp_cta_ic() => '{{ORTAK_CTA}}', mxp_kalip('yan-iletisim') => '{{ORTAK_YAN}}']);
}

function mxp_cta_ic(?string $html = null): string
{
	$h = $html ?? mxp_kalip('cta');
	$a = strpos($h, '>');
	$b = strrpos($h, '</section>');
	return $a === false || $b === false ? $h : substr($h, $a + 1, $b - $a - 1);
}

/** Kalıbın kaynağı; sayfa kalıplarında ortak kutular işaretli. */
function mxp_kaynak(string $part): string
{
	return isset(MXP_ORTAK[$part]) ? mxp_kalip($part) : mxp_ortak_isaretle(mxp_kalip($part));
}

/** Kayıtlı değişiklikler. Yalnız ortak parçalar ayarda, diğerleri sayfada durur. */
function mxp_degisen(string $part, ?int $id = null): array
{
	if (isset(MXP_ORTAK[$part])) {
		$o = get_option('mxp_ortak', []);
	} else {
		$id = $id ?? (is_front_page() || is_page() ? mxp_sayfa_id() : 0);
		$o = $id ? get_post_meta($id, '_mxp_yazi', true) : [];
	}
	return is_array($o) && isset($o[$part]) && is_array($o[$part]) ? $o[$part] : [];
}

add_filter('mxp_parca', function ($html, $part) {
	$html = (string) $html;
	$d = mxp_degisen($part);
	if (isset(MXP_ORTAK[$part])) {
		return $d ? mxp_uygula($html, $d) : $html;
	}
	$ortak = [];
	foreach (['cta' => '{{ORTAK_CTA}}', 'yan-iletisim' => '{{ORTAK_YAN}}'] as $p => $isaret) {
		if (mxp_degisen($p)) {
			$ortak[$isaret] = $p;
		}
	}
	if (! $d && ! $ortak) {
		return $html;
	}
	$html = mxp_ortak_isaretle($html);
	if ($d) {
		$html = mxp_uygula($html, $d);
	}
	$cta = mxp_uygula(mxp_kalip('cta'), mxp_degisen('cta'));
	return strtr($html, [
		'{{ORTAK_CTA}}' => mxp_cta_ic($cta),
		'{{ORTAK_YAN}}' => mxp_uygula(mxp_kalip('yan-iletisim'), mxp_degisen('yan-iletisim')),
	]);
}, 10, 2);

/* ------------------------------------------------------------------ kalıp okuma */

/** HTML'i konumlarıyla ağaca çevirir. Düğüm: t, cls, s, is, ie, e, c[]; yazı düğümü: t='#'. */
function mxp_agac(string $h): stdClass
{
	$root = (object) ['t' => '', 'cls' => '', 's' => 0, 'is' => 0, 'ie' => strlen($h), 'e' => strlen($h), 'c' => []];
	$yigin = [$root];
	preg_match_all('#<!--.*?-->|<(style|script|svg)\b.*?</\1>|<(/?)([a-z][a-z0-9]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>|[^<]+#is', $h, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
	foreach ($ms as $m) {
		[$ham, $s] = $m[0];
		$e = $s + strlen($ham);
		$ust = $yigin[count($yigin) - 1];
		if ($ham[0] !== '<') {
			$ust->c[] = (object) ['t' => '#', 's' => $s, 'e' => $e];
			continue;
		}
		if (strpos($ham, '<!--') === 0 || ($m[1][0] ?? '') !== '') {
			if (stripos($ham, '<svg') === 0) {
				$ust->c[] = (object) ['t' => 'svg', 'cls' => '', 's' => $s, 'is' => $e, 'ie' => $e, 'e' => $e, 'c' => []];
			}
			continue;
		}
		$t = strtolower($m[3][0]);
		if ($m[2][0] === '/') {
			for ($i = count($yigin) - 1; $i > 0; $i--) {
				if ($yigin[$i]->t === $t) {
					$yigin[$i]->ie = $s;
					$yigin[$i]->e = $e;
					$yigin = array_slice($yigin, 0, $i);
					break;
				}
			}
			continue;
		}
		$n = (object) ['t' => $t, 'cls' => trim((string) mxp_nit($ham, 'class')), 's' => $s, 'is' => $e, 'ie' => $e, 'e' => $e, 'c' => []];
		$ust->c[] = $n;
		if (! in_array($t, ['img', 'br', 'hr', 'input', 'source', 'wbr', 'meta', 'link'], true) && substr($ham, -2) !== '/>') {
			$yigin[] = $n;
		}
	}
	return $root;
}

function mxp_nit(string $tag, string $ad): ?string
{
	return preg_match('/\s' . preg_quote($ad, '/') . '="([^"]*)"/', $tag, $m) ? $m[1] : null;
}

/** İşaretler dışında okunur yazı var mı? */
function mxp_yazi_var(string $s): bool
{
	return (bool) preg_match('/[\p{L}\d]/u', html_entity_decode((string) preg_replace('/\{\{[^}]*\}\}/', '', $s), ENT_QUOTES, 'UTF-8'));
}

function mxp_duz(string $s): string
{
	return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($s, ENT_QUOTES, 'UTF-8')));
}

/** Etiketsiz okunur metin. */
function mxp_ic_yazi(string $h): string
{
	$h = (string) preg_replace('#<(style|script|svg)\b.*?</\1>#is', '', $h);
	return mxp_duz((string) preg_replace('/<[^>]+>/', ' ', $h));
}

/** Kapsam içinde tekrar etmeyen anahtar. */
function mxp_anahtar(array &$say, string $tur, string $deger): string
{
	$k = $tur . substr(md5($deger), 0, 8);
	$n = $say[$k] = ($say[$k] ?? 0) + 1;
	return $n > 1 ? $k . '-' . $n : $k;
}

/**
 * Düğümün içindeki düzenlenebilir öğeler.
 * tur: metin | zengin | gorsel | link | liste. Konumlar $h içindedir.
 */
function mxp_ogeler(stdClass $n, string $h, string $on, array &$say, array $ust = []): array
{
	$out = [];
	if ($n->t === 'nav' || in_array($n->t, ['svg', 'video', 'select', 'iframe'], true) || preg_match('/\b(modal|pop|burger|who-av)\b/', $n->cls)) {
		return $out;
	}
	if ($n->t === 'img') {
		$tag = substr($h, $n->s, $n->e - $n->s);
		$src = (string) mxp_nit($tag, 'src');
		$out[] = ['tur' => 'gorsel', 'k' => $on . mxp_anahtar($say, 'g', $src), 's' => $n->s, 'e' => $n->e, 'tag' => $tag, 'src' => $src, 'alt' => mxp_duz((string) mxp_nit($tag, 'alt')), 'ad' => 'Görsel'];
		return $out;
	}
	$zincir = array_merge($ust, [$n]);
	$yazili = false;
	$el = 0;
	$sade = true;
	foreach ($n->c as $c) {
		if ($c->t === '#') {
			$yazili = $yazili || mxp_yazi_var(substr($h, $c->s, $c->e - $c->s));
		} else {
			$el++;
			$sade = $sade && in_array($c->t, ['a', 'b', 'strong', 'em', 'i', 'br'], true);
		}
	}
	$ic = substr($h, $n->is, $n->ie - $n->is);
	if ($yazili && $el && $sade && ! preg_match('/\{\{(?!H\}\})/', (string) preg_replace('/href="[^"]*"/', '', $ic)) && ! preg_match('/<(svg|img)/', $ic) && $n->t !== 'a') {
		$out[] = ['tur' => 'zengin', 'k' => $on . mxp_anahtar($say, 'z', $ic), 's' => $n->is, 'e' => $n->ie, 'v' => trim($ic), 'ks' => $n->s, 'ke' => $n->e, 'ad' => mxp_oge_adi($n)];
		return $out;
	}
	$say_c = count($n->c);
	for ($i = 0; $i < $say_c; $i++) {
		$c = $n->c[$i];
		if ($c->t === '#') {
			$ham = substr($h, $c->s, $c->e - $c->s);
			if (! mxp_yazi_var($ham)) {
				continue;
			}
			$sol = strlen($ham) - strlen(ltrim($ham));
			$sag = strlen($ham) - strlen(rtrim($ham));
			$v = mxp_duz($ham);
			$sil = null;
			foreach (array_reverse($zincir) as $z) {
				if (! in_array($z->t, ['h1', 'h2', 'h3', 'h4', 'h5', 'p', 'span', 'small', 'b', 'strong', 'a', 'li', 'button', 'em'], true) || mxp_ic_yazi(substr($h, $z->is, $z->ie - $z->is)) !== $v) {
					break;
				}
				$sil = $z;
			}
			$out[] = ['tur' => 'metin', 'k' => $on . mxp_anahtar($say, 'm', $v), 's' => $c->s + $sol, 'e' => $c->e - $sag, 'v' => $v, 'ks' => $sil ? $sil->s : $c->s + $sol, 'ke' => $sil ? $sil->e : $c->e - $sag, 'ad' => mxp_oge_adi($n)];
			continue;
		}
		/* Aynı biçimde tekrar eden kardeşler: liste. */
		$liste = [$c];
		if (in_array($c->t, ['a', 'li', 'article', 'details', 'figure', 'span', 'div'], true) && ($c->cls !== '' || in_array($c->t, ['li', 'a', 'span'], true))) {
			for ($j = $i + 1; $j < $say_c; $j++) {
				$d = $n->c[$j];
				if ($d->t === '#' && trim(substr($h, $d->s, $d->e - $d->s)) === '') {
					continue;
				}
				if ($d->t !== $c->t || $d->cls !== $c->cls) {
					break;
				}
				$liste[] = $d;
				$son = $j;
			}
		}
		if (count($liste) > 1) {
			$lk = $on . mxp_anahtar($say, 'l', $c->t . '.' . $c->cls);
			$say2 = [];
			$kalem = [];
			$dolu = 0;
			foreach ($liste as $d) {
				$kaynak = substr($h, $d->s, $d->e - $d->s);
				$id = mxp_anahtar($say2, '', $kaynak);
				$kalem[$id] = $kaynak;
				$dolu += mxp_kalem($kaynak, $lk, $id) ? 1 : 0;
			}
			if ($dolu) {
				$aralar = [];
				for ($q = 1; $q < count($liste); $q++) {
					$aralar[] = substr($h, $liste[$q - 1]->e, $liste[$q]->s - $liste[$q - 1]->e);
				}
				$out[] = ['tur' => 'liste', 'k' => $lk, 's' => $liste[0]->s, 'e' => $liste[count($liste) - 1]->e, 'kalem' => $kalem, 'ara' => $aralar[0]];
				$i = $son;
				continue;
			}
		}
		$out = array_merge($out, mxp_ogeler($c, $h, $on, $say, $zincir));
	}
	if ($n->t === 'a') {
		$tag = substr($h, $n->s, $n->is - $n->s);
		$href = mxp_nit($tag, 'href');
		if ($href !== null && $href !== '#modal') {
			$p = $n->s + (int) strpos($tag, ' href="') + 7;
			$out[] = ['tur' => 'link', 'k' => $on . mxp_anahtar($say, 'b', $href), 's' => $p, 'e' => $p + strlen($href), 'v' => $href, 'ad' => 'Nereye gider', 'etiket' => (string) mxp_nit($tag, 'aria-label')];
		}
	}
	return $out;
}

/** Liste kaleminin (kartın, maddenin) öğeleri; konumlar kalemin kendi kaynağındadır. */
function mxp_kalem(string $kaynak, string $lk, string $id): array
{
	$say = [];
	return mxp_ogeler(mxp_agac($kaynak), $kaynak, $lk . '.' . $id . '.', $say);
}

function mxp_oge_adi(stdClass $n): string
{
	if (strpos(' ' . $n->cls . ' ', ' eyebrow ') !== false) {
		return 'Küçük üst yazı';
	}
	if (strpos(' ' . $n->cls . ' ', ' btn ') !== false || $n->t === 'button') {
		return 'Düğme yazısı';
	}
	$ad = ['h1' => 'Ana başlık', 'h2' => 'Bölüm başlığı', 'h3' => 'Başlık', 'h4' => 'Başlık', 'h5' => 'Başlık', 'p' => 'Metin', 'a' => 'Bağlantı yazısı', 'li' => 'Madde', 'small' => 'Küçük açıklama', 'b' => 'Kalın yazı'];
	return $ad[$n->t] ?? 'Yazı';
}

/** Kalıbın bölümleri: [k, ad, s, e, ogeler, slot[]]. */
function mxp_bolumler(string $h): array
{
	$kok = mxp_agac($h);
	foreach ($kok->c as $c) {
		if ($c->t === 'main') {
			$kok = $c;
			break;
		}
	}
	$out = [];
	$say = [];
	$sb = [];
	foreach ($kok->c as $c) {
		if ($c->t === '#' || $c->t === 'svg') {
			continue;
		}
		$og = mxp_ogeler($c, $h, '', $say);
		$ham = substr($h, $c->s, $c->e - $c->s);
		preg_match_all('/\{\{([A-Z0-9_]+)(?::[a-z0-9_-]+)?\}\}/', $ham, $m);
		$out[] = ['k' => mxp_anahtar($sb, 's', $c->t . '.' . $c->cls), 'ad' => mxp_bolum_adi($c, $ham), 's' => $c->s, 'e' => $c->e, 'ogeler' => $og, 'slot' => array_values(array_unique($m[1]))];
	}
	return $out;
}

function mxp_bolum_adi(stdClass $n, string $ham): string
{
	$ilk = strtok($n->cls, ' ');
	$ad = ['hero' => 'İlk ekran', 'pg-hero' => 'İlk ekran', 'ab-hero' => 'İlk ekran', 'pg-body' => 'Ana metin ve yan sütun', 'stories' => 'Yuvarlak kısa videolar', 'cta' => 'Sayfa sonundaki iletişim kutusu', 'mbar' => 'Telefonda ekranın altındaki düğmeler', 'top' => 'Üst alan', 'side-cta' => 'Yan iletişim kutusu', 'author' => 'Yazar kutusu', 'experts' => 'Uzmanlar'];
	if ($ilk !== false && isset($ad[$ilk])) {
		return $ad[$ilk];
	}
	if ($n->t === 'footer') {
		return 'Alt alan';
	}
	if (preg_match('#<h([1-4])[^>]*>(.*?)</h\1>#s', $ham, $m)) {
		$y = mxp_ic_yazi($m[2]);
		if ($y !== '' && strpos($y, '{{') === false) {
			return $y;
		}
	}
	return (string) (mxp_nit(substr($ham, 0, (int) strpos($ham, '>') + 1), 'aria-label') ?? 'Bölüm');
}

/* ------------------------------------------------------------------ uygulama */

function mxp_uygula(string $h, array $d): string
{
	if (! $d) {
		return $h;
	}
	$parca = [];
	foreach (mxp_bolumler($h) as $b) {
		if (! empty($d['gizli'][$b['k']])) {
			$parca[] = [$b['s'], $b['e'], ''];
			continue;
		}
		$parca = array_merge($parca, mxp_parcalar($b['ogeler'], $d));
	}
	return mxp_degistir($h, $parca);
}

/** @return array<int,array{0:int,1:int,2:string}> */
function mxp_parcalar(array $ogeler, array $d): array
{
	$out = [];
	$f = $d['f'] ?? [];
	foreach ($ogeler as $o) {
		if ($o['tur'] === 'liste') {
			$y = mxp_liste_yaz($o, $d);
			if ($y !== null) {
				$out[] = [$o['s'], $o['e'], $y];
			}
			continue;
		}
		if (! array_key_exists($o['k'], $f)) {
			continue;
		}
		$v = $f[$o['k']];
		switch ($o['tur']) {
			case 'metin':
			case 'zengin':
				$v = (string) $v;
				$out[] = trim($v) === '' ? [$o['ks'], $o['ke'], ''] : [$o['s'], $o['e'], $o['tur'] === 'metin' ? esc_html($v) : mxp_zengin_temizle($v)];
				break;
			case 'link':
				$out[] = [$o['s'], $o['e'], esc_attr((string) $v)];
				break;
			case 'gorsel':
				$y = mxp_gorsel_yaz($o, (array) $v);
				$out[] = [$o['s'], $o['e'], $y];
				break;
		}
	}
	return $out;
}

/** Sırası, sayısı ya da içeriği değişmiş liste; değişmemişse null. */
function mxp_liste_yaz(array $o, array $d): ?string
{
	$asil = array_map('strval', array_keys($o['kalem']));
	$sira = isset($d['l'][$o['k']]) ? array_map('strval', (array) $d['l'][$o['k']]) : $asil;
	$degisti = $sira !== $asil;
	$son = (string) end($o['kalem']);
	$out = [];
	foreach ($sira as $id) {
		$kaynak = $o['kalem'][$id] ?? (mxp_ek_mi($id) ? $son : null);
		if ($kaynak === null) {
			continue;
		}
		$yeni = mxp_degistir($kaynak, mxp_parcalar(mxp_kalem($kaynak, $o['k'], $id), $d));
		$degisti = $degisti || $yeni !== $kaynak;
		$out[] = $yeni;
	}
	return $degisti ? implode($o['ara'], $out) : null;
}

function mxp_ek_mi(string $id): bool
{
	return (bool) preg_match('/^yeni\d{1,6}$/', $id);
}

function mxp_degistir(string $h, array $parca): string
{
	usort($parca, static fn ($a, $b) => $a[0] <=> $b[0] ?: $b[1] <=> $a[1]);
	$out = '';
	$k = 0;
	foreach ($parca as [$s, $e, $y]) {
		if ($s < $k) {
			continue;
		}
		$out .= substr($h, $k, $s - $k) . $y;
		$k = $e;
	}
	return $out . substr($h, $k);
}

function mxp_zengin_temizle(string $v): string
{
	$v = wp_kses($v, ['a' => ['href' => [], 'class' => [], 'style' => [], 'target' => [], 'rel' => []], 'b' => [], 'strong' => [], 'em' => [], 'i' => [], 'br' => []]);
	return trim((string) preg_replace('/^(?:\s|<br ?\/?>)+|(?:\s|<br ?\/?>)+$/', '', $v));
}

/** Seçilen görselin yerine uygun boyu; kırpılmış boylar kullanılmaz. */
function mxp_gorsel_boy(int $id, int $gen): ?array
{
	$tam = wp_get_attachment_image_src($id, 'full');
	if (! $tam) {
		return null;
	}
	$sec = [$tam[0], (int) $tam[1], (int) $tam[2]];
	$meta = wp_get_attachment_metadata($id);
	if ($sec[1] && $sec[2] && is_array($meta)) {
		foreach ((array) ($meta['sizes'] ?? []) as $ad => $b) {
			$w = (int) $b['width'];
			$y = (int) $b['height'];
			if ($w >= $gen && $w < $sec[1] && $y && abs($w / $y - $tam[1] / $tam[2]) < .02) {
				$s = wp_get_attachment_image_src($id, $ad);
				if ($s) {
					$sec = [$s[0], $w, $y];
				}
			}
		}
	}
	return $sec;
}

function mxp_gorsel_yaz(array $o, array $v): string
{
	$tag = $o['tag'];
	if (array_key_exists('alt', $v)) {
		$alt = ' alt="' . esc_attr((string) $v['alt']) . '"';
		$tag = mxp_nit($tag, 'alt') === null ? substr($tag, 0, 4) . $alt . substr($tag, 4) : (string) preg_replace_callback('/\salt="[^"]*"/', static fn () => $alt, $tag, 1);
	}
	$id = (int) ($v['id'] ?? 0);
	$g = (int) mxp_nit($tag, 'width');
	$b = $id ? mxp_gorsel_boy($id, (int) ($g * 1.5)) : null;
	if (! $b) {
		return $tag;
	}
	$y = (int) mxp_nit($tag, 'height');
	$farkli = $g && $y && $b[1] && $b[2] && abs($g / $y - $b[1] / $b[2]) > .03;
	$tag = (string) preg_replace_callback('/\ssrc="[^"]*"/', static fn () => ' src="' . esc_url($b[0]) . '"', $tag, 1);
	if ($b[1] && $b[2]) {
		$tag = (string) preg_replace(['/\swidth="\d+"/', '/\sheight="\d+"/'], [' width="' . $b[1] . '"', ' height="' . $b[2] . '"'], $tag);
	}
	/* Oranı farklı fotoğraf kesilmez, kutusuna sığar. */
	return $farkli && strpos($tag, ' style=') === false ? (string) preg_replace('/>$/', ' style="object-fit:contain">', $tag) : $tag;
}

/* ------------------------------------------------------------------ ortak yazılar ve renkler */

function mxp_yazi_listesi(): array
{
	static $l = null;
	return $l = $l ?? require MXP_DIR . '/inc/yazilar.php';
}

/** Sayfa kalıpları dışındaki kısa yazılar (düz metin; kaçış çağıranda). */
function mxp_yazi(string $k): string
{
	static $o = null;
	if ($o === null) {
		$o = get_option('mxp_yazilar', []);
		$o = is_array($o) ? $o : [];
	}
	if (isset($o[$k]) && trim((string) $o[$k]) !== '') {
		return (string) $o[$k];
	}
	foreach (mxp_yazi_listesi() as $alanlar) {
		if (isset($alanlar[$k])) {
			return (string) $alanlar[$k][1];
		}
	}
	return '';
}

add_action('wp_head', function () {
	$css = '';
	foreach (['navy' => 'renk_ana', 'navy-2' => 'renk_ana2', 'ink' => 'renk_baslik', 'text' => 'renk_metin', 'wa' => 'renk_wa'] as $d => $k) {
		$r = mxp_yazi($k);
		if (preg_match('/^#[0-9a-f]{6}$/i', $r) && strtolower($r) !== strtolower((string) (mxp_yazi_listesi()['Renkler'][$k][1] ?? ''))) {
			$css .= '--' . $d . ':' . $r . ';';
		}
	}
	if ($css !== '') {
		echo '<style>:root{' . $css . "}</style>\n"; // phpcs:ignore
	}
}, 30);

/** Yazının temadaki hazır kapağı, yönetimden yeni bir öne çıkan görsel seçilene kadar geçerlidir. */
function mxp_hazir_kapak(int $id): bool
{
	$ilk = get_post_meta($id, '_mxp_ilk_gorsel', true);
	$su = (int) get_post_thumbnail_id($id);
	return $su === 0 || $ilk === '' || $su === (int) $ilk;
}

add_action('admin_init', function () {
	if (get_option('mxp_ilk_gorsel') === '1') {
		return;
	}
	foreach (get_posts(['post_type' => 'post', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'suppress_filters' => true]) as $id) {
		add_post_meta($id, '_mxp_ilk_gorsel', (int) get_post_thumbnail_id($id), true);
	}
	update_option('mxp_ilk_gorsel', '1', false);
});

if (is_admin()) {
	require MXP_DIR . '/inc/duzenle-ekran.php';
}

add_action('admin_bar_menu', function (WP_Admin_Bar $bar) {
	if (is_admin() || ! current_user_can('edit_pages')) {
		return;
	}
	$url = admin_url('admin.php?page=mxp-duzenle');
	if (is_front_page() || is_page()) {
		$url = add_query_arg('sayfa', mxp_sayfa_id(), $url);
	}
	$bar->add_node(['id' => 'mxp-duzenle', 'title' => is_front_page() || is_page() ? 'Bu sayfayı düzenle' : 'Site düzenle', 'href' => $url]);
	$bar->remove_node('edit');
	if (is_singular(['post', 'video'])) {
		$bar->add_node(['id' => 'edit', 'title' => 'Bu yazıyı düzenle', 'href' => get_edit_post_link(get_queried_object_id(), 'raw')]);
	}
}, 90);
