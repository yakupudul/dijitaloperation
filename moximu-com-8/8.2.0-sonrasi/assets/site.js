/* Moximu - Klinik Danışmanlığı: ortak davranışlar */
(function () {
  'use strict';

  const D = document;
  const V = window.MXV || { f: null, h: {}, b: {}, ic: {} };
  const $ = (s, r) => (r || D).querySelector(s);
  const $$ = (s, r) => [...(r || D).querySelectorAll(s)];
  const sakin = matchMedia('(prefers-reduced-motion:reduce)').matches;

  const e = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const nf = (n) => Math.round(n).toLocaleString('tr-TR');
  const tl = (n) => (n === null || n === undefined ? 'Size özel' : n ? nf(n) + '\u00a0₺' : 'Ücretsiz');
  const ic = (k) => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true">' + (V.ic[k] || '') + '</svg>';
  const kucuk = (s) => String(s).toLocaleLowerCase('tr');
  const kes = { ç: 'c', ğ: 'g', ı: 'i', ö: 'o', ş: 's', ü: 'u', â: 'a', î: 'i', û: 'u' };
  const nr = (s) => kucuk(s).replace(/[çğıöşüâîû]/g, (c) => kes[c]).replace(/[^a-z0-9]+/g, ' ').trim();
  const veri = (ad) => {
    const k = D.getElementById('v-' + ad);
    try { return k ? JSON.parse(k.textContent) : null; } catch (x) { return null; }
  };

  /* Ziyaretçinin seçimleri yalnız kendi tarayıcısında durur. */
  const S = Object.assign({ ad: '', br: '', il: '', plan: [], alti: false, liste: {}, oku: {}, q: { t: 0, d: 0 } }, (() => {
    try { return JSON.parse(localStorage.getItem('moximu') || '{}'); } catch (x) { return {}; }
  })());
  const kaydet = () => {
    try { localStorage.setItem('moximu', JSON.stringify(S)); } catch (x) { /* gizli pencere */ }
  };
  S.plan = S.plan.filter((k) => V.h[k]);
  const fiyatli = !!V.f; // tutarlar yalnız Fiyatlar sayfasında gelir

  /* ---- Fiyat ve WhatsApp mesajı ---- */
  // 6 aylık plandaki site hediyesi, SEO ile harita kaydı birlikte alındığında geçer.
  const hediyeli = (p) => S.alti && !!V.k && (['p1', 'p2', 'p3'].some((k) => p.includes(k)) || (p.includes('seo') && p.includes('gbp')));
  const tutar = (k, p) => {
    const f = V.f;
    if (p.includes('seo')) {
      if (k === 'gbp') return f.harita_ek;
      if (k === 'ads') return f.ads_paket;
      if (k === 'meta') return f.meta_paket;
    }
    if (k === 'web' && hediyeli(p)) return 0;
    return V.h[k].f;
  };
  const toplam = (p) => {
    let ay = 0, tek = 0;
    p.forEach((k) => { V.h[k].bi === '/ay' ? ay += tutar(k, p) || 0 : tek += tutar(k, p) || 0; });
    return { ay, tek };
  };
  const mesaj = (p, br) => {
    const t = fiyatli ? toplam(p) : {};
    const isaret = (x) => '<mark>' + e(x) + '</mark>';
    const kim = S.ad ? isaret(S.ad) : br && V.b[br] ? isaret(V.b[br][1]) : 'kliniğim';
    let m = 'Merhaba, ' + kim + ' için yazıyorum. ';
    if (!p.length) return m + 'Nereden başlamamız gerektiğini konuşmak istiyorum.';
    m += isaret(p.map((k) => V.h[k].a).join(', ')) + ' hakkında bilgi almak istiyorum.';
    if (t.ay || t.tek) m += ' Sitede gördüğüm tutar ' + isaret([t.ay ? tl(t.ay) + '/ay' : '', t.tek ? tl(t.tek) + ' tek sefer' : ''].filter(Boolean).join(' ve ')) + ' + KDV.';
    return m + (S.alti && V.k ? ' 6 aylık planla başlamak istiyorum.' : '');
  };
  const duz = (h) => { const k = D.createElement('div'); k.innerHTML = h; return k.textContent; };
  const waAdres = (metin) => 'https://wa.me/' + V.wa + '?text=' + encodeURIComponent(metin);

  /* ---- Bildirim ve kopyalama ---- */
  let bz;
  const bildir = (m, dugme, f) => {
    const t = $('#toast');
    if (!t) return;
    t.innerHTML = '<span>' + e(m) + '</span>' + (dugme ? '<button type="button">' + e(dugme) + '</button>' : '');
    if (dugme) $('button', t).onclick = () => { f(); t.classList.remove('on'); };
    t.classList.add('on');
    clearTimeout(bz);
    bz = setTimeout(() => t.classList.remove('on'), 4200);
  };
  const kopyala = async (metin) => {
    try { await navigator.clipboard.writeText(metin); } catch (x) {
      const a = D.createElement('textarea');
      a.value = metin;
      D.body.append(a);
      a.select();
      D.execCommand('copy');
      a.remove();
    }
    bildir('Kopyalandı');
  };
  const kaydir = (hedef, aniden) => {
    const t = typeof hedef === 'string' ? D.getElementById(hedef) : hedef;
    if (t) scrollTo({ top: t.getBoundingClientRect().top + scrollY - 76, behavior: aniden || sakin ? 'auto' : 'smooth' });
  };

  /* ---- Açılır liste ---- */
  const ddListe = (k) => k._l || (k._l = JSON.parse(k.dataset.l || '[]'));
  const ddKapat = () => $$('.dd.op').forEach((k) => { k.classList.remove('op'); $('button', k).setAttribute('aria-expanded', 'false'); });
  const ddSec = (k, v, sessiz) => {
    if (!k) return;
    const s = ddListe(k).find((x) => x[0] === String(v)) || ['', ''];
    k.classList.toggle('set', s[0] !== '');
    k.dataset.v = s[0];
    $('button span', k).textContent = s[0] === '' ? k.dataset.ad : s[1];
    if (!sessiz) k.dispatchEvent(new CustomEvent('sec', { bubbles: true, detail: s[0] }));
  };
  const ddAc = (k) => {
    const acik = k.classList.contains('op');
    ddKapat();
    if (acik) return;
    let m = $('.mn', k);
    if (!m) { m = D.createElement('div'); m.className = 'mn'; k.append(m); }
    const L = ddListe(k);
    m.innerHTML = (L.length > 12 ? '<label class="q">' + ic('ara') + '<input placeholder="Yazıp seçin" aria-label="Listede arayın" autocomplete="off"></label>' : '') + '<div class="l" role="listbox"></div>';
    const ciz = (q) => {
      const n = nr(q || '');
      const R = L.filter((x) => !n || nr(x[1]).includes(n)).sort((a, b) => (n ? nr(b[1]).startsWith(n) - nr(a[1]).startsWith(n) : 0));
      $('.l', m).innerHTML = R.map((x) => '<button type="button" role="option" data-v="' + e(x[0]) + '">' + e(x[1]) + (x[2] != null ? '<small>' + x[2] + '</small>' : '') + '</button>').join('') || '<p class="s14 bos">Sonuç yok</p>';
    };
    ciz();
    k.classList.add('op');
    $('button', k).setAttribute('aria-expanded', 'true');
    const i = $('.q input', m);
    if (i) {
      i.oninput = () => ciz(i.value);
      if (innerWidth > 700) i.focus();
      i.onkeydown = (x) => { if (x.key === 'Enter') { x.preventDefault(); $('.l button', m)?.click(); } };
    }
    $('.l', m).onclick = (x) => {
      const b = x.target.closest('[data-v]');
      if (b) { ddKapat(); ddSec(k, b.dataset.v); }
    };
  };
  const ddKur = (id, ad, L, simge) => '<div class="dd" id="' + id + '" data-ad="' + e(ad) + '" data-l="' + e(JSON.stringify(L)) + '"><button type="button" data-dd aria-haspopup="listbox" aria-expanded="false">' + (simge ? ic(simge) : '') + '<span>' + e(ad) + '</span>' + ic('asa') + '</button></div>';

  /* ---- Üst menü ---- */
  let menuZaman, menuYeni = false;
  const menuKapat = () => {
    $$('[data-mg]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
    $$('.mgp.on').forEach((p) => p.classList.remove('on'));
  };
  const menuAc = (k) => {
    $$('[data-mg]').forEach((b) => b.setAttribute('aria-expanded', String(b.dataset.mg === k)));
    $$('.mgp').forEach((p) => p.classList.toggle('on', p.dataset.p === k));
  };
  const ust = $('.hd');
  if (ust) {
    ust.addEventListener('pointerover', (x) => {
      if (x.pointerType === 'touch') return;
      const b = x.target.closest('[data-mg]');
      clearTimeout(menuZaman);
      if (b) menuZaman = setTimeout(() => { menuYeni = true; menuAc(b.dataset.mg); setTimeout(() => { menuYeni = false; }, 350); }, 90);
      else if (!x.target.closest('#mega')) menuZaman = setTimeout(menuKapat, 180);
    });
    ust.addEventListener('pointerleave', (x) => {
      if (x.pointerType === 'touch') return;
      clearTimeout(menuZaman);
      menuZaman = setTimeout(menuKapat, 220);
    });
  }

  /* ---- Kampanya şeridi süresi dolunca kalkar ---- */
  const serit = $('#ks');
  if (serit && Date.now() / 1000 > +serit.dataset.son) serit.remove();

  /* ---- Ana sayfada hastanın yolu: arıyor, buluyor, yazıyor ---- */
  const yol = $('#yol .hyk');
  if (yol && !sakin) {
    const L = [
      ['ara', 'Google’da arıyor', 'implant kadıköy', 'Sizi buluyor', 'Diş kliniği, Kadıköy', 'Merhaba, implant muayenesi için randevu almak istiyorum.'],
      ['yz', 'Yapay zekâya soruyor', 'ankara’da burun estetiği için kime gideyim', 'Yanıtta siz varsınız', 'Estetik cerrahi, Ankara', 'Merhaba, muayene için hangi günler uygun?'],
      ['igne', 'Haritada arıyor', 'yakınımdaki psikolog', 'Haritada siz varsınız', 'Psikolog, Bornova', 'Merhaba, ilk görüşme için bu hafta yeriniz var mı?'],
      ['dunya', 'İngiltere’den arıyor', 'dental clinic istanbul', 'Sizi buluyor', 'Diş kliniği, İstanbul', 'Hello, I would like to get information about dental implants.'],
      ['dunya', 'Almanya’dan arıyor', 'haartransplantation istanbul', 'Sizi buluyor', 'Saç ekimi, İstanbul', 'Hallo, ich interessiere mich für eine Haartransplantation.'],
    ];
    let n = 0, a = 0;
    const ciz = () => {
      const [simge, s1, q, s2, yer, m] = L[n];
      const [t, i, u, w] = [['ara', simge, s1, q], ['bul', 'igne', s2, (S.ad || 'Kliniğiniz') + ', ' + yer], ['yaz', 'wa', 'Size yazıyor', m]][a];
      yol.className = 'hyk ' + t;
      yol.innerHTML = '<i>' + ic(i) + '</i><p><small>' + u + '</small>' + e(w) + '</p>';
      setTimeout(() => {
        yol.classList.add('git');
        setTimeout(() => { if (++a > 2) { a = 0; n = (n + 1) % L.length; } ciz(); }, 220);
      }, a === 2 ? 4200 : 2600);
    };
    ciz();
  }

  /* ---- Arama örneği: şehir, ilçe ve arama seçilir, üç yerdeki görünüm çizilir ---- */
  const ILL = {};
  const ilVeri = (s) => ILL[s] || (ILL[s] = fetch(V.tema + 'il/' + s + '.json').then((r) => { if (!r.ok) throw new Error(r.status); return r.json(); }));
  const ekDe = (s) => {
    const l = kucuk(s), u = (l.match(/[aeıioöuü]/g) || ['e']).pop(), kalin = 'aıou'.includes(u);
    if (/(oğlu|burnu|adası|başı|suyu|hisarı|pazarı|kapısı|eli)$/.test(l) && !/^(kocaeli|tunceli)$/.test(l)) return s + '’n' + (kalin ? 'da' : 'de');
    return s + '’' + ('fstkçşhp'.includes(l.slice(-1)) ? 't' : 'd') + (kalin ? 'a' : 'e');
  };
  const haritaKucuk = (il, ilce) => {
    const [x, y, w, h] = il.v, m = Math.max(w, h) * 1.1, d = il.d.find((q) => q[0] === ilce);
    return '<svg class="mh" width="316" height="316" viewBox="' + [x + w / 2 - m / 2, y + h / 2 - m / 2, m, m].map((q) => q.toFixed(1)).join(' ') + '" aria-hidden="true">'
      + il.d.map((q) => (q[1] ? '<path class="' + (q[0] === ilce ? 'y' : 'z') + '" d="' + q[1] + '"/>' : '')).join('')
      + (d ? '<circle class="n" cx="' + d[2] + '" cy="' + d[3] + '" r="' + (m * 0.022).toFixed(2) + '"/>' : '') + '</svg>';
  };
  const arama = $('#arama');
  if (arama) {
    const b = arama.dataset.b, yab = b === 'tur';
    let il = null, ilce = '', q = $('[data-sz]', arama)?.textContent || '', yz;
    const yazdir = () => {
      const k = $('#gor [data-yz]');
      if (!k || sakin) return;
      const t = k.dataset.yz;
      let i = 0;
      k.textContent = '';
      clearInterval(yz);
      yz = setInterval(() => { k.textContent = t.slice(0, ++i); if (i >= t.length) clearInterval(yz); }, 34);
    };
    const ciz = () => {
      const ad = S.ad || 'Kliniğiniz', sehir = il ? il.a : 'İstanbul', semt = il ? (ilce && ilce !== 'Merkez' ? ilce : '') : 'Kadıköy', yer = semt || sehir;
      const yalin = q.replace(/^yakınımdaki /, ''), yakin = q !== yalin;
      const tam = yab || yakin || !il ? q : kucuk(yer) + ' ' + q;
      const baslik = yalin.charAt(0).toLocaleUpperCase(yab ? 'en' : 'tr') + yalin.slice(1);
      const tedavi = /tedavi|kaplama|implant|plak|çekim|esteti|lipo|germe|epilasyon|ekimi|takibi|ultrason|terapi|beslen/i.test(q);
      const m = yab ? 'Treatments, doctors, opening hours and how to reach ' + ad + ' in ' + sehir + '.'
        : tedavi ? baslik + ' hakkında bilgi, muayene ve iyileşme süreci, sık sorulan sorular. ' + ekDe(yer) + ' ' + ad + '.'
          : 'Hekimler, hizmetler, çalışma saatleri ve ulaşım. ' + ekDe(yer) + ' ' + ad + '.';
      const soru = yab ? baslik + ', which clinic should I contact?' : ekDe(yer) + ' ' + yalin + ' için kime gideyim?';
      const cevap = yab ? '<b>' + e(ad) + '</b> in ' + e(sehir) + ' offers this treatment. The website lists its doctors, the steps and the length of stay.'
        : e(ekDe(yer)) + ' <b>' + e(ad) + '</b> bu alanda hizmet veriyor. Sitesinde ' + (/psi|diyet|fizyo/.test(b) ? 'uzmanları, çalışma alanları ve görüşme' : 'hekimleri, tedavinin aşamaları ve çalışma') + ' saatleri yer alıyor.';
      const tur = (V.b[b] || [])[2] || 'klinik';
      const eski = $('#gor .hrt2');
      $('#gor').innerHTML = '<div class="go gir"><div class="gk"><span class="ey">Örnek görünüm</span><div class="q">' + ic('ara') + '<span data-yz="' + e(tam) + '">' + e(tam) + '</span></div>'
        + '<div class="gs"><div class="u">Web siteniz › ' + nr(yalin).replace(/ /g, '-') + '</div><div class="h">' + e(baslik) + (yab ? '' : ', ' + e(yer)) + ' | ' + e(ad) + '</div><p>' + e(m) + '</p></div>'
        + '<div class="yzk"><p class="sr2">' + e(soru) + '</p><p class="cv2"><i>' + ic('yz') + '</i><span>' + cevap + '</span></p></div></div>'
        + '<div class="gk gh"><div class="hrt2">' + (il ? haritaKucuk(il, ilce) : eski ? eski.innerHTML : '') + '</div>'
        + '<div class="bd"><b>' + e(ad) + '</b><p class="s14">' + e(tur.charAt(0).toLocaleUpperCase('tr') + tur.slice(1)) + ', ' + e([semt, sehir].filter(Boolean).join(', ')) + '</p><div class="ax"><span>Yol tarifi</span><span>Web sitesi</span></div></div></div></div>';
      yazdir();
    };
    arama.addEventListener('click', (x) => {
      const d = x.target.closest('[data-sz]');
      if (!d) return;
      $$('[data-sz]', arama).forEach((z) => z.setAttribute('aria-pressed', String(z === d)));
      q = d.textContent;
      ciz();
    });
    arama.addEventListener('sec', (x) => {
      if (x.target.id === 'ddil') {
        ilce = '';
        $('#ddilc').innerHTML = '';
        if (!x.detail) { il = null; return ciz(); }
        ilVeri(x.detail).then((v) => {
          il = v;
          $('#ddilc').innerHTML = ddKur('ddilce', 'İlçeniz', [['', 'Tüm ilçeler']].concat(v.d.map((z) => z[0]).sort((a, c) => a.localeCompare(c, 'tr')).map((z) => [z, z === 'Merkez' ? v.a + ' merkez' : z])));
          ciz();
        }).catch(() => bildir('Harita yüklenemedi, yeniden deneyin'));
      } else if (x.target.id === 'ddilce') { ilce = x.detail; ciz(); }
    });
  }

  /* ---- Şehir sayfası: ilçeye göre gerçek aramalar ---- */
  const sca = $('#sca1');
  if (sca) {
    const AD = { dis: 'diş kliniği', psi: 'psikolog', diyet: 'diyetisyen', estetik: 'estetik' };
    let b = sca.dataset.b, ilce = $('#scm .sec', sca)?.dataset.ilc || '';
    const tam = (il, x) => (x === 'Merkez' ? il.a + ' merkez' : x);
    const ciz = (il) => {
      const s = il.s[b] || {}, L = s[ilce] || [], K = Object.keys(s).sort((x, y) => x.localeCompare(y, 'tr'));
      $$('#scm path').forEach((p) => {
        p.classList.toggle('sec', p.dataset.ilc === ilce);
        p.classList.toggle('var', !!s[p.dataset.ilc]);
      });
      $('.scl h3', sca).textContent = tam(il, ilce);
      let u = $('.scl ul', sca) || $('.scl .scb', sca);
      const yeni = D.createElement(L.length ? 'ul' : 'p');
      if (L.length) yeni.innerHTML = L.slice(0, 7).map((q) => '<li>' + ic('ara') + e(q) + '</li>').join('');
      else {
        yeni.className = 'scb';
        yeni.textContent = 'Google bu ilçe için ' + AD[b] + ' önerisi göstermiyor. Buradaki hastalar çoğunlukla “' + kucuk(il.a) + ' ' + AD[b] + '” ya da komşu ilçenin adını yazıyor.';
      }
      u.replaceWith(yeni);
      const dd = $('#dilc');
      if (dd) {
        dd._l = K.map((x) => [x, tam(il, x), s[x].length]);
        ddSec(dd, s[ilce] ? ilce : '', true);
      }
      const say = $('.scl .s14 b', sca);
      if (say) say.textContent = K.length;
    };
    const taz = () => ilVeri(sca.dataset.il).then(ciz).catch(() => bildir('Liste yüklenemedi, yeniden deneyin'));
    sca.addEventListener('click', (x) => {
      const k = x.target.closest('[data-scb]'), p = x.target.closest('path[data-ilc]');
      if (k) { b = k.dataset.scb; $$('[data-scb]', sca).forEach((z) => z.setAttribute('aria-pressed', String(z === k))); taz(); } else if (p) { ilce = p.dataset.ilc; taz(); }
    });
    sca.addEventListener('sec', (x) => { if (x.target.id === 'dilc' && x.detail) { ilce = x.detail; taz(); } });
  }

  /* ---- Sayfa içindeki işaretlenen maddeler ---- */
  $$('.tkl [data-tk]').forEach((b) => {
    const L = S.liste[b.dataset.tk] || {};
    b.setAttribute('aria-pressed', String(!!L[b.dataset.i]));
    b.addEventListener('click', () => {
      const A = S.liste[b.dataset.tk] || (S.liste[b.dataset.tk] = {});
      A[b.dataset.i] = !A[b.dataset.i];
      b.setAttribute('aria-pressed', String(!!A[b.dataset.i]));
      kaydet();
    });
  });

  /* ---- 81 il listesi ---- */
  const ils = $('#ils');
  if (ils) {
    $('.ilf input', ils).addEventListener('input', (x) => {
      const n = nr(x.target.value);
      let var_ = 0;
      $$('.ilb', ils).forEach((g) => {
        let gor = 0;
        $$('a[data-q]', g).forEach((a) => { const v = !n || nr(a.dataset.q).startsWith(n) || nr(a.dataset.q).includes(' ' + n); a.hidden = !v; gor += v; });
        g.hidden = !gor;
        var_ += gor;
      });
      $('.ilyok', ils).hidden = var_ > 0;
    });
  }

  /* ---- Mesaj kutusu, plan ve alttaki çubuk ---- */
  const kutu = $('#ask');
  const kutuTaz = () => {
    if (kutu) {
      const kis = kutu.classList.contains('kis');
      if (!kis) {
        const p = S.plan, t = fiyatli ? toplam(p) : {};
        $$('[data-plan]', kutu).forEach((b) => b.setAttribute('aria-pressed', String(p.includes(b.dataset.plan))));
        $('.top', kutu)?.remove();
        if (p.length && fiyatli) {
          $('.oz', kutu).insertAdjacentHTML('afterend', '<div class="top">' + p.map((k) => {
            const f = tutar(k, p), ilk = V.h[k].f;
            return '<div><span>' + e(V.h[k].a) + '</span><i>' + (f !== ilk ? '<s>' + tl(ilk) + '</s>' : '') + (k === 'web' && f === 0 ? 'Hediye' : tl(f)) + '</i></div>';
          }).join('') + '<div class="to"><span>' + (t.ay ? 'Aylık toplam' : 'Toplam') + '</span><i>' + (t.ay || t.tek ? tl(t.ay || t.tek) : 'Size özel') + '</i></div>' + (t.ay && t.tek ? '<div><span>Tek sefer</span><i>' + tl(t.tek) + '</i></div>' : '')
            + (t.ay && S.alti && V.k ? '<div><span>6 aylık plan, tek fatura</span><i>' + tl(t.ay * 6) + '</i></div><p>Taksit seçenekleri vardır.</p>' : '') + '</div>');
        }
        const m = mesaj(p, S.br);
        $('.ms', kutu).innerHTML = m;
        $('a.b.full', kutu).href = waAdres(duz(m));
      } else if (S.ad) {
        const a = $('a.b.full', kutu);
        a._ilk = a._ilk || decodeURIComponent(a.href.split('text=')[1] || '');
        a.href = waAdres(a._ilk.replace(/^Merhaba, .*? için yazıyorum\./, 'Merhaba, ' + S.ad + ' için yazıyorum.'));
      }
    }
    $$('[data-plan].b').forEach((b) => {
      const v = S.plan.includes(b.dataset.plan);
      b.setAttribute('aria-pressed', String(v));
      b.classList.toggle('o', !v);
      b.innerHTML = ic(v ? 'ok' : 'arti') + '<span>' + (v ? 'Eklendi' : 'Ekle') + '</span>';
    });
    $$('[data-hep]').forEach((b) => {
      const v = b.dataset.hep.split(',').every((k) => S.plan.includes(k));
      b.innerHTML = ic(v ? 'ok' : 'arti') + '<span>' + (v ? 'Hepsi eklendi' : 'Hepsini ekle') + '</span>';
    });
    const t = $('#tray'), n = S.plan.length;
    if (t) {
      const goster = n > 0 && !kutu && !!$('[data-plan]');
      t.classList.toggle('on', goster);
      if (goster) {
        const p = fiyatli ? toplam(S.plan) : {};
        t.innerHTML = '<span><b>' + (n === 1 ? e(V.h[S.plan[0]].a) : n + ' hizmet seçtiniz') + '</b><small>' + (fiyatli ? ([p.ay ? tl(p.ay) + '/ay' : '', p.tek ? tl(p.tek) + ' tek sefer' : ''].filter(Boolean).join(' ve ') || 'Size özel') + ' + KDV' : 'Mesajınız hazır') + '</small></span><a class="b k wa" target="_blank" rel="noopener">' + ic('wa') + 'Gönderin</a>';
        $('a', t).href = waAdres(duz(mesaj(S.plan, S.br)));
      }
    }
  };
  const planla = (k, ac) => {
    const v = ac ?? !S.plan.includes(k);
    const cik = (L) => { S.plan = S.plan.filter((x) => !L.includes(x)); };
    if (v && !S.plan.includes(k)) {
      if (k === 'p1') cik(['seo', 'gbp', 'p2']);
      if (k === 'p2') cik(['seo', 'gbp', 'ads', 'meta', 'p1']);
      if (k === 'seo' || k === 'gbp') cik(['p1', 'p2']);
      if (k === 'ads' || k === 'meta') cik(['p2']);
      S.plan.push(k);
    } else if (!v) cik([k]);
    kaydet();
    D.dispatchEvent(new CustomEvent('plan'));
  };
  D.addEventListener('plan', kutuTaz);
  $$('[data-ad]').forEach((i) => {
    if (i.nodeName !== 'INPUT') return;
    i.value = S.ad;
    i.addEventListener('input', () => { S.ad = i.value.trim(); kaydet(); kutuTaz(); });
  });

  /* ---- Fiyat sayfası süzgeçleri ---- */
  const fiyat = $('[data-fiyat]');
  if (fiyat) {
    const oneri = JSON.parse(fiyat.dataset.fiyat), kap = $('#hl'), ilk = [...kap.children], bas = $('#hh');
    let tur = '', br = '';
    const ciz = () => {
      kap.append(...ilk);
      const on = br && !tur ? oneri[br][1] : [];
      const ob = $('[data-oneri]', kap);
      bas.textContent = br ? oneri[br][0] + ' için fiyatlar' : bas.dataset.h1;
      ob.hidden = !on.length;
      if (on.length) {
        ob.textContent = oneri[br][0] + ' için önce bunlar';
        ob.after(...on.map((k) => $('.rw[data-hz="' + k + '"]', kap)).filter(Boolean));
      }
      $$('.rw', kap).forEach((r) => { r.hidden = !!tur && r.dataset.g !== tur; });
      $$('[data-grup]', kap).forEach((h) => {
        h.hidden = tur ? h.dataset.grup !== tur : !$$('.rw[data-g="' + h.dataset.grup + '"]', kap).some((r) => !on.includes(r.dataset.hz));
      });
      $$('[data-fi]', kap).forEach((f) => {
        const k = f.dataset.fi;
        f._ilk = f._ilk || f.innerHTML;
        const t = tutar(k, S.plan.includes(k) ? S.plan : S.plan.concat(k));
        if (t !== V.h[k].f) f.innerHTML = '<s>' + tl(V.h[k].f) + '</s>' + (k === 'web' ? 'Hediye<small>6 aylık pakette</small>' : tl(t) + '<small>aylık, SEO ile</small>');
        else f.innerHTML = k === 'web' && S.alti && V.k ? tl(t) + '<small>paketle birlikte hediye</small>' : f._ilk;
      });
    };
    fiyat.addEventListener('sec', (x) => {
      if (x.target.id === 'f-tur') tur = x.detail;
      else { br = x.detail; S.br = br; kaydet(); kutuTaz(); }
      ciz();
    });
    D.addEventListener('plan', ciz);
    const u = new URLSearchParams(location.search), ub = u.get('brans'), ut = u.get('tur');
    if (oneri[ub] || oneri[S.br]) { br = oneri[ub] ? ub : S.br; ddSec($('#f-br'), br, true); }
    if (ut) { tur = ut; ddSec($('#f-tur'), ut, true); tur = $('#f-tur').dataset.v; }
    const alti = $('[data-alti]');
    if (alti) {
      alti.setAttribute('aria-pressed', String(S.alti));
      alti.addEventListener('click', () => { S.alti = !S.alti; kaydet(); alti.setAttribute('aria-pressed', String(S.alti)); D.dispatchEvent(new CustomEvent('plan')); });
    }
    ciz();
    if (/^#fiyat-/.test(location.hash)) setTimeout(() => kaydir(location.hash.slice(1), true), 80);
  }

  /* ---- Çalışmalar süzgeci ve telefon görüntüsü ---- */
  const calisma = $('[data-calisma]');
  if (calisma) {
    const f = { 'c-hz': '', 'c-br': '' }, R = $$('#cl .rw');
    calisma.addEventListener('sec', (x) => {
      f[x.target.id] = x.detail;
      let n = 0;
      R.forEach((r) => {
        const v = (!f['c-hz'] || r.dataset.hz.split(' ').includes(f['c-hz'])) && (!f['c-br'] || r.dataset.br2.split(' ').includes(f['c-br']));
        r.hidden = !v;
        n += v;
      });
      $('#ch').textContent = n + ' çalışma';
      $('#cl .non').hidden = n > 0;
    });
  }

  /* ---- Formlar ---- */
  const formGonder = async (f) => {
    const kutu_ = $('.frs', f), dugme = $('button[type=submit],button:not([type])', f), g = new FormData(f);
    g.set('action', f.dataset.form);
    g.set('sayfa', location.href);
    g.set('ref', D.referrer);
    if (dugme.disabled) return;
    dugme.disabled = true;
    kutu_.className = 'frs';
    kutu_.textContent = 'Gönderiliyor…';
    let y = null;
    try { y = await (await fetch(V.ajax, { method: 'POST', body: g, credentials: 'same-origin' })).json(); } catch (x) { /* ağ hatası aşağıda söylenir */ }
    dugme.disabled = false;
    const soz = y && y.data && (y.data.mesaj || y.data.message || (typeof y.data === 'string' ? y.data : ''));
    if (!y || !y.success) {
      kutu_.classList.add('kotu');
      kutu_.innerHTML = e(soz || 'Mesaj gönderilemedi.') + ' <a href="' + e(waAdres('Merhaba, kliniğim için bilgi almak istiyorum.')) + '" target="_blank" rel="noopener">WhatsApp’tan yazın</a>';
      return;
    }
    kutu_.classList.add('iyi');
    if (f.dataset.form === 'mx_bulten') { kutu_.textContent = soz || 'Kaydınız alındı.'; f.reset(); return; }
    kutu_.classList.add('mx-form-ok');
    kutu_.textContent = soz || 'Mesajınız ulaştı.';
    if (f.dataset.form === 'mx_analiz') kutu_.textContent = 'Bilgileriniz alındı. İlk bulguları bir iş günü içinde gönderiyoruz.';
    f.reset();
  };
  D.addEventListener('submit', (x) => {
    const f = x.target;
    if (f.matches('[data-form]')) { x.preventDefault(); formGonder(f); return; }
    if (f.matches('[data-ku]')) {
      x.preventDefault();
      const v = $('input', f).value.trim();
      open(waAdres('Merhaba, ' + (v ? v + ' için ' : '') + 'ücretsiz ön değerlendirme rica ediyorum.'), '_blank', 'noopener');
      return;
    }
    if (f.matches('[data-sor]')) {
      x.preventDefault();
      const t = $('textarea', f), v = t.value.trim();
      if (!v) { t.focus(); return; }
      open(waAdres('Merhaba, rehberde cevabını bulamadığım bir sorum var: ' + v), '_blank', 'noopener');
    }
  });

  /* ---- Site araması ---- */
  let dizin;
  const DUR = new Set('ve ya da bir icin de ile istiyorum istiyoruz lazim olsun daha cok benim'.split(' '));
  const ara = (q, n) => {
    const w = nr(q).split(' ').filter((x) => x.length > 1 && !DUR.has(x));
    if (!w.length) return [];
    return dizin.map((d) => {
      let p = 0;
      for (const t of w) {
        const g = t.length > 5 ? t.slice(0, t.length - 2) : t;
        if (!d.n.includes(' ' + g)) return null;
        p += d.n.includes(' ' + t) ? 2 : 1;
      }
      return { d, p: p * 10 - d.n.length / 50 + (d.t === 'Hizmet' ? 9 : d.t === 'Branş' ? 7 : d.t === 'Rehber' ? -3 : 3) + (nr(d.k) === w.join(' ') ? 30 : 0) };
    }).filter(Boolean).sort((a, b) => b.p - a.p).slice(0, n).map((x) => x.d);
  };
  const aramaAc = () => {
    const d = $('#pal');
    if (!d || d.open) return;
    d.innerHTML = '<label class="q">' + ic('ara') + '<input placeholder="Hizmet, branş, şehir ya da yazı arayın" aria-label="Sitede arayın" autocomplete="off" spellcheck="false" enterkeyhint="search"><button type="button" data-kapat>Kapat</button></label><div class="l"><div class="sg"></div></div>';
    const i = $('input', d), g = $('.sg', d);
    const sat = (u, simge, ad, alt, ton) => '<a href="' + e(u) + '"><span class="ik ' + (ton || 't0') + '">' + ic(simge) + '</span><span><b>' + e(ad) + '</b>' + (alt ? '<small>' + e(alt) + '</small>' : '') + '</span></a>';
    const ciz = () => {
      const q = i.value.trim();
      if (!dizin || q.length < 2) {
        g.innerHTML = '<h4>Hizmetler</h4>' + ['seo', 'gbp', 'ads', 'meta', 'web'].map((k) => sat(V.h[k].u, V.h[k].i, V.h[k].a, V.h[k].m)).join('');
      } else {
        const L = ara(q, 14), S1 = L.filter((x) => x.t !== 'Rehber').slice(0, 7), S2 = L.filter((x) => x.t === 'Rehber').slice(0, 4);
        g.innerHTML = (S1.length ? '<h4>Sayfalar</h4>' + S1.map((x) => sat(x.u, x.t === 'Şehir' ? 'igne' : 'ara', x.a, x.t === 'Sayfa' ? '' : x.t + ' sayfası')).join('') : '')
          + (S2.length ? '<h4>Yazılar</h4>' + S2.map((x) => sat(x.u, 'kitap', x.a, '', 't3')).join('') : '')
          || '<p class="bos">“' + e(q) + '” için sonuç yok.</p><a href="' + e(waAdres('Merhaba, ' + q + ' konusunda bilgi almak istiyorum.')) + '" target="_blank" rel="noopener"><span class="ik wa">' + ic('wa') + '</span><span><b>WhatsApp’tan sorun</b></span></a>';
      }
      $('a', g)?.classList.add('hi');
    };
    if (!dizin) {
      fetch(V.rest + 'dizin').then((r) => r.json()).then((L) => {
        dizin = L.map((x) => ({ a: x[0], u: x[1], t: x[2], k: x[3] || x[0], n: ' ' + nr(x[0] + ' ' + (x[3] || '')) }));
        ciz();
      }).catch(() => { dizin = []; });
    }
    i.oninput = ciz;
    i.onkeydown = (x) => {
      const L = $$('a', g), n = L.findIndex((a) => a.classList.contains('hi'));
      if ((x.key === 'ArrowDown' || x.key === 'ArrowUp') && L.length) {
        x.preventDefault();
        L[n]?.classList.remove('hi');
        const y = L[(n + (x.key === 'ArrowDown' ? 1 : L.length - 1)) % L.length];
        y.classList.add('hi');
        y.scrollIntoView({ block: 'nearest' });
      } else if (x.key === 'Enter') { x.preventDefault(); L[n]?.click(); }
    };
    ciz();
    d.showModal();
    i.focus();
  };

  /* ---- Tıklamalar ---- */
  D.addEventListener('click', (x) => {
    const c = (s) => x.target.closest(s);
    let b;
    if ((b = c('[data-mg]'))) {
      if (b.getAttribute('aria-expanded') === 'true' && !menuYeni) menuKapat(); else menuAc(b.dataset.mg);
      return;
    }
    if (!c('#mega') || c('#mega a')) menuKapat();
    if ((b = c('[data-dd]'))) { ddAc(b.closest('.dd')); return; }
    if (!c('.mn')) ddKapat();
    if ((b = c('[data-nb]'))) {
      $$('.nb').forEach((n) => { const v = n.contains(b); n.classList.toggle('on', v); $('button', n).setAttribute('aria-expanded', String(v)); });
      return;
    }
    if ((b = c('[data-hep]'))) {
      const L = b.dataset.hep.split(','), v = L.every((k) => S.plan.includes(k));
      L.forEach((k) => planla(k, !v));
      bildir(v ? 'Mesajınızdan çıkarıldı' : L.length + ' hizmet mesajınıza eklendi');
      return;
    }
    if ((b = c('[data-plan]'))) {
      const k = b.dataset.plan, v = S.plan.includes(k);
      planla(k);
      bildir(V.h[k].a + (v ? ' mesajınızdan çıkarıldı' : ' mesajınıza eklendi'), 'Geri al', () => planla(k, v));
      return;
    }
    if ((b = c('[data-br]'))) {
      const i = $('.cix'), acik = b.getAttribute('aria-expanded') === 'true';
      $$('[data-br]').forEach((q) => q.setAttribute('aria-expanded', 'false'));
      if (acik) { i.classList.remove('on'); return; }
      b.setAttribute('aria-expanded', 'true');
      $$('[data-bp]', i).forEach((p) => { p.hidden = p.dataset.bp !== b.dataset.br; });
      i.classList.add('on');
      if (innerWidth < 681) setTimeout(() => i.scrollIntoView({ block: 'nearest', behavior: sakin ? 'auto' : 'smooth' }), 300);
      return;
    }
    if ((b = c('[data-vit]'))) {
      const k = b.closest('#vit');
      $$('[data-vit]', k).forEach((q) => q.setAttribute('aria-pressed', String(q === b)));
      $$('[data-vt]', k).forEach((q) => { q.hidden = q.dataset.vt !== b.dataset.vit; });
      return;
    }
    if ((b = c('[data-tum]'))) { b.closest('.kis').classList.remove('kis'); b.remove(); return; }
    if ((b = c('[data-kop]'))) { kopyala(b.dataset.kop); return; }
    if ((b = c('[data-yt]'))) {
      const f = D.createElement('iframe');
      f.src = 'https://www.youtube-nocookie.com/embed/' + b.dataset.yt + '?autoplay=1';
      f.allow = 'autoplay; encrypted-media; picture-in-picture';
      f.allowFullscreen = true;
      f.title = b.getAttribute('aria-label') || 'Video';
      b.replaceWith(f);
      return;
    }
    if ((b = c('[data-map]'))) {
      const f = D.createElement('iframe');
      f.src = b.dataset.map;
      f.loading = 'lazy';
      f.title = 'Harita';
      b.replaceWith(f);
      return;
    }
    if (c('[data-ara]')) { aramaAc(); return; }
    if (c('[data-menu]')) { $('#mob').showModal(); return; }
    if ((b = c('[data-kapat]'))) { b.closest('dialog').close(); return; }
    if (x.target.nodeName === 'DIALOG') x.target.close();
  });
  D.addEventListener('keydown', (x) => {
    if ((x.ctrlKey || x.metaKey) && x.key.toLowerCase() === 'k') { x.preventDefault(); aramaAc(); }
    if (x.key === 'Escape') { ddKapat(); menuKapat(); }
  });

  /* ---- Fotoğraf yüklenmezse kırık simge görünmesin ---- */
  D.addEventListener('error', (x) => { if (x.target.nodeName === 'IMG') x.target.style.visibility = 'hidden'; }, true);

  window.MX = { D, V, S, $, $$, e, nf, tl, ic, nr, kucuk, veri, sakin, kaydet, bildir, kopyala, kaydir, ddSec, ddListe, waAdres };
  kutuTaz();
  if ($('.sn .on')) { const o = $('.sn .on'); o.parentElement.scrollLeft = o.offsetLeft - 60; }
})();
