(function ($) {
  'use strict';
  var degisti = false;
  var isaretle = function () { degisti = true; };

  /* sıralama */
  function sirala(kok) {
    var k = $(kok);
    k.find('.b1t-satirlar').addBack('.b1t-satirlar').each(function () {
      if ($(this).data('ui-sortable')) return;
      $(this).sortable({ handle: '> .b1t-satir-ust > .b1t-tut', items: '> .b1t-satir', axis: 'y', placeholder: 'b1t-yer', forcePlaceholderSize: true, update: isaretle });
    });
    k.find('.b1t-galeri ul').each(function () {
      if (!$(this).data('ui-sortable')) $(this).sortable({ items: '> li', tolerance: 'pointer', placeholder: 'b1t-yer', forcePlaceholderSize: true, update: isaretle });
    });
  }

  /* liste satırları */
  function satirAdi(s) {
    var l = s.closest('.b1t-liste');
    var k = l.data('baslik');
    var ic = s.children('.b1t-ic');
    var v = k ? ic.children().find('[data-k="' + k + '"]').first().val() : '';
    v = $('<i>').html(v || '').text();
    s.children('.b1t-satir-ust').find('.b1t-ac b').text(v || (s.index() + 1) + '. satır');
  }
  function kat(s, acik) {
    s.toggleClass('b1t-kapali', !acik).children('.b1t-satir-ust').find('.b1t-ac').attr('aria-expanded', acik ? 'true' : 'false');
  }
  function hazirla(kok) {
    var k = $(kok);
    k.find('.b1t-satir').addBack('.b1t-satir').each(function () { satirAdi($(this)); });
    k.find('.b1t-izgara').each(function () { izgaraKur($(this)); });
    k.find('[data-say]').each(function () { say(this); });
    kosullar(k);
    sirala(k);
  }
  $(document).on('click', '.b1t-ekle', function () {
    var l = $(this).closest('.b1t-liste');
    var n = Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    var d = document.createElement('div');
    d.innerHTML = l.children('template')[0].innerHTML.replace(/__i__/g, n);
    var s = $(d.firstElementChild);
    l.children('.b1t-satirlar').append(s);
    hazirla(s);
    kat(s, true);
    isaretle();
    s.find('input[type=text],textarea').filter(':visible').first().trigger('focus');
  });
  $(document).on('click', '.b1t-ac', function () {
    var s = $(this).closest('.b1t-satir');
    kat(s, s.hasClass('b1t-kapali'));
  });
  $(document).on('click', '.b1t-yukari,.b1t-asagi', function () {
    var s = $(this).closest('.b1t-satir');
    var yukari = $(this).hasClass('b1t-yukari');
    var d = yukari ? s.prev('.b1t-satir') : s.next('.b1t-satir');
    if (!d.length) return;
    if (yukari) s.insertBefore(d); else s.insertAfter(d);
    isaretle();
    this.focus();
  });
  $(document).on('click', '.b1t-sil', function () {
    var s = $(this).closest('.b1t-satir');
    var geri = s.hasClass('b1t-silindi');
    s.toggleClass('b1t-silindi', !geri);
    s.children('.b1t-ic').find('input,select,textarea').each(function () {
      if (!geri) { $(this).data('b1tpasif', this.disabled); this.disabled = true; } else { this.disabled = !!$(this).data('b1tpasif'); }
    });
    $(this).text(geri ? 'Sil' : 'Geri al');
    if (!geri) kat(s, false);
    isaretle();
  });
  $(document).on('input change', '.b1t-satir [data-k]', function () {
    var s = $(this).closest('.b1t-satir');
    if (s.closest('.b1t-liste').data('baslik') === $(this).data('k')) satirAdi(s);
  });

  /* yalnız belirli türlerde görünen alanlar */
  function kosullar(kok) {
    $(kok).find('[data-yalniz]').addBack('[data-yalniz]').each(function () {
      var t = $(this).closest('.b1t-ic').find('[data-k=tur]').first().val();
      $(this).toggle(String($(this).data('yalniz')).split(',').indexOf(t) > -1);
    });
  }
  $(document).on('change', '.b1t-ic [data-k=tur]', function () { kosullar($(this).closest('.b1t-ic')); });

  /* bağlantı */
  $(document).on('change', '.b1t-link select', function () {
    var g = $(this).siblings('input');
    if (this.value === '*') {
      g.prop('hidden', false).val('').trigger('focus');
    } else {
      g.prop('hidden', true).val(this.value);
    }
    g.trigger('change');
  });

  /* renk */
  $(document).on('input', '.b1t-renk input[type=color]', function () { $(this).siblings('input').val(this.value).trigger('change'); });
  $(document).on('input', '.b1t-renk input[type=text]', function () {
    if (/^#[0-9a-f]{6}$/i.test(this.value)) $(this).siblings('input').val(this.value);
  });

  /* karakter sayısı */
  function say(g) {
    var en = +g.dataset.say;
    var o = $(g).siblings('.b1t-sayac');
    if (!o.length) o = $('<span class="b1t-sayac" aria-live="polite"></span>').insertAfter(g);
    var n = Array.from(g.value.trim()).length;
    o.text(n + ' / ' + en).toggleClass('b1t-uzun', n > en);
  }
  $(document).on('input', '[data-say]', function () { say(this); });

  /* ortam seçimi */
  function kucuk(m) { var s = m.sizes || {}; return (s.medium || s.large || s.full || m).url; }
  function buyukluk(m) { return (m.filename || m.title) + (m.width && m.height ? ' · ' + m.width + ' × ' + m.height : ''); }
  $(document).on('click', '.b1t-sec', function () {
    var k = $(this).closest('.b1t-medya');
    var tur = k.data('tur');
    var ad = tur === 'image' ? 'Fotoğraf seçin' : (tur === 'video' ? 'Video seçin' : 'PDF seçin');
    var p = wp.media({ title: ad, library: { type: tur }, multiple: false, button: { text: 'Kullan' } });
    p.on('open', function () {
      var id = +k.find('input[type=hidden]').val();
      if (!id) return;
      var e = wp.media.attachment(id);
      e.fetch();
      p.state().get('selection').add(e);
    });
    p.on('select', function () {
      var m = p.state().get('selection').first().toJSON();
      k.find('input[type=hidden]').val(m.id).trigger('change');
      var o = k.find('.b1t-onizle').empty();
      if (tur === 'image') $('<img alt="">').attr('src', kucuk(m)).appendTo(o);
      k.find('.b1t-dosya').text(buyukluk(m));
      k.find('.b1t-kucuk').prop('hidden', !(+k.data('enaz') && m.width && m.width < +k.data('enaz')));
      k.find('.b1t-kaldir').prop('hidden', false);
      k.find('.b1t-sec').text('Değiştir');
      isaretle();
    });
    p.open();
  });
  $(document).on('click', '.b1t-kaldir', function () {
    var k = $(this).closest('.b1t-medya');
    k.find('input[type=hidden]').val('').trigger('change');
    k.find('.b1t-onizle').empty();
    k.find('.b1t-dosya').text('');
    k.find('.b1t-kucuk').prop('hidden', true);
    k.find('.b1t-sec').text('Seç');
    $(this).prop('hidden', true);
    isaretle();
  });
  $(document).on('click', '.b1t-galeri-sec', function () {
    var k = $(this).closest('.b1t-galeri');
    var p = wp.media({ title: 'Fotoğraf seçin', library: { type: 'image' }, multiple: 'add', button: { text: 'Ekle' } });
    p.on('select', function () {
      p.state().get('selection').each(function (x) {
        var m = x.toJSON();
        if (k.find('li input').filter(function () { return this.value === String(m.id); }).length) return;
        var li = $('<li><img alt=""><input type="hidden"><button type="button" class="b1t-cikar" aria-label="Listeden çıkar">×</button></li>');
        li.find('img').attr('src', kucuk(m));
        li.find('input').attr('name', k.data('ad')).val(m.id);
        k.children('ul').append(li);
      });
      sirala(k);
      isaretle();
    });
    p.open();
  });
  $(document).on('click', '.b1t-cikar', function () { $(this).closest('li').remove(); isaretle(); });

  /* tablo */
  function izgaraOku(k) {
    try { var d = JSON.parse(k.children('input').val() || '[]'); return Array.isArray(d) ? d : []; } catch (e) { return []; }
  }
  function ikili(k) { return k.closest('.b1t-ic').find('[data-k=bicim]').first().val() !== 'cok'; }
  function izgaraYaz(k, d) { k.children('input').val(JSON.stringify(d)); }
  function boy(t) { t.style.height = 'auto'; t.style.height = Math.max(34, t.scrollHeight + 2) + 'px'; }
  function izgaraCiz(k, d) {
    var iki = ikili(k);
    var en = iki ? 2 : Math.max(2, Math.max.apply(null, d.map(function (s) { return s.length; }).concat(2)));
    if (!d.length) d = [[]];
    d = d.map(function (s) { s = s.slice(); while (s.length < en) s.push(''); return s; });
    var t = $('<table>');
    if (!iki) {
      var b = $('<tr class="b1t-sutunlar">').append('<td></td>');
      for (var j = 0; j < en; j++) $('<td>').append(j ? $('<button type="button" class="button-link b1t-sutun-sil">Sütunu sil</button>').attr('data-s', j) : '').appendTo(b);
      t.append(b.append('<td></td>'));
    }
    d.forEach(function (s, i) {
      var r = $('<tr>').toggleClass('b1t-basliklar', !iki && i === 0);
      $('<td class="b1t-sira">').text(!iki && i === 0 ? '' : (iki ? i + 1 : i)).appendTo(r);
      s.forEach(function (x, j) { $('<td>').append($('<textarea rows="1">').val(x).attr({ 'data-r': i, 'data-c': j, 'aria-label': (i + 1) + '. satır, ' + (j + 1) + '. sütun' })).appendTo(r); });
      $('<td class="b1t-satir-dugme">').append('<button type="button" class="b1t-r-yukari" aria-label="Yukarı taşı">↑</button><button type="button" class="b1t-r-asagi" aria-label="Aşağı taşı">↓</button><button type="button" class="b1t-r-sil" aria-label="Satırı sil">×</button>').appendTo(r);
      t.append(r);
    });
    k.children('.b1t-izgara-kap').empty().append(t);
    k.find('.b1t-sutun-ekle').toggle(!iki);
    t.find('textarea').each(function () { boy(this); });
    return d;
  }
  function izgaraKur(k) { k.data('d', izgaraCiz(k, izgaraOku(k))); }
  function izgaraDegis(k, f) {
    var d = f(k.data('d').map(function (s) { return s.slice(); }));
    d = izgaraCiz(k, d);
    k.data('d', d);
    izgaraYaz(k, d);
    isaretle();
  }
  $(document).on('input', '.b1t-izgara textarea', function () {
    var k = $(this).closest('.b1t-izgara');
    var d = k.data('d');
    d[+this.dataset.r][+this.dataset.c] = this.value;
    izgaraYaz(k, d);
    boy(this);
    isaretle();
  });
  $(document).on('click', '.b1t-satir-ekle', function () {
    var k = $(this).closest('.b1t-izgara');
    izgaraDegis(k, function (d) { d.push(d[0].map(function () { return ''; })); return d; });
    k.find('tr').last().find('textarea').first().trigger('focus');
  });
  $(document).on('click', '.b1t-sutun-ekle', function () {
    izgaraDegis($(this).closest('.b1t-izgara'), function (d) { return d.map(function (s) { return s.concat(''); }); });
  });
  $(document).on('click', '.b1t-sutun-sil', function () {
    var j = +this.dataset.s;
    izgaraDegis($(this).closest('.b1t-izgara'), function (d) { return d.map(function (s) { s.splice(j, 1); return s; }); });
  });
  $(document).on('click', '.b1t-r-sil,.b1t-r-yukari,.b1t-r-asagi', function () {
    var i = +$(this).closest('tr').find('textarea').first().attr('data-r');
    var sil = $(this).hasClass('b1t-r-sil');
    var y = $(this).hasClass('b1t-r-yukari') ? i - 1 : i + 1;
    izgaraDegis($(this).closest('.b1t-izgara'), function (d) {
      if (sil) { d.splice(i, 1); return d.length ? d : [[]]; }
      if (y >= 0 && y < d.length) d.splice(y, 0, d.splice(i, 1)[0]);
      return d;
    });
  });
  $(document).on('change', '.b1t-ic [data-k=bicim]', function () {
    var k = $(this).closest('.b1t-ic').find('.b1t-izgara').first();
    if (k.length) izgaraDegis(k, function (d) { return d; });
  });
  /* Excel'den yapıştırılan hücreler */
  function hucreler(m) {
    var d = [[]], x = '', t = false;
    m = m.replace(/\r\n?/g, '\n').replace(/\n$/, '');
    for (var i = 0; i < m.length; i++) {
      var c = m[i];
      if (t) {
        if (c === '"' && m[i + 1] === '"') { x += '"'; i++; } else if (c === '"') { t = false; } else { x += c; }
      } else if (c === '"' && x === '') { t = true; } else if (c === '\t') { d[d.length - 1].push(x); x = ''; } else if (c === '\n') { d[d.length - 1].push(x); d.push([]); x = ''; } else { x += c; }
    }
    d[d.length - 1].push(x);
    return d;
  }
  $(document).on('paste', '.b1t-izgara textarea', function (e) {
    var m = (e.originalEvent.clipboardData || window.clipboardData).getData('text');
    if (m.indexOf('\t') < 0) return;
    e.preventDefault();
    var g = hucreler(m), r = +this.dataset.r, c = +this.dataset.c, k = $(this).closest('.b1t-izgara'), iki = ikili(k);
    izgaraDegis(k, function (d) {
      var en = d[0].length;
      g.forEach(function (s, i) {
        while (d.length <= r + i) d.push(d[0].map(function () { return ''; }));
        s.forEach(function (x, j) { if (!iki || c + j < 2) { d[r + i][c + j] = x.trim(); en = Math.max(en, c + j + 1); } });
      });
      return d.map(function (s) { for (var j = 0; j < en; j++) if (s[j] === undefined) s[j] = ''; return s; });
    });
  });

  $(function () {
    hazirla(document.body);
    $('.b1t-katli').each(function () {
      var l = $(this).children('.b1t-satirlar').children('.b1t-satir');
      if (l.length > 1) l.each(function () { kat($(this), false); });
    });
    $('.b1t-form').on('change input', isaretle).on('submit', function () { degisti = false; $(this).find('[type=submit]').prop('disabled', true); });
    if ($('.b1t-form').length) {
      addEventListener('beforeunload', function (e) { if (degisti) { e.preventDefault(); e.returnValue = ''; } });
      addEventListener('pageshow', function () { $('.b1t-form [type=submit]').prop('disabled', false); });
    }
    $(document).on('postbox-moved', function (e, kutu) {
      if (!window.tinymce) return;
      $(kutu).find('textarea.wp-editor-area').each(function () {
        var d = tinymce.get(this.id);
        if (!d) return;
        d.save();
        tinymce.execCommand('mceRemoveEditor', true, this.id);
        tinymce.execCommand('mceAddEditor', true, this.id);
      });
    });
    $(document).on('postbox-toggled', function () { $('.b1t-izgara textarea:visible').each(function () { boy(this); }); });
    $(document).on('click', '.b1t-ac', function () { $(this).closest('.b1t-satir').find('.b1t-izgara textarea').each(function () { boy(this); }); });
  });
})(jQuery);
