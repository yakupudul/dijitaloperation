(function (w, d, c) {
  if (w.__siteVisit) { return; }
  w.__siteVisit = 1;
  var n = w.navigator, l = w.location, store = null, memory = {};
  try { store = w.localStorage; if (store.getItem('_sx')) { return; } } catch (e) { store = null; }

  function read(k) { try { return JSON.parse(store ? store.getItem(k) : memory[k]) || null; } catch (e) { return null; } }
  function write(k, v) { var s = JSON.stringify(v); memory[k] = s; try { if (store) { store.setItem(k, s); } } catch (e) {} }
  function host(u) { return (String(u || '').split('/')[2] || '').replace(/^www\./, '').replace(/:\d+$/, ''); }
  function id() { var s = '', a = 'abcdefghijklmnopqrstuvwxyz0123456789', b = new Uint8Array(20), i; try { w.crypto.getRandomValues(b); } catch (e) { for (i = 0; i < 20; i++) { b[i] = Math.random() * 256; } } for (i = 0; i < 20; i++) { s += a.charAt(b[i] % 36); } return s; }

  var KEYS = /^(gclid|gbraid|wbraid|gad_source|gad_campaignid|fbclid|msclkid|ttclid|utm_(source|medium|campaign|term|content))$/;
  function params() {
    var o = {};
    l.search.replace(/[?&]([^=&]+)=([^&#]*)/g, function (all, k, v) { if (KEYS.test(k) && v) { try { o[k] = decodeURIComponent(v.replace(/\+/g, ' ')).slice(0, 250); } catch (e) {} } });
    return o;
  }

  var v = null;
  function visit() {
    var now = Date.now(), old = read('_sv'), q = params(), r = d.referrer || '', click = q.gclid || q.gbraid || q.wbraid || '', from, had;
    if (host(r) === host(l.href)) { r = ''; }
    if (old && old.i && now - old.t < 18e5 && !(click && click !== old.c)) { return old; }
    from = { r: r.split(/[?#]/)[0].slice(0, 300), q: q, p: l.pathname.slice(0, 390), m: c.n };
    if (store) { from.b = old && old.i ? 1 : 0; }
    if (from.r || Object.keys(q).length) {
      write('_ss', { t: now, r: from.r, q: q });
    } else {
      had = read('_ss');
      if (had && now - had.t < 2592e6) { from.o = { r: had.r, q: had.q }; }
    }
    return { i: id(), t: now, c: click, s: from };
  }

  function send(e, x) {
    var b, k;
    v.t = Date.now();
    write('_sv', v);
    b = { v: v.i, e: e, p: l.pathname.slice(0, 390), n: c.n, s: v.s, w: (w.screen || {}).width || 0, a: n.webdriver ? 1 : 0, c: (n.connection || {}).type === 'cellular' ? 1 : 0 };
    for (k in x || {}) { b[k] = x[k]; }
    b = JSON.stringify(b);
    try { if (n.sendBeacon && n.sendBeacon(c.u, b)) { return; } } catch (z) {}
    try { w.fetch(c.u, { method: 'POST', body: b, keepalive: true, mode: 'no-cors', credentials: 'omit' }); } catch (z) {}
  }

  function wake() { if (Date.now() - v.t > 18e5) { v = visit(); send('sayfa'); } }

  var CONTACT = { whatsapp: 1, arama: 1, form: 1 }, last = {};
  function hit(k, x) {
    var now = Date.now(), done, o = { x: x || '' };
    if (!v || !k || now - (last[k] || 0) < 1500) { return; }
    last[k] = now;
    wake();
    if (CONTACT[k]) {
      done = read('_sc') || {};
      if (done[k] && now - done[k] < 864e5) { o.g = 1; } else { done[k] = now; write('_sc', done); }
    }
    send(k, o);
  }

  function link(h) {
    var m;
    h = String(h || '').trim();
    if (/^tel:/i.test(h)) { return ['arama', h.slice(4).replace(/[^\d+]/g, '')]; }
    if (/^mailto:/i.test(h)) { return ['eposta', '']; }
    if (/^whatsapp:\/\/send|^(https?:)?\/\/((api|web|www)\.)?whatsapp\.com\/(send|message)|^(https?:)?\/\/(www\.)?wa\.(me|link)\/./i.test(h)) {
      m = h.match(/(?:wa\.me\/|phone=)([^&?#\/]*)/i);
      try { m = m ? decodeURIComponent(m[1]).replace(/\D/g, '') : ''; } catch (e) { m = ''; }
      return m.length > 6 || /wa\.link\/|\/message\//i.test(h) ? ['whatsapp', m.length > 6 ? m : ''] : null;
    }
    if (/^(https?:)?\/\/(maps\.app\.goo\.gl|goo\.gl\/maps|g\.co\/maps|g\.page|share\.google|maps\.google\.|(www\.)?google\.[a-z.]+\/maps|maps\.apple\.com|yandex\.[a-z.]+\/(maps|harita))/i.test(h)) { return ['yol', '']; }
    return null;
  }

  var touched = 0;
  function clicked(e) {
    var path, el, i, j, k, h, m, rules = c.r || [];
    if (e.type === 'auxclick' && e.button !== 1) { return; }
    if (!e.isTrusted && !(n.userActivation ? n.userActivation.isActive : Date.now() - touched < 2000)) { return; }
    path = e.composedPath ? e.composedPath() : [];
    if (!path.length) { for (el = e.target; el; el = el.parentNode) { path.push(el); } }
    for (i = 0; i < path.length && i < 16; i++) {
      el = path[i];
      if (!el || !el.getAttribute) { continue; }
      k = link(el.getAttribute('href') || el.getAttribute('xlink:href') || el.getAttribute('data-href') || el.getAttribute('data-url') || el.getAttribute('data-link'));
      h = k ? '' : el.getAttribute('onclick');
      if (h) { m = h.match(/(tel:|whatsapp:\/\/|https?:\/\/((api|web)\.whatsapp\.com|wa\.me|wa\.link)\/)[^'"\s)]*/i); k = m ? link(m[0]) : null; }
      if (k) { hit(k[0], k[1]); return; }
      for (j = 0; j < rules.length; j++) { try { if (el.matches(rules[j].q)) { hit(rules[j].e, ''); return; } } catch (z) {} }
    }
  }

  var LATER = '.wpcf7-form,.elementor-form,.wpforms-form,.frm-fluent-form,.forminator-custom-form,.gform_wrapper form,.frm-show-form', pending = 0;
  function asks(f) {
    if (!f || f.nodeName !== 'FORM' || f.querySelector('input[type=password]')) { return false; }
    if (/search|login|register|comment|cart|checkout|newsletter|mc4wp|coupon/i.test([f.id, f.getAttribute('class'), f.getAttribute('role'), f.getAttribute('action')].join(' '))) { return false; }
    return !!f.querySelector('input[type=tel],input[name*=tel i],input[name*=phone i],input[name*=gsm i],input[name*=whatsapp i]') || !!(f.querySelector('input[type=email],input[name*=mail i]') && f.querySelector('textarea'));
  }
  function submitted(e) {
    if (!asks(e.target)) { return; }
    if (e.target.matches(LATER)) { pending = Date.now(); } else { hit('form', ''); }
  }
  function sent() { if (pending) { pending = 0; hit('form', ''); } }
  function listen() {
    if (w.jQuery && !listen.on) {
      listen.on = 1;
      w.jQuery(d).on('submit_success wpformsAjaxSubmitSuccess fluentform_submission_success forminator:form:submit:success gform_confirmation_loaded frmFormComplete', sent);
    }
  }

  var shown = 0, spent = 0, human = 0, told = 0;
  function pause() {
    if (pending && Date.now() - pending < 15e3) { sent(); }
    if (shown) { spent += Date.now() - shown; shown = 0; }
    if (v && (spent > 900 || human > told)) { send('sure', { t: Math.round(spent / 1000), h: human }); spent = 0; told = human; }
  }
  function moved() { human = 1; touched = Date.now(); }

  function start() {
    var open = w.open, soft = { passive: true, capture: true };
    v = visit();
    shown = Date.now();
    send('sayfa');
    d.addEventListener('click', clicked, true);
    d.addEventListener('auxclick', clicked, true);
    d.addEventListener('submit', submitted, true);
    d.addEventListener('wpcf7mailsent', sent);
    w.open = function (u) { var k; try { k = link(u); if (k) { hit(k[0], k[1]); } } catch (e) {} return open.apply(w, arguments); };
    ['pointerdown', 'touchstart', 'keydown', 'wheel'].forEach(function (k) { d.addEventListener(k, moved, soft); });
    ['scroll', 'mousemove'].forEach(function (k) { w.addEventListener(k, moved, { passive: true, once: true }); });
    d.addEventListener('visibilitychange', function () { if (d.visibilityState === 'hidden') { pause(); } else if (!shown) { shown = Date.now(); wake(); } });
    w.addEventListener('pagehide', pause);
    w.addEventListener('pageshow', function (e) { if (e.persisted) { v = visit(); shown = Date.now(); send('sayfa'); } });
    listen();
    d.addEventListener('DOMContentLoaded', listen);
    w.addEventListener('load', listen);
  }

  function seen() { if (d.visibilityState !== 'hidden') { d.removeEventListener('visibilitychange', seen); start(); } }
  if (d.prerendering) {
    d.addEventListener('prerenderingchange', start, { once: true });
  } else if (d.visibilityState === 'hidden') {
    d.addEventListener('visibilitychange', seen);
  } else {
    start();
  }
})(window, document, /*settings*/{});
