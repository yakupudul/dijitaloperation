(function () {
  'use strict';
  window.b1hazir = 1;
  var kok = document.documentElement;
  var tr = kok.lang.slice(0, 2) === 'tr';
  var az = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var genis = matchMedia('(min-width: 1025px)');
  var hepsi = function (s, k) { return Array.prototype.slice.call((k || document).querySelectorAll(s)); };

  /* menü */
  var ac = document.querySelector('.menu-ac');
  var menu = document.getElementById('menu');
  function menuDurum(acik) {
    if (!ac) return;
    kok.classList.toggle('menu-acik', acik);
    ac.setAttribute('aria-expanded', acik ? 'true' : 'false');
  }
  function altKapat(haric) {
    hepsi('.menu-oge.acik').forEach(function (o) {
      if (o === haric) return;
      o.classList.remove('acik');
      var d = o.querySelector('.alt-ac');
      if (d) d.setAttribute('aria-expanded', 'false');
    });
  }
  if (ac && menu) {
    ac.addEventListener('click', function () { menuDurum(!kok.classList.contains('menu-acik')); });
    menu.addEventListener('click', function (e) { if (e.target.closest('a')) menuDurum(false); });
    genis.addEventListener('change', function () { menuDurum(false); altKapat(); });
    addEventListener('pageshow', function (e) { if (e.persisted) menuDurum(false); });
    menu.addEventListener('focusout', function (e) {
      if (!genis.matches && kok.classList.contains('menu-acik') && e.relatedTarget && !e.relatedTarget.closest('.ust')) menuDurum(false);
    });
  }
  hepsi('.alt-ac').forEach(function (d) {
    var o = d.closest('.menu-oge');
    d.addEventListener('click', function () {
      var acik = !o.classList.contains('acik');
      altKapat(o);
      o.classList.toggle('acik', acik);
      o.classList.toggle('kapali', !acik && genis.matches);
      d.setAttribute('aria-expanded', acik ? 'true' : 'false');
    });
    o.addEventListener('mouseleave', function () {
      o.classList.remove('kapali');
      if (genis.matches) altKapat();
    });
    o.addEventListener('focusout', function (e) {
      if (o.contains(e.relatedTarget)) return;
      o.classList.remove('kapali');
      if (genis.matches) altKapat();
    });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    var o = document.activeElement && document.activeElement.closest('.menu-oge.alt-var');
    if (kok.classList.contains('menu-acik')) {
      menuDurum(false);
      ac.focus();
    } else if (o) {
      altKapat();
      o.classList.add('kapali');
      o.querySelector('a').focus();
    }
  });

  /* açılış fotoğrafı sayfa kaydıkça çok az büyür */
  var foto = document.querySelector('[data-buyu]');
  if (foto && !az) {
    var bekliyor = false;
    var ciz = function () {
      bekliyor = false;
      var h = foto.offsetHeight || 1;
      foto.style.setProperty('--buyu', (1.05 + 0.05 * Math.min(1, scrollY / h)).toFixed(4));
    };
    addEventListener('scroll', function () {
      if (!bekliyor) { bekliyor = true; requestAnimationFrame(ciz); }
    }, { passive: true });
    ciz();
  }

  /* ekrana giren bölümler ve sayılar */
  var girenler = hepsi('.gel').filter(function (e) { return !e.closest('.acilis'); });
  var sayilar = hepsi('[data-say]').filter(function (e) { return /^\d{1,3}([.,]\d{3})*$|^\d+$/.test(e.textContent.trim()); });
  function say(e) {
    var yazi = e.textContent.trim();
    var ayrac = (yazi.match(/[.,]/) || [''])[0];
    var son = parseInt(yazi.replace(/[.,]/g, ''), 10);
    if (!son) return;
    var bas = 0;
    var adim = function (t) {
      bas = bas || t;
      var o = Math.min(1, (t - bas) / 1200);
      var n = String(Math.round(son * (1 - Math.pow(1 - o, 3))));
      e.textContent = o < 1 ? (ayrac ? n.replace(/\B(?=(\d{3})+$)/g, ayrac) : n) : yazi;
      if (o < 1) requestAnimationFrame(adim);
    };
    e.textContent = '0';
    requestAnimationFrame(adim);
  }
  if ('IntersectionObserver' in window && !az) {
    var izle = new IntersectionObserver(function (l) {
      l.forEach(function (x) {
        if (!x.isIntersecting) return;
        izle.unobserve(x.target);
        x.target.classList.add('geldi');
        setTimeout(function () { x.target.classList.remove('bekle', 'geldi'); }, 1400);
      });
    }, { rootMargin: '0px 0px -8% 0px' });
    girenler.forEach(function (e) {
      if (e.getBoundingClientRect().top > innerHeight * 0.92) {
        e.classList.add('bekle');
        izle.observe(e);
      }
    });
    var sayan = new IntersectionObserver(function (l) {
      l.forEach(function (x) {
        if (!x.isIntersecting) return;
        sayan.unobserve(x.target);
        say(x.target);
      });
    });
    sayilar.forEach(function (e) {
      if (e.getBoundingClientRect().top > innerHeight) sayan.observe(e);
    });
  }

  /* ana sayfa: ürün grubunun üstüne gelince fotoğrafı değişir */
  var gruplar = hepsi('.grup');
  var adlar = hepsi('.gruplar-liste a[data-grup]');
  adlar.forEach(function (a) {
    var sec = function () {
      adlar.forEach(function (x) { x.classList.toggle('secili', x === a); });
      gruplar.forEach(function (g, i) { g.classList.toggle('secili', i === +a.dataset.grup); });
    };
    a.addEventListener('mouseenter', sec);
    a.addEventListener('focus', sec);
  });

  /* fotoğraf ve ürün şeritleri */
  hepsi('[data-serit]').forEach(function (s) {
    var yol = s.querySelector('.serit-yol');
    var once = s.querySelector('.serit-once');
    var sonra = s.querySelector('.serit-sonra');
    var noktalar = s.querySelector('.noktalar');
    if (!yol || !once || !sonra) return;
    var kart = !noktalar;
    var adim = function () {
      if (!kart) return yol.clientWidth;
      var k = yol.children;
      return k.length > 1 ? k[1].offsetLeft - k[0].offsetLeft : yol.clientWidth;
    };
    var sayfa = function () { return Math.max(1, Math.ceil((yol.scrollWidth - 4) / yol.clientWidth)); };
    var git = function (x) { yol.scrollTo({ left: x, behavior: az ? 'auto' : 'smooth' }); };
    var durum = function () {
      once.disabled = yol.scrollLeft < 8;
      sonra.disabled = yol.scrollLeft + yol.clientWidth >= yol.scrollWidth - 8;
      if (!noktalar) return;
      var n = noktalar.children;
      var i = sonra.disabled ? n.length - 1 : Math.min(Math.round(yol.scrollLeft / yol.clientWidth), n.length - 1);
      for (var j = 0; j < n.length; j++) n[j].className = j === i ? 'secili' : '';
    };
    var kur = function () {
      if (noktalar) {
        noktalar.textContent = '';
        for (var i = 0, k = sayfa(); k > 1 && i < k; i++) noktalar.appendChild(document.createElement('span'));
      }
      durum();
    };
    once.addEventListener('click', function () { git(yol.scrollLeft - adim()); });
    sonra.addEventListener('click', function () { git(yol.scrollLeft + adim()); });
    if (noktalar) {
      noktalar.addEventListener('click', function (e) {
        var i = Array.prototype.indexOf.call(noktalar.children, e.target);
        if (i > -1) git(i * yol.clientWidth);
      });
    }
    var bekle = 0;
    yol.addEventListener('scroll', function () {
      if (!bekle) bekle = requestAnimationFrame(function () { bekle = 0; durum(); });
    }, { passive: true });
    addEventListener('resize', kur);
    kur();
  });

  /* fotoğrafa tıklayınca büyük hali */
  var kareler = hepsi('a[data-buyut]');
  if (kareler.length && 'HTMLDialogElement' in window) {
    var kutu, resim, sira = 0, liste = [];
    var simge = function (d) {
      return '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"/></svg>';
    };
    var goster = function (i) {
      sira = (i + liste.length) % liste.length;
      var a = liste[sira];
      var kucuk = a.querySelector('img');
      resim.removeAttribute('src');
      resim.alt = kucuk ? kucuk.alt : '';
      resim.src = a.href;
    };
    var olustur = function () {
      kutu = document.createElement('dialog');
      kutu.className = 'buyutec';
      kutu.setAttribute('aria-label', tr ? 'Fotoğraf' : 'Photo');
      kutu.innerHTML = '<figure><img alt=""></figure><button type="button" class="once" aria-label="' + (tr ? 'Önceki' : 'Previous') + '">' + simge('m15 18-6-6 6-6') + '</button><button type="button" class="sonra" aria-label="' + (tr ? 'Sonraki' : 'Next') + '">' + simge('m9 18 6-6-6-6') + '</button><button type="button" class="kapat" aria-label="' + (tr ? 'Kapat' : 'Close') + '">' + simge('M18 6 6 18M6 6l12 12') + '</button>';
      document.body.appendChild(kutu);
      resim = kutu.querySelector('img');
      kutu.querySelector('.once').addEventListener('click', function () { goster(sira - 1); });
      kutu.querySelector('.sonra').addEventListener('click', function () { goster(sira + 1); });
      kutu.addEventListener('click', function (e) { if (!e.target.closest('.once,.sonra') && e.target !== resim) kutu.close(); });
      kutu.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowLeft') goster(sira - 1);
        if (e.key === 'ArrowRight') goster(sira + 1);
      });
      kutu.addEventListener('close', function () { kok.style.overflow = ''; });
      var x0 = null;
      kutu.addEventListener('touchstart', function (e) { x0 = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
      kutu.addEventListener('touchend', function (e) {
        if (x0 === null) return;
        var fark = e.changedTouches[0].clientX - x0;
        x0 = null;
        if (Math.abs(fark) > 50) goster(sira + (fark < 0 ? 1 : -1));
      });
    };
    kareler.forEach(function (a) {
      a.addEventListener('click', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        if (!kutu) olustur();
        liste = hepsi('a[data-buyut]', a.closest('.serit-yol') || document);
        kutu.classList.toggle('tek', liste.length < 2);
        goster(liste.indexOf(a));
        kok.style.overflow = 'hidden';
        kutu.showModal();
      });
    });
  }

  /* formlar */
  hepsi('form[data-form]').forEach(function (f) {
    var uyari = {};
    try { uyari = JSON.parse(f.dataset.uyari || '{}'); } catch (h) { uyari = {}; }
    var durum = f.querySelector('.form-durum');
    var dugme = f.querySelector('.form-gonder');
    var yazi = dugme.querySelector('span');
    var ilk = yazi.textContent;
    f.noValidate = true;
    var isaretle = function (alan, metin) {
      var u = alan.querySelector('.alan-uyari');
      alan.classList.toggle('hatali', !!metin);
      if (u) { u.textContent = metin || ''; u.hidden = !metin; }
      hepsi('input,select,textarea', alan).forEach(function (g) {
        if (metin) g.setAttribute('aria-invalid', 'true'); else g.removeAttribute('aria-invalid');
      });
    };
    var bak = function (alan) {
      var g = alan.querySelector('input,select,textarea');
      if (!g) return '';
      if (g.type === 'file') {
        var d = g.files[0];
        if (!d) return g.required ? uyari.zorunlu : '';
        if (!/\.(pdf|docx?)$/i.test(d.name)) return uyari.tur;
        return d.size > +g.dataset.boy ? uyari.boyut : '';
      }
      if (g.type === 'checkbox') return g.required && !g.checked ? uyari.onay : '';
      var v = g.value.trim();
      if (!v) return g.required ? uyari.zorunlu : '';
      if (g.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) return uyari.eposta;
      if (g.type === 'tel') {
        var n = v.replace(/\D/g, '').length;
        if (!/^[0-9+()\/.\-\s]+$/.test(v) || n < 7 || n > 16) return uyari.telefon;
      }
      return '';
    };
    var bildir = function (tamam, metin) {
      durum.className = 'form-durum ' + (tamam ? 'form-tamam' : 'form-hata');
      durum.textContent = metin;
      durum.focus({ preventScroll: true });
      durum.scrollIntoView({ block: 'nearest', behavior: az ? 'auto' : 'smooth' });
    };
    var ilkHata = function () {
      var g = f.querySelector('.alan.hatali input,.alan.hatali select,.alan.hatali textarea');
      if (g) g.focus();
    };
    f.addEventListener('change', function (e) {
      var alan = e.target.closest('.alan');
      if (!alan) return;
      if (e.target.type === 'file') {
        var ad = alan.querySelector('[data-dosya-adi]');
        ad.dataset.ilk = ad.dataset.ilk || ad.textContent;
        ad.textContent = e.target.files[0] ? e.target.files[0].name : ad.dataset.ilk;
        isaretle(alan, bak(alan));
      } else if (alan.classList.contains('hatali')) {
        isaretle(alan, bak(alan));
      }
    });
    f.addEventListener('input', function (e) {
      var alan = e.target.closest('.alan');
      if (alan && alan.classList.contains('hatali') && !bak(alan)) isaretle(alan, '');
    });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      if (dugme.disabled) return;
      var hata = false;
      hepsi('[data-alan]', f).forEach(function (alan) {
        var m = bak(alan);
        isaretle(alan, m);
        hata = hata || !!m;
      });
      durum.className = 'form-durum';
      durum.textContent = '';
      if (hata) { ilkHata(); return; }
      dugme.disabled = true;
      yazi.textContent = dugme.dataset.bekle || ilk;
      new Promise(function (r) { setTimeout(r, Math.max(0, 3500 - performance.now())); })
        .then(function () { return fetch(f.getAttribute('action'), { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' }, credentials: 'same-origin' }); })
        .then(function (c) { return c.json(); })
        .then(function (c) {
          var var_ = false;
          Object.keys(c.hatalar || {}).forEach(function (k) {
            var alan = f.querySelector('[data-alan="' + k + '"]');
            if (alan) { isaretle(alan, c.hatalar[k]); var_ = true; }
          });
          if (var_) { ilkHata(); return; }
          if (c.tamam) {
            f.reset();
            hepsi('[data-dosya-adi]', f).forEach(function (x) { if (x.dataset.ilk) x.textContent = x.dataset.ilk; });
          }
          bildir(c.tamam, c.mesaj || (c.tamam ? '' : uyari.hata));
        })
        .catch(function () { bildir(false, uyari.hata); })
        .then(function () {
          dugme.disabled = false;
          yazi.textContent = ilk;
        });
    });
  });

  /* kariyer: düğme başvuru formunu açar */
  var basvuru = document.getElementById('basvuru');
  if (basvuru) {
    var dgm = basvuru.querySelector('.form-ac');
    var formAc = function (odak) {
      basvuru.classList.add('acik');
      if (dgm) dgm.setAttribute('aria-expanded', 'true');
      var g = basvuru.querySelector('.alan input,.alan select,.alan textarea');
      if (odak && g) g.focus({ preventScroll: true });
    };
    if (!dgm || location.hash === '#basvuru' || /[?&]form=/.test(location.search)) formAc(false);
    if (dgm) dgm.addEventListener('click', function () { formAc(true); });
  }
})();
