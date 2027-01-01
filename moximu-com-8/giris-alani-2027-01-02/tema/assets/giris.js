/* Giriş alanındaki ışık: daire yavaşça döner, fareye doğru aydınlanır. */
(() => {
  const g = document.querySelector('.mxg');
  if (!g) return;
  const c = g.querySelector('canvas'), d = g.querySelector('.mxg-i'), x = c.getContext('2d'), ls = g.querySelector('.mxg-l');
  const durgun = matchMedia('(prefers-reduced-motion:reduce)').matches;
  const N = 96, T = Math.PI * 2, is = [];
  for (let i = 0; i < N; i++) is.push({ a: i * T / N, i: .5 + .05 * Math.sin(i * 7.3), u: .97 + .07 * Math.sin(i * 12.9) });
  let W = 0, H = 0, D = 1, X = 0, Y = 0, R = 0, ser = null, isik = -.5, don = 0, hedef = null, hy = 0, son = 0, sonL = 0, bas = 0, gor = true, id = 0;

  /* her logo kenarı geçince bütün olarak renk değiştirir: koyu alanda beyaz, beyaz alanda koyu */
  const serL = [...g.querySelectorAll('.mxg-k>div')];
  let logo = [], sinir = 0, boy = 1;
  const boya = () => {
    const h = serL[0].getAnimations ? serL[0].getAnimations()[0] : null, q = h ? h.effect.getComputedTiming().progress || 0 : 0;
    for (const v of logo) {
      let s = v.n * boy + v.o - q * boy;
      if (s + v.w < -20) s += q * boy; /* soldan çıkan logo, başa dönünce duracağı yerin rengini alır */
      const a = s + v.w / 2 < sinir;
      if (a !== v.a) { v.a = a; v.r.classList.toggle('ac', a); }
    }
  };

  const serit = () => {
    const k = document.createElement('canvas'), L = Math.ceil(R * .62 * D), w = Math.ceil(6 * D);
    k.width = L; k.height = w;
    const y = k.getContext('2d'), gr = y.createLinearGradient(0, 0, L, 0);
    gr.addColorStop(0, 'rgba(253,207,60,0)'); gr.addColorStop(.45, 'rgba(253,207,60,.85)'); gr.addColorStop(.72, 'rgba(253,207,60,.95)'); gr.addColorStop(1, 'rgba(253,207,60,0)');
    y.fillStyle = gr; y.beginPath(); y.moveTo(0, w / 2 - .2 * D); y.lineTo(L, w / 2 - 1.25 * D); y.lineTo(L, w / 2 + 1.25 * D); y.lineTo(0, w / 2 + .2 * D); y.fill();
    ser = k;
  };
  const olc = () => {
    W = g.clientWidth; H = g.clientHeight; D = Math.min(devicePixelRatio || 1, W < 900 ? 1.5 : 2);
    c.width = Math.round(W * D); c.height = Math.round(H * D);
    R = d.offsetWidth / 2; X = d.offsetLeft + R; Y = d.offsetTop + R;
    serit();
    /* logo şeridinin ışık kenarını kestiği yer */
    const dy = ls.offsetTop + ls.offsetHeight / 2 - Y, k = .7 * R;
    sinir = X + Math.sqrt(Math.max(0, k * k - dy * dy));
    boy = serL[0].offsetWidth;
    logo = serL.flatMap((s, n) => [...s.children].map((r) => ({ r, n, o: r.offsetLeft, w: r.offsetWidth, a: null })));
    boya();
  };
  const fark = (a, b) => Math.atan2(Math.sin(a - b), Math.cos(a - b));
  const ciz = (p) => {
    x.setTransform(D, 0, 0, D, 0, 0); x.clearRect(0, 0, W, H);
    if (x.createConicGradient) {
      const k = x.createConicGradient(isik, X, Y);
      k.addColorStop(0, 'rgba(72,205,184,.46)'); k.addColorStop(.16, 'rgba(40,160,143,.14)'); k.addColorStop(.3, 'rgba(0,26,24,.2)'); k.addColorStop(.5, 'rgba(0,26,24,.62)'); k.addColorStop(.7, 'rgba(0,26,24,.2)'); k.addColorStop(.84, 'rgba(40,160,143,.14)'); k.addColorStop(1, 'rgba(72,205,184,.46)');
      x.fillStyle = k; x.fillRect(0, 0, W, H);
      const m = x.createRadialGradient(X, Y, 0, X, Y, R);
      m.addColorStop(0, 'rgba(0,0,0,0)'); m.addColorStop(.2, 'rgba(0,0,0,.75)'); m.addColorStop(.48, '#000'); m.addColorStop(.84, 'rgba(0,0,0,0)'); m.addColorStop(1, 'rgba(0,0,0,0)');
      x.globalCompositeOperation = 'destination-in'; x.fillStyle = m; x.fillRect(0, 0, W, H); x.globalCompositeOperation = 'source-over';
    }
    for (const r of is) {
      const a = r.a + don, y = Math.max(0, Math.cos(fark(a, isik))), f = hedef === null ? 0 : Math.exp(-Math.pow(fark(a, hedef) / .2, 2)) * hy;
      /* yazıların durduğu yönde ışınlar kısalır */
      const o = W > 980 ? Math.exp(-Math.pow(fark(a, -.06) / .34, 2)) : 0;
      const r0 = R * (r.i + .17 * o - .05 * f), r1 = R * (r.u - .05 * o + .07 * f), L = (r1 - r0) * p;
      if (L <= 1) continue;
      x.globalAlpha = Math.min(1, .34 + .5 * y * y + .5 * f) * Math.min(1, p * 1.4);
      const q = Math.cos(a) * D, s = Math.sin(a) * D;
      x.setTransform(q, s, -s, q, X * D, Y * D);
      x.drawImage(ser, r0, -3 * (1 + .5 * f), L, 6 * (1 + .5 * f));
    }
    x.globalAlpha = 1;
  };
  const kare = (t) => {
    id = 0;
    if (!gor) return;
    if (!bas) bas = son = t;
    /* açılış ve fare dışında saniyede 30 kare yeter */
    if (t - bas > 1600 && hedef === null && t - son < 30) { id = requestAnimationFrame(kare); return; }
    const dt = Math.min(60, t - son) / 1000; son = t;
    don += dt * T / 240;
    isik += hedef !== null && hy > .02 ? fark(hedef, isik) * Math.min(1, dt * 1.7) : dt * T / 70;
    if (W > 980 && t - sonL > 90) { sonL = t; boya(); }
    const p = Math.min(1, (t - bas) / 1500);
    ciz(1 - Math.pow(1 - p, 4));
    id = requestAnimationFrame(kare);
  };
  const git = () => { if (!id && !durgun) { son = performance.now(); id = requestAnimationFrame(kare); } };
  olc();
  if (durgun) ciz(1); else git();
  /* ekranda görünmeyen logolar, sayfa açıldıktan sonra iner */
  const kalan = () => setTimeout(() => g.querySelectorAll('.mxg-k img[loading=lazy]').forEach((r) => { r.loading = 'eager'; }), 900);
  if (document.readyState === 'complete') kalan(); else addEventListener('load', kalan, { once: true });
  let z; addEventListener('resize', () => { clearTimeout(z); z = setTimeout(() => { olc(); if (durgun) ciz(1); }, 120); });
  new IntersectionObserver((e) => { gor = e[0].isIntersecting; if (gor) git(); }).observe(g);
  if (matchMedia('(hover:hover)').matches) {
    g.parentNode.parentNode.addEventListener('pointermove', (e) => {
      const b = g.getBoundingClientRect(), u = e.clientX - b.left - X, v = e.clientY - b.top - Y, m = Math.hypot(u, v) / R;
      if (e.clientY > b.bottom || e.clientY < b.top) { hedef = null; hy = 0; return; }
      hedef = Math.atan2(v, u); hy = Math.max(0, 1 - Math.max(0, m - 1.05) / .7) * Math.min(1, m / .35);
    }, { passive: true });
    document.documentElement.addEventListener('pointerleave', () => { hedef = null; hy = 0; });
  }
})();
