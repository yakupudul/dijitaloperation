/*
 * The Analiz screen: who reached the business, from where, over which page and how; and who came: how many, how long
 * they stayed, what they read, when and on which device. One element with
 * data-analiz="<address that ends with the period parameter>" becomes the screen. The same file draws it in the
 * site's own MoxDOP menu and in the panel, so both always show the same thing.
 */
(function () {
  if (window.siteAnaliz) { window.siteAnaliz(); return; }

  var PERIODS = [['gun', 'Bugün'], ['dun', 'Dün'], ['hafta', 'Son 7 gün'], ['dort', 'Son 28 gün'], ['ay', 'Bu ay'], ['gecen', 'Geçen ay'], ['uc', 'Son 3 ay'], ['yil', 'Son 12 ay'], ['hepsi', 'Tüm zamanlar']];
  var CHOSEN = /^(\d{4}-\d\d-\d\d)_(\d{4}-\d\d-\d\d)$/;
  var MONTHS = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
  var VIEWS = [['ulasan', 'Ulaşanlar'], ['ziyaret', 'Ziyaretler']];
  var DAYS = ['Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];
  var DAY = ['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'];
  var DEVICES = ['Telefon', 'Bilgisayar', 'Tablet'];
  var KINDS = ['WhatsApp', 'Arama', 'Form'];
  var KIND_ICONS = ['wa', 'tel', 'form'];
  var ICONS = {
    wa: '<path d="M4 20l1.300-4.200A8 8 0 1 1 8.300 18.800z"/><path d="M9 9.500c.3 2.600 2.300 4.900 5.200 5.500"/>',
    tel: '<path d="M6 4h3l1.500 4-2 1.500a11 11 0 0 0 6 6l1.500-2 4 1.500v3a1.800 1.800 0 0 1-2 1.800A15.500 15.500 0 0 1 4.200 6 1.800 1.800 0 0 1 6 4z"/>',
    form: '<rect x="5" y="4" width="14" height="16" rx="2"/><path d="M8.500 9h7M8.500 12.500h7M8.500 16h4"/>',
    dn: '<path d="M6 9.500l6 6 6-6"/>',
    lt: '<path d="M14.500 6l-6 6 6 6"/>',
    rt: '<path d="M9.500 6l6 6-6 6"/>',
    cal: '<rect x="4" y="5.500" width="16" height="15" rx="2"/><path d="M4 10h16M8.500 3.500v4M15.500 3.500v4"/>'
  };
  var SHORT = 7;
  var LONG = 40;
  var TOP = 10;

  function esc(s) {
    return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function icon(name, extra) { return '<svg class="anz-i' + (extra || '') + '" viewBox="0 0 24 24" aria-hidden="true">' + ICONS[name] + '</svg>'; }
  function whole(n) { return n.toLocaleString('tr-TR'); }
  function one(n) { return n.toLocaleString('tr-TR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }); }
  function sum(rows) { return rows.reduce(function (all, r) { return all + r.n; }, 0); }
  function by(rows, key) { var o = {}; rows.forEach(function (r) { o[r[key]] = (o[r[key]] || 0) + r.n; }); return o; }
  function total(rows, i) { return rows.reduce(function (all, r) { return all + r[i]; }, 0); }
  function time(s) { s = Math.round(s); return s < 60 ? s + ' sn' : Math.floor(s / 60) + ' dk' + (s % 60 ? ' ' + s % 60 + ' sn' : ''); }
  function share(n, all) { return '%' + whole(all ? Math.round(n / all * 100) : 0); }
  function cut(s, n) { s = String(s); return s.length > n ? s.slice(0, n - 1).replace(/\s+$/, '') + '…' : s; }

  /* Days travel as "2026-12-24"; they are counted in UTC so that no clock change moves them. */
  function day(v) { return new Date(v + 'T00:00:00Z'); }
  function iso(d) { return d.toISOString().slice(0, 10); }
  function later(v, days) { var d = day(v); d.setUTCDate(d.getUTCDate() + days); return iso(d); }
  function monthOf(v, step) { var d = day(v); return iso(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + (step || 0), 1))); }
  function today() { return new Date().toLocaleDateString('en-CA', { timeZone: 'Europe/Istanbul' }); }
  function brief(v, year) { var d = day(v); return d.getUTCDate() + ' ' + MONTHS[d.getUTCMonth()].slice(0, 3) + (year ? ' ' + d.getUTCFullYear() : ''); }
  function span(a, b) { return a === b ? brief(a, true) : brief(a, a.slice(0, 4) !== b.slice(0, 4)) + ' – ' + brief(b, true); }

  /* First and last day of a choice; days before the measurement began are left out where some are left. */
  function range(period, first) {
    var t = today();
    var own = CHOSEN.exec(period);
    var r = own ? [own[1], own[2]] : {
      gun: [t, t], dun: [later(t, -1), later(t, -1)], hafta: [later(t, -6), t], dort: [later(t, -27), t], ay: [monthOf(t), t],
      gecen: [monthOf(t, -1), later(monthOf(t), -1)], uc: [later(t, -90), t], yil: [later((Number(t.slice(0, 4)) - 1) + t.slice(4), 1), t], hepsi: [first || t, t]
    }[period];
    return first && r[0] < first && r[1] >= first ? [first, r[1]] : r;
  }

  function Screen(el) {
    this.el = el;
    this.url = el.getAttribute('data-analiz');
    this.tag = el.getAttribute('data-heading') === 'h1' ? 'h1' : 'h2';
    this.period = this.kept();
    this.cal = null;
    this.first = '';
    this.view = 'ulasan';
    this.filter = null;
    this.open = '';
    this.long = false;
    this.cache = {};
    this.bind();
    this.draw();
    this.load();
  }

  Screen.prototype.bind = function () {
    var self = this;
    var el = this.el;
    var width = el.clientWidth;
    el.addEventListener('click', function (e) {
      var hit = function (s) { return e.target.closest(s); };
      var x;
      if (hit('[data-date]')) {
        self.calendar(hit);
      } else if ((x = hit('[data-view]'))) {
        self.view = x.getAttribute('data-view');
        self.long = false;
        if (self.view === 'ziyaret' && self.filter && self.filter[0] !== 's') { self.filter = null; }
        self.draw();
        self.focus('[data-view="' + self.view + '"]');
      } else if ((x = hit('[data-f]'))) {
        self.pick(x.getAttribute('data-f'));
      } else if (hit('[data-clear]')) {
        self.filter = null;
        self.draw();
      } else if ((x = hit('[data-row]'))) {
        self.open = self.open === x.getAttribute('data-row') ? '' : x.getAttribute('data-row');
        self.draw();
        self.focus('[data-row="' + self.cssEscape(x.getAttribute('data-row')) + '"]');
      } else if (hit('[data-all]')) {
        self.long = !self.long;
        self.draw();
      } else if (hit('[data-again]')) {
        self.load();
      }
    });
    // The calendar closes with a press elsewhere, and with Escape.
    var away = function (e) {
      if (!el.isConnected) { document.removeEventListener('pointerdown', away); return; }
      if (self.cal && !(e.target.closest && e.target.closest('[data-date]') && el.contains(e.target))) { self.cal = null; self.redate(); }
    };
    document.addEventListener('pointerdown', away);
    el.addEventListener('change', function (e) {
      var side = e.target.getAttribute('data-day-of');
      if (side && self.cal && e.target.value) { self.type(side, e.target.value); }
    });
    el.addEventListener('pointerover', function (e) {
      var cell = self.cal && self.cal.half && e.target.closest('[data-day]');
      if (cell && !cell.disabled) { self.paint(cell.getAttribute('data-day')); }
    });
    el.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && self.cal) { self.cal = null; self.redate(); self.focus('[data-open]'); return; }
      var node = e.target.closest ? e.target.closest('.anz-nd') : null;
      if (node && (e.key === 'Enter' || e.key === ' ')) {
        e.preventDefault();
        self.pick(node.getAttribute('data-f'));
      }
    });
    var resized = function () {
      if (!el.isConnected) { window.removeEventListener('resize', resized); return; }
      if (el.clientWidth !== width) { width = el.clientWidth; self.draw(); }
    };
    window.addEventListener('resize', resized);
    var timer = window.setInterval(function () {
      if (!el.isConnected) { window.clearInterval(timer); return; }
      if (document.visibilityState === 'visible' && !el.matches(':hover') && !self.cal) { self.load(); }
    }, 90000);
    if (document.fonts && document.fonts.ready) { document.fonts.ready.then(function () { self.draw(); }); }
  };

  Screen.prototype.cssEscape = function (s) { return String(s).replace(/["\\]/g, '\\$&'); };
  Screen.prototype.focus = function (selector) { var x = this.el.querySelector(selector); if (x) { x.focus({ preventScroll: true }); } };

  Screen.prototype.pick = function (key) {
    var next = [key.charAt(0), Number(key.slice(1))];
    next.push(this.identity(this.cache[this.period], next[0], next[1]));
    this.filter = this.filter && this.filter[0] === next[0] && this.filter[1] === next[1] ? null : next;
    this.open = '';
    this.long = false;
    this.draw();
    if (this.filter) { this.focus('[data-clear]'); }
  };

  Screen.prototype.load = function () {
    var self = this;
    var period = this.period;
    fetch(this.url + period, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
      return r.json().catch(function () { return null; }).then(function (body) {
        var data = body && body.success === true ? body.data : body;
        if (!r.ok || !data || !data.buckets) { throw new Error((body && body.data && body.data.message) || 'Sayılar şu an alınamadı.'); }
        return data;
      });
    }).then(function (data) {
      self.cache[period] = self.read(data);
      self.first = data.first || '';
      self.error = '';
      if (self.period === period) { self.draw(); }
    }).catch(function (e) {
      if (self.period !== period || self.cache[period]) { return; }
      self.error = e instanceof TypeError ? 'Bağlantı kurulamadı.' : e.message;
      self.draw();
    });
  };

  Screen.prototype.read = function (d) {
    d.people = d.people.map(function (r) { return { b: r[0], s: r[1], p: r[2], k: r[3], n: r[4] }; });
    d.visits = d.visits.map(function (r) { return { s: r[0], p: r[1], n: r[2] }; });
    d.before = d.before ? d.before.map(function (r) { return { s: r[0], p: r[1], k: r[2], n: r[3] }; }) : null;
    return d;
  };

  Screen.prototype.fits = function (r) { return !this.filter || r[this.filter[0]] === this.filter[1]; };

  Screen.prototype.name = function (d, key, i) { return key === 's' ? d.sources[i] : key === 'p' ? d.pages[i][0] : KINDS[i]; };

  /* Every answer numbers its sources and pages anew; a picked one is found again by what it is. */
  Screen.prototype.identity = function (d, key, i) { return key === 'p' ? (d.pages[i] || [])[1] : this.name(d, key, i); };
  Screen.prototype.settle = function (d) {
    var f = this.filter;
    var self = this;
    if (!f) { return; }
    var all = f[0] === 's' ? d.sources : f[0] === 'p' ? d.pages : KINDS;
    f[1] = all.map(function (x, i) { return self.identity(d, f[0], i); }).indexOf(f[2]);
    if (f[1] < 0) { this.filter = null; }
  };

  Screen.prototype.head = function () {
    var self = this;
    return '<div class="anz-head"><div><' + this.tag + '>Analiz</' + this.tag + '><p>Siteye kimler geldi, nereden geldi, kaçı ulaştı. Botlar ve yönetici girişleri sayılmaz.</p></div>'
      + '<div class="anz-date" data-date>' + this.date() + '</div></div>';
  };

  /* The chosen days stay while the browser tab is open, on every site. */
  Screen.prototype.kept = function () {
    var p = null;
    try { p = window.sessionStorage.getItem('analiz-donem'); } catch (e) { p = null; }
    return p && (CHOSEN.test(p) || PERIODS.some(function (x) { return x[0] === p; })) ? p : 'ay';
  };

  Screen.prototype.show = function (period) {
    this.period = period;
    this.cal = null;
    this.open = '';
    this.long = false;
    this.error = '';
    try { window.sessionStorage.setItem('analiz-donem', period); } catch (e) { /* only remembered for comfort */ }
    this.draw();
    this.load();
    this.focus('[data-open]');
  };

  Screen.prototype.redate = function () {
    var box = this.el.querySelector('[data-date]');
    if (box) { box.innerHTML = this.date(); this.paint(); }
  };

  Screen.prototype.called = function (period) {
    var found = PERIODS.filter(function (p) { return p[0] === period; })[0];
    return found ? found[1] : 'Seçilen günler';
  };

  /* The button with the days shown and, when open, the ready choices beside a calendar of two months. */
  Screen.prototype.date = function () {
    var self = this;
    var c = this.cal;
    var shown = range(this.period, this.first);
    var d = this.cache[this.period];
    var button = '<button type="button" class="anz-dbtn" data-open aria-haspopup="dialog" aria-expanded="' + !!c + '">' + icon('cal') + '<span><small>' + this.called(this.period) + '</small><b>' + span(shown[0], shown[1]) + '</b></span>'
      + (d && d.compared ? '<em>karşılaştırma: ' + span(d.compared[0], d.compared[1]) + '</em>' : '') + icon('dn', ' anz-ch') + '</button>';
    if (!c) { return button; }
    var limit = ' min="' + this.first + '" max="' + today() + '"';
    return button + '<div class="anz-pop" role="dialog" aria-label="Tarih seçimi"><div class="anz-pre">' + PERIODS.map(function (p) {
      var early = self.first && range(p[0], '')[1] < self.first;
      return '<button type="button" data-per="' + p[0] + '" aria-pressed="' + (c.period === p[0]) + '"' + (early ? ' disabled' : '') + '>' + p[1] + '</button>';
    }).join('') + '</div><div class="anz-cal"><div class="anz-dates"><label>Başlangıç<input type="date" data-day-of="a" value="' + c.a + '"' + limit + '></label><i>–</i><label>Bitiş<input type="date" data-day-of="b" value="' + (c.half ? '' : c.b) + '"' + limit + '></label></div>'
      + '<div class="anz-months">' + [-1, 0].map(function (step) { return self.month(monthOf(c.view, step), step); }).join('') + '</div>'
      + '<div class="anz-dend"><p>' + (c.half ? 'Şimdi bitiş gününü seç.' : this.first ? 'Ölçüm ' + brief(this.first, true) + ' günü başladı.' : '') + '</p><button type="button" class="anz-btn" data-cancel>Vazgeç</button><button type="button" class="anz-btn anz-pri" data-apply>Uygula</button></div></div></div>';
  };

  Screen.prototype.month = function (start, step) {
    var d = day(start);
    var count = day(later(monthOf(start, 1), -1)).getUTCDate();
    var lead = (d.getUTCDay() + 6) % 7;
    var t = today();
    var cells = '';
    var arrow = function (by, on, shape, label, extra) { return '<button type="button" class="anz-arrow' + extra + '" data-step="' + by + '" aria-label="' + label + '"' + (on ? '' : ' disabled') + '>' + icon(shape) + '</button>'; };
    var back = !this.first || start > monthOf(this.first);
    for (var i = 0; i < count; i++) {
      var v = later(start, i);
      cells += '<button type="button" data-day="' + v + '" aria-label="' + brief(v, true) + '"' + (i ? '' : ' style="grid-column-start:' + (lead + 1) + '"') + (v > t || (this.first && v < this.first) ? ' disabled' : '') + '><span>' + (i + 1) + '</span></button>';
    }
    return '<div class="anz-mon"><div class="anz-mh">' + arrow(-1, back, 'lt', 'Önceki ay', step ? '' : ' anz-lone') + '<b>' + MONTHS[d.getUTCMonth()] + ' ' + d.getUTCFullYear() + '</b>' + (step === 0 ? arrow(1, monthOf(start) < monthOf(t), 'rt', 'Sonraki ay', '') : '')
      + '</div><div class="anz-days">' + DAY.map(function (n) { return '<i>' + n + '</i>'; }).join('') + cells + '</div></div>';
  };

  /* Colours the chosen days; while the last day is still open, the days up to the pointer. */
  Screen.prototype.paint = function (pointed) {
    var c = this.cal;
    if (!c) { return; }
    var a = c.a;
    var b = c.half ? pointed || c.a : c.b;
    if (b < a) { a = b; b = c.a; }
    this.el.querySelectorAll('[data-day]').forEach(function (x) {
      var v = x.getAttribute('data-day');
      x.className = (v === a || v === b ? 'anz-end' : '') + (v > a && v < b ? ' anz-mid' : '') + (v === a && a !== b ? ' anz-from' : '') + (v === b && a !== b ? ' anz-to' : '');
      x.setAttribute('aria-pressed', String(v >= a && v <= b));
    });
  };

  Screen.prototype.type = function (side, value) {
    var c = this.cal;
    var t = today();
    value = value > t ? t : this.first && value < this.first ? this.first : value;
    c[side] = value;
    if (side === 'b' || c.half) { c.half = false; c.b = side === 'b' ? value : c.b < value ? value : c.b; }
    if (c.a > c.b) { c[side === 'a' ? 'b' : 'a'] = value; }
    c.period = '';
    c.view = c.b;
    this.redate();
    this.focus('[data-day-of="' + side + '"]');
  };

  Screen.prototype.calendar = function (hit) {
    var c = this.cal;
    var x;
    if (hit('[data-open]')) {
      var shown = range(this.period, this.first);
      this.cal = c ? null : { period: this.period, a: shown[0], b: shown[1], view: shown[1], half: false };
      this.redate();
      this.focus('[data-open]');
    } else if ((x = hit('[data-per]'))) {
      this.show(x.getAttribute('data-per'));
    } else if ((x = hit('[data-step]'))) {
      c.view = monthOf(c.view, Number(x.getAttribute('data-step')));
      this.redate();
      this.focus('[data-step="' + x.getAttribute('data-step') + '"]:not(:disabled)');
    } else if ((x = hit('[data-day]'))) {
      var v = x.getAttribute('data-day');
      if (c.half) {
        c.b = v < c.a ? c.a : v;
        c.a = v < c.a ? v : c.a;
      } else {
        c.a = c.b = v;
      }
      c.half = !c.half;
      c.period = '';
      this.redate();
      this.focus('[data-day="' + v + '"]');
    } else if (hit('[data-apply]')) {
      this.show(c.period || c.a + '_' + c.b);
    } else if (hit('[data-cancel]')) {
      this.cal = null;
      this.redate();
      this.focus('[data-open]');
    }
  };

  Screen.prototype.tabs = function (d) {
    var self = this;
    if (!d.traffic) { return ''; }
    return '<div class="anz-tabs" role="group" aria-label="Görünüm">' + VIEWS.map(function (v) {
      return '<button type="button" data-view="' + v[0] + '" aria-pressed="' + (self.view === v[0]) + '">' + v[1] + '</button>';
    }).join('') + '</div>';
  };

  Screen.prototype.notes = function (d) {
    var f = this.filter;
    return (d.state === 'off' ? '<div class="anz-filt"><span>Ölçüm kapalı, sayılar kapandığı güne kadar.</span></div>' : '')
      + (f ? '<div class="anz-filt"><span>Yalnız <b>' + esc(this.name(d, f[0], f[1])) + '</b> gösteriliyor.</span><button type="button" data-clear>Hepsini göster</button></div>' : '');
  };

  Screen.prototype.draw = function () {
    var self = this;
    var el = this.el;
    var d = this.cache[this.period];
    if (!d) {
      el.innerHTML = this.head() + '<div class="anz-wait" role="status">' + (this.error ? '<p>' + esc(this.error) + '</p><button type="button" class="anz-btn" data-again>Yeniden dene</button>' : '<p>Sayılar geliyor.</p>') + '</div>';
      return;
    }
    if (!d.since) {
      el.innerHTML = this.head() + '<div class="anz-wait"><p>' + (d.state === 'off' ? 'Bu sitede ölçüm kapalı.' : 'Ölçüm açık. İlk ziyaret gelince sayılar burada görünür.') + '</p></div>';
      return;
    }
    this.settle(d);
    if (this.view === 'ziyaret' && d.traffic) { this.traffic(d); return; }

    var f = this.filter;
    var now = d.people.filter(function (r) { return self.fits(r); });
    var total = sum(now);
    var kinds = by(now, 'k');
    var visits = sum(d.visits.filter(function (r) { return !f || f[0] === 'k' || r[f[0]] === f[1]; }));
    var list = d.recent.filter(function (r) { return self.fits(r); });
    var shown = list.slice(0, this.long ? LONG : SHORT);

    el.innerHTML = this.head() + this.tabs(d) + this.notes(d)
      + '<div class="anz-lead"><div><div class="anz-big">' + whole(total) + '</div><p class="anz-what">kişi ulaştı</p><p class="anz-cmp">' + this.compare(d, total, d.before && sum(d.before.filter(function (r) { return self.fits(r); }))) + '</p>'
      + '<div class="anz-kinds">' + KINDS.map(function (k, i) {
        return '<button type="button" data-f="k' + i + '" aria-pressed="' + (!!f && f[0] === 'k' && f[1] === i) + '">' + icon(KIND_ICONS[i]) + k + '<b>' + whole(kinds[i] || 0) + '</b></button>';
      }).join('') + '</div>'
      + '<p class="anz-rate"><b>' + whole(visits) + '</b> ziyaret. Her 100 ziyaretten <b>' + one(visits ? Math.min(100, total / visits * 100) : 0) + '</b> kişi ulaştı.</p></div>'
      + '<div class="anz-chart" data-chart></div></div>'
      + (d.people.length ? '<section class="anz-s"><div class="anz-sh"><h2>Nereden geldi, neye baktı, nasıl ulaştı</h2><p>Birine dokun, bütün sayfa ona göre süzülsün.</p></div><div class="anz-flow" data-flow></div></section>' : '')
      + '<section class="anz-s"><div class="anz-sh"><h2>Son temaslar</h2>' + (list.length ? '<p>Satırı açınca kişinin sitedeki yolu görünür.</p>' : '') + '</div><div class="anz-box">'
      + (list.length ? shown.map(function (c) { return self.row(d, c); }).join('') : '<p class="anz-empty">Bu dönemde temas yok.</p>')
      + (list.length > SHORT ? '<button type="button" class="anz-more" data-all>' + (this.long ? 'Kısa listeye dön' : 'Daha fazla göster') + '</button>' : '') + '</div></section>'
      + this.pages(d, now);

    this.chart(el.querySelector('[data-chart]'), this.bars(d, now), 'temas', function (b) {
      return whole(b.n) + ' kişi ulaştı' + (b.n ? '<br>' + KINDS.map(function (k, j) { return b.k[j] ? k + ' ' + b.k[j] : ''; }).filter(Boolean).join(', ') : '');
    });
    if (d.people.length) { this.flow(el.querySelector('[data-flow]'), d); }
  };

  Screen.prototype.compare = function (d, total, before) {
    if (!d.before) { return esc(d.label) + '.' + (d.partial ? ' Ölçüm ' + esc(d.since) + ' günü başladı, daha öncesi yok.' : ''); }
    var change = before >= 10 ? Math.round((total - before) / before * 100) : 0;
    return esc(d.label) + '. ' + esc(d.before_label) + ' ' + whole(before)
      + (change ? ', <b' + (change < 0 ? ' class="anz-dn"' : '') + '>%' + whole(Math.abs(change)) + ' ' + (change < 0 ? 'azaldı' : 'arttı') + '</b>' : '') + '.';
  };

  Screen.prototype.row = function (d, c) {
    var key = [c.w, c.k, d.sources[c.s], d.pages[c.p][1]].join('|');
    var open = this.open === key;
    return '<div><button type="button" class="anz-ct" data-row="' + esc(key) + '" aria-expanded="' + open + '"><span class="anz-mut anz-t">' + esc(c.w) + '</span><b>' + icon(KIND_ICONS[c.k]) + KINDS[c.k] + '</b>'
      + '<span class="anz-src">' + esc(d.sources[c.s]) + '</span><span class="anz-pg">' + esc(d.pages[c.p][0]) + '</span><span class="anz-st"><i class="anz-dot' + (c.ok ? ' anz-ok' : '') + '"></i>' + esc(c.t) + '</span>' + icon('dn', ' anz-ch') + '</button>'
      + (open ? '<div class="anz-way"><ol>' + c.way.map(function (w) { return '<li><time>' + esc(w[0]) + '</time><span>' + esc(w[1]) + '</span></li>'; }).join('') + '</ol></div>' : '') + '</div>';
  };

  Screen.prototype.pages = function (d, now) {
    var f = this.filter;
    var seen = by(d.visits.filter(function (r) { return !f || f[0] !== 's' || r.s === f[1]; }), 'p');
    var reached = by(now, 'p');
    var rows = d.pages.map(function (p, i) { return { name: p[0], path: p[1], i: i, v: seen[i] || 0, c: reached[i] || 0 }; })
      .filter(function (r) { return (r.v || r.c) && (!f || f[0] !== 'p' || f[1] === r.i); });
    if (!rows.length) { return ''; }
    rows.forEach(function (r) { r.v = Math.max(r.v, r.c); r.r = r.v ? r.c / r.v * 100 : 0; });
    rows.sort(function (a, b) { return (a.path === '') - (b.path === '') || b.v - a.v; });
    var most = Math.max.apply(null, rows.map(function (r) { return r.r; }).concat([1]));
    var average = sum(rows.map(function (r) { return { n: r.c }; })) / Math.max(1, sum(rows.map(function (r) { return { n: r.v }; }))) * 100;
    var names = {};
    rows.forEach(function (r) { names[r.name] = (names[r.name] || 0) + 1; });
    return '<section class="anz-s"><div class="anz-sh"><h2>Hangi sayfa temas getiriyor</h2><p>Ziyaretin ilk açtığı sayfaya göre.</p></div><div class="anz-box"><table class="anz-stk"><thead><tr><th>Sayfa</th><th class="anz-n">Ziyaret</th><th class="anz-n">Temas</th><th class="anz-n">100 ziyarette temas</th></tr></thead><tbody>'
      + rows.map(function (r) {
        var weak = r.path !== '' && r.v >= 60 && r.r < average / 2 && (!f || f[0] !== 'k');
        return '<tr><td class="anz-k">' + esc(r.name) + (weak ? ' <span class="anz-tag">Çok bakılıyor, az arıyorlar</span>' : '') + (names[r.name] > 1 && r.path ? '<small>' + esc(r.path) + '</small>' : '') + '</td>'
          + '<td class="anz-n anz-w"><span class="anz-lab">Ziyaret </span>' + whole(r.v) + '<span class="anz-lab">, temas ' + whole(r.c) + '</span></td><td class="anz-n anz-hidem">' + whole(r.c) + '</td>'
          + '<td class="anz-n anz-w"><div class="anz-meter"><span><i style="width:' + (r.r / most * 100) + '%"></i></span><em>' + one(r.r) + '</em></div></td></tr>';
      }).join('') + '</tbody></table></div></section>';
  };

  Screen.prototype.bars = function (d, rows) {
    var bars = d.buckets.map(function (b) { return { short: b[0], full: b[1], n: 0, k: [0, 0, 0] }; });
    rows.forEach(function (r) { if (bars[r.b]) { bars[r.b].n += r.n; bars[r.b].k[r.k] += r.n; } });
    return bars;
  };

  Screen.prototype.chart = function (el, bars, what, tell) {
    var W = el.clientWidth;
    var H = el.clientHeight;
    if (!W || !H) { return; }
    var most = Math.max.apply(null, bars.map(function (b) { return b.n; }).concat([3]));
    var tens = Math.pow(10, Math.floor(Math.log10(most / 4)));
    var step = Math.max(1, [1, 2, 5, 10].filter(function (x) { return x * tens >= most / 4; })[0] * tens);
    var top = Math.ceil(most / step) * step;
    var base = H - 26;
    var y = function (v) { return base - v / top * (base - 14); };
    var left = 14 + whole(top).length * 8 + 6;
    var slot = (W - left) / bars.length;
    var w = Math.max(2, Math.min(22, slot - 3));
    var every = Math.ceil(bars.length / (W < 460 ? 6 : 13));
    var g = '';
    for (var v = 0; v <= top; v += step) {
      g += '<line x1="' + left + '" x2="' + W + '" y1="' + y(v) + '" y2="' + y(v) + '" class="anz-grid' + (v ? '' : ' anz-zero') + '"/><text x="' + (left - 10) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + whole(v) + '</text>';
    }
    g += bars.map(function (b, i) {
      var x = left + i * slot + (slot - w) / 2;
      var h = base - y(b.n);
      var r = Math.min(4, h, w / 2);
      return '<rect class="anz-hit" data-b="' + i + '" x="' + (left + i * slot) + '" y="0" width="' + slot + '" height="' + base + '"/>'
        + (h ? '<path class="anz-bar" d="M' + x + ' ' + base + 'V' + (base - h + r) + 'q0-' + r + ' ' + r + '-' + r + 'H' + (x + w - r) + 'q' + r + ' 0 ' + r + ' ' + r + 'V' + base + 'z"/>' : '')
        + ((bars.length - 1 - i) % every === 0 ? '<text x="' + Math.max(left + 12, Math.min(W - 16, left + i * slot + slot / 2)) + '" y="' + (H - 6) + '" text-anchor="middle">' + esc(b.short) + '</text>' : '');
    }).join('');
    el.innerHTML = '<svg role="img" aria-label="Döneme göre ' + what + ' sayısı, en çok ' + most + '">' + g + '</svg><div class="anz-tip" hidden></div>';
    var tip = el.querySelector('.anz-tip');
    el.querySelectorAll('.anz-hit').forEach(function (hit) {
      var i = Number(hit.getAttribute('data-b'));
      var b = bars[i];
      hit.addEventListener('pointerenter', function () {
        tip.hidden = false;
        tip.innerHTML = '<b>' + esc(b.full) + '</b>' + tell(b);
        var half = tip.offsetWidth / 2;
        tip.style.left = Math.max(half, Math.min(W - half, left + (i + 0.5) * slot)) + 'px';
        tip.style.top = Math.max(tip.offsetHeight, y(b.n) - 8) + 'px';
      });
      hit.addEventListener('pointerleave', function () { tip.hidden = true; });
    });
  };

  /*
   * The visits side. Every row of d.traffic carries its source, so one source can be shown alone:
   * rows [bar, source, visits, seconds, pages, left after one page, reached], hours [source, day, hour, visits, reached],
   * devices [source, device, visits, seconds, reached], campaigns [name, source, visits, seconds, reached],
   * views [page, source, times opened, seconds, times with a known length], again [source, known, came before].
   */
  Screen.prototype.traffic = function (d) {
    var self = this;
    var el = this.el;
    var t = d.traffic;
    var f = this.filter;
    var of = function (i) { return function (r) { return !f || r[i] === f[1]; }; };
    var rows = t.rows.filter(of(1));
    var visits = total(rows, 2);
    var devices = t.devices.filter(of(0));
    var again = t.again.filter(of(0));
    var known = total(again, 1);
    var oneDay = d.from === d.to;
    var facts = [
      ['Ortalama kalma süresi', time(total(rows, 3) / visits)],
      ['Ziyaret başına sayfa', one(total(rows, 4) / visits)],
      ['Tek sayfaya bakıp çıkan', share(total(rows, 5), visits)],
      ['Telefondan gelen', share(total(devices.filter(function (r) { return r[1] === 0; }), 2), visits)]
    ];
    if (known) { facts.push(['Daha önce de gelmiş', share(total(again, 2), known)]); }
    var group = function (list, key, name, pick) {
      var o = {};
      list.forEach(function (r) {
        var k = r[key];
        o[k] = o[k] || { name: name(k), f: pick ? pick + k : '', n: 0, t: 0, c: 0 };
        o[k].n += r[2]; o[k].t += r[3]; o[k].c += r[4];
      });
      return Object.keys(o).map(function (k) { return o[k]; }).sort(function (a, b) { return b.n - a.n; });
    };
    var sources = group(t.rows.filter(of(1)).map(function (r) { return [r[1], 0, r[2], r[3], r[6]]; }), 0, function (k) { return d.sources[k]; }, 's');
    var campaigns = t.campaigns.filter(of(1)).map(function (r) { return { name: r[0], f: '', n: r[2], t: r[3], c: r[4] }; });
    var before = t.before ? total(t.before.filter(of(0)), 1) : null;

    el.innerHTML = this.head() + this.tabs(d) + this.notes(d)
      + '<div class="anz-lead"><div><div class="anz-big">' + whole(visits) + '</div><p class="anz-what">ziyaret</p><p class="anz-cmp">' + this.compare(d, visits, before) + '</p>'
      + (visits ? '<dl class="anz-facts">' + facts.map(function (x) { return '<div><dt>' + x[0] + '</dt><dd>' + x[1] + '</dd></div>'; }).join('') + '</dl>' : '') + '</div>'
      + '<div class="anz-chart" data-chart></div></div>'
      + (visits ? '' : '<p class="anz-empty">Bu dönemde ziyaret yok.</p>')
      + this.table('Nereden geldiler', f ? '' : 'Birine dokun, bütün sayfa ona göre süzülsün.', 'Kaynak', sources)
      + this.readPages(d, of)
      + (oneDay || !visits ? '' : '<section class="anz-s"><div class="anz-sh"><h2>Hangi gün, hangi saatte geliyorlar</h2><p data-peak></p></div><div class="anz-heat" data-heat></div></section>')
      + this.table('Reklam kampanyaları', '', 'Kampanya', campaigns)
      + this.table('Hangi cihazdan geldiler', '', 'Cihaz', group(devices, 1, function (k) { return DEVICES[k]; }, ''));

    var bars = d.buckets.map(function (b) { return { short: b[0], full: b[1], n: 0, c: 0 }; });
    rows.forEach(function (r) { if (bars[r[0]]) { bars[r[0]].n += r[2]; bars[r[0]].c += r[6]; } });
    this.chart(el.querySelector('[data-chart]'), bars, 'ziyaret', function (b) { return whole(b.n) + ' ziyaret<br>' + whole(b.c) + ' kişi ulaştı'; });
    if (!oneDay && visits) { this.heat(el.querySelector('[data-heat]'), el.querySelector('[data-peak]'), t.hours.filter(of(0)), this.weekdays(d)); }
  };

  /* Visits by something: how many, how long they stayed, how many of them reached the business. */
  Screen.prototype.table = function (title, note, first, rows) {
    var f = this.filter;
    if (!rows.length) { return ''; }
    var most = Math.max.apply(null, rows.map(function (r) { return r.n; }));
    return '<section class="anz-s"><div class="anz-sh"><h2>' + title + '</h2>' + (note ? '<p>' + note + '</p>' : '') + '</div><div class="anz-box"><table class="anz-stk anz-vis"><thead><tr><th>' + first + '</th><th class="anz-n">Ziyaret</th><th class="anz-n">Ortalama kalma</th><th class="anz-n">Ulaşan</th><th class="anz-n">100 ziyarette ulaşan</th></tr></thead><tbody>'
      + rows.map(function (r) {
        var name = r.f ? '<button type="button" class="anz-link" data-f="' + r.f + '" aria-pressed="' + !!f + '">' + esc(r.name) + '</button>' : esc(r.name);
        return '<tr><td class="anz-k">' + name + '</td><td class="anz-n anz-w"><div class="anz-meter"><span><i style="width:' + (r.n / most * 100) + '%"></i></span><em>' + whole(r.n) + '</em></div></td>'
          + '<td class="anz-n anz-w"><span class="anz-lab">Ortalama </span>' + time(r.t / r.n) + '<span class="anz-lab">, ' + (r.c ? whole(r.c) + ' kişi ulaştı' : 'ulaşan yok') + '</span></td>'
          + '<td class="anz-n anz-hidem">' + whole(r.c) + '</td><td class="anz-n anz-hidem">' + one(Math.min(100, r.c / r.n * 100)) + '</td></tr>';
      }).join('') + '</tbody></table></div></section>';
  };

  Screen.prototype.readPages = function (d, of) {
    var t = d.traffic;
    var rows = t.pages.map(function (p) { return { name: p[0], path: p[1], n: 0, t: 0, timed: 0 }; });
    t.views.filter(of(1)).forEach(function (r) { var x = rows[r[0]]; x.n += r[2]; x.t += r[3]; x.timed += r[4]; });
    rows = rows.filter(function (r) { return r.n; }).sort(function (a, b) { return b.n - a.n; });
    if (!rows.length) { return ''; }
    var most = rows[0].n;
    var timed = rows.some(function (r) { return r.timed; });
    var names = {};
    rows.forEach(function (r) { names[r.name] = (names[r.name] || 0) + 1; });
    return '<section class="anz-s"><div class="anz-sh"><h2>En çok bakılan sayfalar</h2></div><div class="anz-box"><table class="anz-stk anz-vis"><thead><tr><th>Sayfa</th><th class="anz-n">Açılma</th>' + (timed ? '<th class="anz-n">Ortalama kalma</th>' : '') + '</tr></thead><tbody>'
      + rows.slice(0, this.long ? LONG : TOP).map(function (r) {
        return '<tr><td class="anz-k">' + esc(r.name) + (names[r.name] > 1 ? '<small>' + esc(r.path) + '</small>' : '') + '</td><td class="anz-n anz-w"><div class="anz-meter"><span><i style="width:' + (r.n / most * 100) + '%"></i></span><em>' + whole(r.n) + '</em></div></td>'
          + (timed ? '<td class="anz-n anz-w"><span class="anz-lab">Ortalama </span>' + (r.timed ? time(r.t / r.timed) : '<span class="anz-mut">Belli değil</span>') + '</td>' : '') + '</tr>';
      }).join('') + '</tbody></table>' + (rows.length > TOP ? '<button type="button" class="anz-more" data-all>' + (this.long ? 'Kısa listeye dön' : 'Daha fazla göster') + '</button>' : '') + '</div></section>';
  };

  /* The days of the week that fall into the shown days: a day that was not measured is not an empty day. */
  Screen.prototype.weekdays = function (d) {
    var out = [];
    for (var v = d.from; v <= d.to && out.length < 7; v = later(v, 1)) { out.push((day(v).getUTCDay() + 6) % 7); }
    return out.sort();
  };

  Screen.prototype.heat = function (el, peak, rows, weekdays) {
    var cell = DAYS.map(function () { return Array.apply(null, Array(24)).map(function () { return { n: 0, c: 0 }; }); });
    rows.forEach(function (r) { cell[r[1]][r[2]].n += r[3]; cell[r[1]][r[2]].c += r[4]; });
    var most = 0;
    var at = [0, 0];
    cell.forEach(function (day, i) { day.forEach(function (x, h) { if (x.n > most) { most = x.n; at = [i, h]; } }); });
    var hour = function (h) { return (h < 10 ? '0' : '') + h + ':00'; };
    var span = function (h) { return hour(h) + ' - ' + hour((h + 1) % 24); };
    // A busiest hour is named only when there is enough to speak of one.
    var says = most >= 5 && total(rows, 3) >= 100 ? 'En yoğun saat ' + DAYS[at[0]] + ' ' + span(at[1]) + '.' : '';
    peak.textContent = says;
    var head = '<span></span>';
    for (var h = 0; h < 24; h++) { head += '<span class="anz-hh">' + (h % 3 ? '' : (h < 10 ? '0' : '') + h) + '</span>'; }
    el.innerHTML = '<div class="anz-hg" role="img" aria-label="Güne ve saate göre ziyaret. ' + says + '">' + head + weekdays.map(function (i) {
      return '<span class="anz-hd"><span>' + DAYS[i] + '</span><em>' + DAY[i] + '</em></span>' + cell[i].map(function (x, h2) {
        return '<b data-c="' + i + '.' + h2 + '">' + (x.n ? '<i style="opacity:' + (0.14 + 0.86 * x.n / most).toFixed(2) + '"></i>' : '') + '</b>';
      }).join('');
    }).join('') + '</div><p class="anz-key" aria-hidden="true">Az<span><i style="opacity:.14"></i></span><span><i style="opacity:.4"></i></span><span><i style="opacity:.7"></i></span><span><i></i></span>Çok</p><div class="anz-tip" hidden></div>';
    var tip = el.querySelector('.anz-tip');
    el.querySelectorAll('[data-c]').forEach(function (b) {
      var key = b.getAttribute('data-c').split('.').map(Number);
      var x = cell[key[0]][key[1]];
      b.addEventListener('pointerenter', function () {
        tip.hidden = false;
        tip.innerHTML = '<b>' + DAYS[key[0]] + ' ' + span(key[1]) + '</b>' + (x.n ? whole(x.n) + ' ziyaret, ' + (x.c ? whole(x.c) + ' kişi ulaştı' : 'ulaşan yok') : 'Ziyaret yok');
        var half = tip.offsetWidth / 2;
        tip.style.left = Math.max(half, Math.min(el.clientWidth - half, b.offsetLeft + b.offsetWidth / 2)) + 'px';
        tip.style.top = Math.max(tip.offsetHeight - 40, b.offsetTop - 6) + 'px';
      });
      b.addEventListener('pointerleave', function () { tip.hidden = true; });
    });
  };

  /* Columns of the drawing: the biggest ones by name, the rest in one that cannot be picked. */
  Screen.prototype.columns = function (d) {
    var self = this;
    var f = this.filter;
    return ['s', 'p', 'k'].map(function (key) {
      var n = by(d.people, key);
      var all = Object.keys(n).map(function (i) { return { k: key, i: Number(i), name: self.name(d, key, Number(i)), v: n[i], of: [Number(i)] }; }).sort(function (a, b) { return b.v - a.v; });
      var most = key === 'p' ? 7 : 8;
      if (all.length <= most) { return all; }
      var keep = all.slice(0, most - 1);
      if (f && f[0] === key && !keep.some(function (x) { return x.i === f[1]; })) {
        keep[keep.length - 1] = all.filter(function (x) { return x.i === f[1]; })[0] || keep[keep.length - 1];
      }
      var rest = all.filter(function (x) { return keep.indexOf(x) < 0; });
      keep.push({ k: key, i: -1, name: key === 'p' ? 'Diğer ' + rest.length + ' sayfa' : 'Diğerleri', v: sum(rest.map(function (x) { return { n: x.v }; })), of: rest.map(function (x) { return x.i; }) });
      return keep;
    });
  };

  Screen.prototype.flow = function (el, d) {
    var self = this;
    var f = this.filter;
    var W = el.clientWidth;
    var cols = this.columns(d);
    var total = sum(d.people) || 1;
    var chosen = function (x) { return !!f && x.i >= 0 && f[0] === x.k && f[1] === x.i; };
    var inside = function (x) { return function (r) { return x.of.indexOf(r[x.k]) >= 0; }; };
    if (!W) { return; }
    if (W < 720) {
      el.innerHTML = '<div class="anz-fcols">' + cols.map(function (c, j) {
        return '<div><h3>' + ['Nereden geldi', 'Neye baktı', 'Nasıl ulaştı'][j] + '</h3>' + c.map(function (x) {
          var tag = x.i < 0 ? 'div' : 'button type="button" data-f="' + x.k + x.i + '" aria-pressed="' + chosen(x) + '"';
          return '<' + tag + ' class="anz-fr"><span>' + esc(x.name) + '</span><b>' + whole(x.v) + '</b><i style="width:' + (x.v / c[0].v * 100) + '%"></i></' + (x.i < 0 ? 'div' : 'button') + '>';
        }).join('') + '</div>';
      }).join('') + '</div>';
      return;
    }
    var H = Math.max(240, Math.min(400, Math.max(cols[0].length, cols[1].length) * 58));
    var gap = 12;
    var least = 30;
    var need = function (c, s) { return c.reduce(function (a, x) { return a + Math.max(least, x.v * s); }, 0) + gap * (c.length - 1); };
    var s = H / total;
    while (s > 0.001 && cols.some(function (c) { return need(c, s) > H; })) { s *= 0.985; }
    var X = [[176, 184], [W / 2 - 124, W / 2 + 124], [W - 150, W - 142]];
    cols.forEach(function (c, j) {
      var h = need(c, s);
      var g = c.length > 1 ? gap + (H - h) / (c.length - 1) : 0;
      var y = c.length > 1 ? 0 : (H - h) / 2;
      if (g > 44) { y = (g - 44) * (c.length - 1) / 2; g = 44; }
      c.forEach(function (x) {
        x.h = Math.max(least, x.v * s);
        x.y = y;
        x.a = x.b = y + (x.h - x.v * s) / 2;
        y += x.h + g;
      });
    });
    var link = function (A, B, j) {
      var out = '';
      A.forEach(function (a) {
        B.forEach(function (b) {
          var rows = d.people.filter(inside(a)).filter(inside(b));
          var v = sum(rows);
          if (!v) { return; }
          var w = v * s;
          var ya = a.b + w / 2;
          var yb = b.a + w / 2;
          a.b += w;
          b.a += w;
          var x1 = X[j][1];
          var x2 = X[j + 1][0];
          var m = (x1 + x2) / 2;
          var path = 'd="M' + x1 + ' ' + ya + 'C' + m + ' ' + ya + ' ' + m + ' ' + yb + ' ' + x2 + ' ' + yb + '"';
          var on = f ? sum(rows.filter(function (r) { return self.fits(r); })) : 0;
          out += '<path class="anz-rb' + (f ? ' anz-off' : '') + '" data-l="' + a.k + a.i + ' ' + b.k + b.i + '" ' + path + ' stroke-width="' + Math.max(1, w) + '"/>'
            + (on ? '<path class="anz-rb anz-on" ' + path + ' stroke-width="' + Math.max(1, on * s) + '"/>' : '');
        });
      });
      return out;
    };
    var ribbons = link(cols[0], cols[1], 0) + link(cols[1], cols[2], 1);
    var node = function (x, j) {
      var middle = x.y + x.h / 2;
      var bh = Math.max(3, x.v * s);
      var by0 = middle - bh / 2;
      var n = f && f[0] !== x.k ? sum(d.people.filter(inside(x)).filter(function (r) { return self.fits(r); })) : x.v;
      var off = f && (f[0] === x.k ? !chosen(x) : !n);
      var at = 'class="anz-nd' + (off ? ' anz-off' : '') + (chosen(x) ? ' anz-sel' : '') + (x.i < 0 ? ' anz-rest' : '') + '"' + (x.i < 0 ? '' : ' data-f="' + x.k + x.i + '" tabindex="0" role="button" aria-pressed="' + chosen(x) + '"') + ' aria-label="' + esc(x.name) + ', ' + n + ' temas" data-k="' + x.k + x.i + '"';
      var title = '<title>' + esc(x.name) + '</title>';
      if (j === 1) {
        return '<g ' + at + '>' + title + '<rect class="anz-p" x="' + X[1][0] + '" y="' + (x.y + 0.5) + '" width="248" height="' + (x.h - 1) + '" rx="8"/><text x="' + (X[1][0] + 14) + '" y="' + (middle + 5) + '">' + esc(cut(x.name, 26)) + '</text><text class="anz-num" x="' + (X[1][1] - 14) + '" y="' + (middle + 5) + '" text-anchor="end">' + whole(n) + '</text></g>';
      }
      if (j === 0) {
        return '<g ' + at + '>' + title + '<rect x="0" y="' + x.y + '" width="184" height="' + x.h + '" fill="transparent"/><rect class="anz-b" x="176" y="' + by0 + '" width="8" height="' + bh + '" rx="2"/><text x="0" y="' + (middle + 5) + '">' + esc(cut(x.name, 17)) + '</text><text class="anz-num" x="162" y="' + (middle + 5) + '" text-anchor="end">' + whole(n) + '</text></g>';
      }
      return '<g ' + at + '>' + title + '<rect x="' + X[2][0] + '" y="' + x.y + '" width="150" height="' + x.h + '" fill="transparent"/><rect class="anz-b" x="' + X[2][0] + '" y="' + by0 + '" width="8" height="' + bh + '" rx="2"/><text x="' + (X[2][1] + 14) + '" y="' + (middle + 5) + '">' + esc(x.name) + '</text><text class="anz-num" x="' + W + '" y="' + (middle + 5) + '" text-anchor="end">' + whole(n) + '</text></g>';
    };
    el.innerHTML = '<svg height="' + H + '" viewBox="0 0 ' + W + ' ' + H + '" role="group" aria-label="Kaynak, sayfa ve temas akışı">' + ribbons + cols.map(function (c, j) { return c.map(function (x) { return node(x, j); }).join(''); }).join('') + '</svg>';
    if (f) { return; }
    var paths = el.querySelectorAll('.anz-rb');
    el.querySelectorAll('.anz-nd').forEach(function (n) {
      var key = n.getAttribute('data-k');
      n.addEventListener('pointerenter', function () { paths.forEach(function (p) { p.classList.add(p.getAttribute('data-l').split(' ').indexOf(key) >= 0 ? 'anz-on' : 'anz-off'); }); });
      n.addEventListener('pointerleave', function () { paths.forEach(function (p) { p.classList.remove('anz-on', 'anz-off'); }); });
    });
  };

  function scan() {
    document.querySelectorAll('[data-analiz]').forEach(function (el) {
      if (!el.anzScreen) { el.anzScreen = new Screen(el); }
    });
  }

  window.siteAnaliz = scan;
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', scan); } else { scan(); }
})();
