(function () {
	'use strict';
	var form = document.getElementById('dz-form');
	if (!form) { return; }
	var degisti = false, gonder = false;
	var durum = form.querySelector('.dz-durum');

	function isaretle() {
		degisti = true;
		if (durum) { durum.textContent = 'Kaydedilmemiş değişiklik var'; }
	}
	form.addEventListener('input', isaretle);
	form.addEventListener('change', isaretle);
	window.addEventListener('beforeunload', function (e) {
		if (degisti && !gonder) { e.preventDefault(); e.returnValue = ''; }
	});

	/* Kutular yazıya göre uzar. */
	function boy(t) { if (t.offsetParent) { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; } }
	function boylar(k) { k.querySelectorAll('.dz-a textarea:not([hidden])').forEach(boy); }
	form.addEventListener('input', function (e) { if (e.target.matches('.dz-a textarea')) { boy(e.target); } });
	form.querySelectorAll('details').forEach(function (d) { d.addEventListener('toggle', function () { boylar(d); }); });
	boylar(form);

	/* Kalın ve bağlantılı metin. */
	function aktar(ic) { ic.parentNode.querySelector('textarea').value = ic.innerHTML; }
	form.addEventListener('input', function (e) {
		if (e.target.classList.contains('dz-z-ic')) { aktar(e.target); }
	});
	form.addEventListener('keydown', function (e) {
		if (e.target.classList.contains('dz-z-ic') && e.key === 'Enter') { e.preventDefault(); document.execCommand('insertLineBreak'); }
	});
	form.addEventListener('paste', function (e) {
		var ic = e.target.closest('.dz-z-ic');
		if (!ic) { return; }
		e.preventDefault();
		document.execCommand('insertText', false, (e.clipboardData || window.clipboardData).getData('text/plain').replace(/\s+/g, ' '));
	});

	function sira(l) {
		l.querySelectorAll(':scope > .dz-l-ic > .dz-k').forEach(function (k) {
			k.querySelector(':scope > .dz-k-id').disabled = k.classList.contains('dz-yok');
		});
		isaretle();
	}

	form.addEventListener('mousedown', function (e) { if (e.target.closest('.dz-z-arac')) { e.preventDefault(); } });
	form.addEventListener('click', function (e) {
		var b = e.target.closest('button'), ic, k, l, y, kutu;
		if (e.target.closest('.dz-z-ic a')) { e.preventDefault(); return; }
		if (!b) { return; }
		if (b.dataset.z) {
			ic = b.closest('.dz-z').querySelector('.dz-z-ic');
			ic.focus();
			if (b.dataset.z === 'link') {
				if (!String(window.getSelection())) { window.alert('Önce bağlantı olacak kelimeleri seçin.'); return; }
				y = window.prompt('Bağlantının adresi (ör. /konya-cift-terapisi/ ya da https://...)', '/');
				if (!y) { return; }
				document.execCommand('createLink', false, y.charAt(0) === '/' ? '{{H}}' + y : y);
			} else {
				document.execCommand(b.dataset.z, false, null);
			}
			aktar(ic);
			isaretle();
		} else if (b.classList.contains('dz-g-sec')) {
			kutu = b.closest('.dz-g');
			var fr = window.wp.media({ title: 'Görsel seçin ya da yükleyin', library: { type: 'image' }, multiple: false, button: { text: 'Bu görseli kullan' } });
			fr.on('select', function () {
				var a = fr.state().get('selection').first().toJSON();
				kutu.querySelector('input[type=hidden]').value = a.id;
				kutu.querySelector('img').src = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
				kutu.querySelector('.dz-g-don').hidden = false;
				isaretle();
			});
			fr.open();
		} else if (b.classList.contains('dz-g-don')) {
			kutu = b.closest('.dz-g');
			kutu.querySelector('input[type=hidden]').value = 0;
			kutu.querySelector('img').src = kutu.querySelector('img').dataset.asil;
			b.hidden = true;
			isaretle();
		} else if (b.classList.contains('dz-sil')) {
			k = b.closest('.dz-k');
			l = k.closest('.dz-l');
			if (/^yeni/.test(k.querySelector(':scope > .dz-k-id').value)) { k.remove(); } else { b.textContent = k.classList.toggle('dz-yok') ? 'Geri getir' : 'Kaldır'; boylar(k); }
			sira(l);
		} else if (b.classList.contains('dz-yukari') || b.classList.contains('dz-asagi')) {
			k = b.closest('.dz-k');
			y = b.classList.contains('dz-yukari') ? k.previousElementSibling : k.nextElementSibling;
			if (y) {
				k.parentNode.insertBefore(k, b.classList.contains('dz-yukari') ? y : y.nextElementSibling);
				b.focus();
				sira(k.closest('.dz-l'));
			}
		} else if (b.classList.contains('dz-l-ekle')) {
			l = b.closest('.dz-l');
			y = 1;
			l.querySelectorAll(':scope > .dz-l-ic > .dz-k > .dz-k-id').forEach(function (i) { var m = /^yeni(\d+)$/.exec(i.value); if (m) { y = Math.max(y, +m[1] + 1); } });
			kutu = document.createElement('div');
			kutu.innerHTML = l.querySelector(':scope > template').innerHTML.replace(/YENIKALEM/g, 'yeni' + y);
			kutu.querySelectorAll('[id^="o-"]').forEach(function (x) { x.id = x.id + '-y' + y; });
			kutu.querySelectorAll('label[for]').forEach(function (x) { x.htmlFor = x.htmlFor.replace(/-i$/, '-i-y' + y); });
			k = kutu.firstElementChild;
			l.querySelector(':scope > .dz-l-ic').appendChild(k);
			boylar(k);
			sira(l);
			k.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
			ic = k.querySelector('.dz-k-ic input[type=text],.dz-k-ic textarea:not([hidden]),.dz-z-ic');
			if (ic) { ic.focus(); }
		} else if (b.dataset.renk) {
			b.parentNode.querySelector('input').value = b.dataset.renk;
			isaretle();
		} else if (b.classList.contains('dz-sifirla')) {
			if (!window.confirm('Bu bölümde yaptığınız bütün değişiklikler silinecek. Devam edilsin mi?')) { e.preventDefault(); }
		} else if (b.classList.contains('dz-geri')) {
			if (!window.confirm('Bu sayfadaki son kayıt geri alınacak. Ana metin bunun dışındadır. Devam edilsin mi?')) { e.preventDefault(); }
		}
	});
	/* Kart başlığı yazıldıkça güncellenir. */
	form.addEventListener('input', function (e) {
		var k = e.target.closest('.dz-k'), ilk;
		if (!k) { return; }
		ilk = k.querySelector('.dz-metin input,.dz-metin textarea');
		if (ilk === e.target) { k.querySelector('.dz-k-ust b').textContent = ilk.value; }
	});

	/* Ana metin yalnız dokunulduysa kaydedilir. */
	var bayrak = document.getElementById('dz-icerik-degisti'), alan = document.getElementById('dz_icerik');
	if (bayrak && alan) {
		alan.addEventListener('input', function () { bayrak.value = '1'; });
		if (window.jQuery) {
			window.jQuery(document).on('tinymce-editor-init', function (o, ed) {
				if (ed.id === 'dz_icerik') { ed.on('change input undo redo keyup', function () { if (ed.isDirty()) { bayrak.value = '1'; isaretle(); } }); }
			});
		}
	}
	form.addEventListener('submit', function () {
		gonder = true;
		if (window.tinymce && window.tinymce.get('dz_icerik') && !window.tinymce.get('dz_icerik').isHidden()) { window.tinymce.get('dz_icerik').save(); }
	});

	/* Aramadan gelen alanı aç ve göster. */
	function git() {
		var h = location.hash.slice(1), el = h && document.getElementById(h), d;
		if (!el) { return; }
		for (d = el; d; d = d.parentElement) { if (d.tagName === 'DETAILS') { d.open = true; } }
		setTimeout(function () { el.scrollIntoView({ block: el.tagName === 'DETAILS' ? 'start' : 'center' }); el.classList.add('dz-bul'); setTimeout(function () { el.classList.remove('dz-bul'); }, 2500); }, 60);
	}
	window.addEventListener('hashchange', git);
	git();

	var hepsi = document.getElementById('dz-hepsi'), suz = document.getElementById('dz-suz');
	function kutular() { return form.querySelectorAll('.dz-b'); }
	if (hepsi) {
		hepsi.addEventListener('click', function () {
			var ac = hepsi.textContent === 'Hepsini aç';
			kutular().forEach(function (d) { d.open = ac; });
			hepsi.textContent = ac ? 'Hepsini kapat' : 'Hepsini aç';
		});
	}
	function kucuk(s) { return s.toLocaleLowerCase('tr'); }
	if (suz) {
		suz.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
		suz.addEventListener('input', function () {
			var q = kucuk(suz.value.trim());
			kutular().forEach(function (d) {
				var y = kucuk(d.textContent);
				d.querySelectorAll('input[type=text],.mxp-qa input,input.widefat').forEach(function (i) { y += ' ' + kucuk(i.value); });
				var var_ = q.length < 2 || y.indexOf(q) > -1;
				d.hidden = !var_;
				if (q.length > 1) { d.open = var_; }
				d.querySelectorAll('.dz-a').forEach(function (a) {
					var i = a.querySelector('input[type=text],textarea');
					a.classList.toggle('dz-bul', q.length > 1 && !!i && kucuk(i.value).indexOf(q) > -1);
				});
			});
		});
	}
})();
