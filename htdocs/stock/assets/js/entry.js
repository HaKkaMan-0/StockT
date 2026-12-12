/*
 * 入口網站（home.php、login.php、register.php）：示意 K 線、報價跑馬燈、頁首高度、開發者介紹、深淺切換。
 * 設計：美術總監入口網站交接（Josh 定案）。資料一律用 textContent 放進畫面。
 */
(function () {
  'use strict';
  const $ = (id) => document.getElementById(id);
  const reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  const json = (id, d) => { try { return JSON.parse($(id)?.textContent || ''); } catch (e) { return d; } };

  // ---------------------------------------------------------------- 深淺切換（存在這台裝置，和看盤頁同一個設定）
  const themeBtn = $('themeBtn');
  const root = document.documentElement;
  function syncTheme() { if (themeBtn) themeBtn.textContent = root.getAttribute('data-theme') === 'light' ? '深色' : '淺色'; }
  themeBtn?.addEventListener('click', () => {
    const next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    root.setAttribute('data-theme', next);
    try { localStorage.setItem('stockt.theme', next); } catch (e) { /* 只在這次有效 */ }
    syncTheme();
  });
  syncTheme();

  // ---------------------------------------------------------------- 示意 K 線（固定亂數，每次一樣）
  const NS = 'http://www.w3.org/2000/svg';
  function kline(svg, W, H, n, seed, start, vol) {
    if (!svg) return;
    let s = seed;
    let px = start;
    const data = [];
    const r = () => { s = (s * 9301 + 49297) % 233280; return s / 233280; };
    for (let i = 0; i < n; i++) {
      const o = px;
      const c = o + (r() - 0.46) * vol;
      data.push([o, Math.max(o, c) + r() * vol * 0.4, Math.min(o, c) - r() * vol * 0.4, c]);
      px = c;
    }
    let mx = -1e9;
    let mn = 1e9;
    data.forEach((d) => { mx = Math.max(mx, d[1]); mn = Math.min(mn, d[2]); });
    const pad = H * 0.08;
    const y = (v) => pad + ((mx - v) / (mx - mn)) * (H - pad * 2);
    const bw = W / n;
    const add = (tag, attrs) => { const e = document.createElementNS(NS, tag); for (const k in attrs) e.setAttribute(k, attrs[k]); svg.appendChild(e); };
    svg.textContent = '';
    for (let g = 1; g < 5; g++) add('line', { class: 'g', x1: 0, x2: W, y1: (H * g) / 5, y2: (H * g) / 5 });
    data.forEach((d, i) => {
      const x = i * bw + bw / 2;
      const cl = d[3] >= d[0] ? 'cu' : 'cd';
      const t = y(Math.max(d[0], d[3]));
      const b = y(Math.min(d[0], d[3]));
      add('line', { class: `${cl} w`, x1: x, x2: x, y1: y(d[1]), y2: y(d[2]) });
      add('rect', { class: cl, x: x - bw * 0.32, y: t, width: bw * 0.64, height: Math.max(H * 0.004, b - t) });
    });
    const ma = (k) => {
      let p = '';
      data.forEach((d, i) => {
        if (i < k - 1) return;
        let sum = 0;
        for (let j = i - k + 1; j <= i; j++) sum += data[j][3];
        p += (p ? 'L' : 'M') + (i * bw + bw / 2).toFixed(1) + ' ' + y(sum / k).toFixed(1);
      });
      return p;
    };
    add('path', { class: 'ma', d: ma(5) });
    add('path', { class: 'ma2', d: ma(20) });
    svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
  }
  kline($('heroChart'), 1600, 600, 96, 7, 1000, 18);
  kline($('appC1'), 800, 200, 60, 13, 1040, 16);
  kline($('appC2'), 800, 200, 60, 29, 1060, 8);
  kline($('appL'), 800, 420, 70, 41, 1050, 12);
  kline($('appR'), 800, 420, 70, 53, 190, 3);

  // ---------------------------------------------------------------- 頁首實際高度 → --hdh（手機換行時會變高）
  const hd = document.querySelector('.hd');
  function hdMeasure() { if (hd && hd.offsetHeight) root.style.setProperty('--hdh', hd.offsetHeight + 'px'); }
  hdMeasure();
  window.addEventListener('resize', hdMeasure);

  // ---------------------------------------------------------------- 跑馬燈：前一交易日收盤
  // requestAnimationFrame 推動（每秒 45px），項目複製一份，走完一半接回開頭。
  // 不用 CSS 動畫：Josh 的手機上 CSS 版不會動。只有滑鼠移上去或鍵盤 Tab 進來才暫停。
  const tk = $('tk');
  const track = $('tkTrack');
  const tkBtn = $('tkBtn');
  const tkData = json('tkData', { items: [] });
  if (tk && track && tkBtn) {
    const title = tkData.mock ? '模擬資料（還沒抓到證交所收盤）' : `前一交易日收盤${tkData.date ? `（${tkData.date}）` : ''}`;
    [false, true].forEach((dup) => {
      (tkData.items || []).forEach(([sym, name, close, pct, dir]) => {
        const a = document.createElement('a');
        a.className = 'tk-item';
        a.href = tkData.member ? `index.php?symbol=${encodeURIComponent(sym)}` : 'login.php';
        a.title = title;
        if (dup) { a.setAttribute('aria-hidden', 'true'); a.tabIndex = -1; }
        const cls = dir === 1 ? 'u' : dir === 0 ? 'd' : 'f';
        const sign = dir === 1 ? '▲ ' : dir === 0 ? '▼ ' : '';
        const parts = [['b', sym], ['span.nm', name], ['span.px', close], [`span.${cls}`, sign + pct]];
        parts.forEach(([tag, text]) => {
          const [t, c] = tag.split('.');
          const e = document.createElement(t);
          if (c) e.className = c;
          e.textContent = text;
          a.appendChild(e);
        });
        track.appendChild(a);
      });
    });
    let off = 0;
    let last = 0;
    let half = 0;
    let hover = false;
    let focus = false;
    const SPEED = 45;
    const setPaused = (p) => { tk.classList.toggle('paused', p); tkBtn.textContent = p ? '播放' : '暫停'; tkBtn.setAttribute('aria-pressed', String(p)); };
    if (reduce) setPaused(true);
    const measure = () => { half = track.scrollWidth / 2; };
    const step = (t) => {
      if (!last) last = t;
      const dt = Math.min(t - last, 100);
      last = t;
      if (!half) measure();
      if (half && !tk.classList.contains('paused') && !hover && !focus) {
        off = (off + (SPEED * dt) / 1000) % half;
        track.style.transform = `translate3d(${(-off).toFixed(2)}px,0,0)`;
      }
      requestAnimationFrame(step);
    };
    if (tkData.items && tkData.items.length) requestAnimationFrame(step);
    else { tkBtn.hidden = true; }
    window.addEventListener('resize', measure);
    document.fonts?.ready?.then(measure);
    tk.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') hover = true; });
    tk.addEventListener('pointerleave', () => { hover = false; });
    tk.addEventListener('focusin', (e) => { const t = e.target; try { focus = t !== tkBtn && t.matches(':focus-visible'); } catch (_) { focus = false; } });
    tk.addEventListener('focusout', () => { focus = false; });
    tkBtn.addEventListener('click', () => setPaused(!tk.classList.contains('paused')));
  }

  // ---------------------------------------------------------------- 註冊：邀請碼自動大寫
  const code = $('inviteCode');
  code?.addEventListener('input', () => {
    const p = code.selectionStart;
    code.value = code.value.toUpperCase();
    try { code.setSelectionRange(p, p); } catch (e) { /* 部分瀏覽器不支援 */ }
  });

  // ---------------------------------------------------------------- 開發者：照片慢、快、慢移到左邊；其他格模糊淡出；再點大照片或 Esc 收起
  const devs = $('devs');
  const grid = $('devGrid');
  const ov = $('devOpen');
  const ph = $('devPhoto');
  if (!devs || !grid || !ov || !ph) return;
  const DEVS = json('devData', []);
  const EASE = 'cubic-bezier(.65,0,.35,1)';
  const DUR = 800;
  let cur = null;
  let busy = false;

  function fillPhoto(box, p, n) {
    box.textContent = '';
    if (p.photo) {
      const img = document.createElement('img');
      img.src = p.photo;
      img.alt = '';
      box.appendChild(img);
      return;
    }
    const svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('viewBox', '0 0 40 40');
    svg.setAttribute('aria-hidden', 'true');
    const c = document.createElementNS(NS, 'circle');
    c.setAttribute('cx', '20'); c.setAttribute('cy', '14'); c.setAttribute('r', '8');
    const path = document.createElementNS(NS, 'path');
    path.setAttribute('d', 'M4 40c0-9 7-15 16-15s16 6 16 15z');
    svg.append(c, path);
    const s = document.createElement('span');
    s.textContent = `照片 ${n}（待提供）`;
    box.append(svg, s);
  }
  const text = (tag, t, cls) => { const e = document.createElement(tag); if (cls) e.className = cls; e.textContent = t; return e; };

  DEVS.forEach((p, i) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'dev';
    b.setAttribute('aria-label', `看${p.name}的介紹`);
    const box = document.createElement('div');
    box.className = 'dev-ph';
    fillPhoto(box, p, i + 1);
    b.append(box, text('b', p.name), text('span', p.role || '姓名、負責的部分待提供'));
    b.addEventListener('click', () => openDev(i));
    grid.appendChild(b);
  });

  const rectIn = (el) => { const r = el.getBoundingClientRect(); const w = devs.getBoundingClientRect(); return { x: r.left - w.left, y: r.top - w.top, w: r.width, h: r.height }; };
  const delta = (f, t) => `translate(${f.x - t.x}px,${f.y - t.y}px) scale(${t.w ? f.w / t.w : 1},${t.h ? f.h / t.h : 1})`;

  function openDev(i) {
    if (busy) return;
    busy = true;
    cur = i;
    const p = DEVS[i];
    const start = rectIn(grid.children[i].querySelector('.dev-ph'));
    fillPhoto(ph, p, i + 1);
    const mid = $('devMid');
    mid.textContent = '';
    mid.append(text('h3', p.name), text('p', `負責：${p.role || '待提供'}`, 'role'), p.bio ? text('p', p.bio) : text('p', '一兩句簡介：待提供。', 'todo'));
    const right = $('devRight');
    right.textContent = '';
    const ul = document.createElement('ul');
    (p.done.length ? p.done : ['待提供', '待提供']).forEach((d) => ul.appendChild(text('li', d, p.done.length ? '' : 'todo')));
    right.append(text('h4', '做了什麼'), ul);
    grid.children[i].classList.add('cur');
    ov.hidden = false;
    devs.classList.add('open');
    devs.style.minHeight = ov.offsetHeight + 'px';
    const end = rectIn(ph);
    ph.style.transition = 'none';
    ph.style.transform = delta(start, end);
    ph.getBoundingClientRect();
    if (reduce) { ph.style.transform = 'none'; devs.classList.add('shown'); busy = false; ph.focus(); return; }
    ph.style.transition = `transform ${DUR}ms ${EASE}`;
    ph.style.transform = 'none';
    setTimeout(() => devs.classList.add('shown'), DUR * 0.55);
    setTimeout(() => { busy = false; ph.focus({ preventScroll: true }); }, DUR + 20);
  }
  function closeDev() {
    if (busy || cur === null) return;
    busy = true;
    const i = cur;
    devs.classList.remove('shown');
    const end = rectIn(ph);
    const start = rectIn(grid.children[i].querySelector('.dev-ph'));
    devs.classList.remove('open');
    const done = () => {
      ov.hidden = true;
      grid.children[i].classList.remove('cur');
      devs.style.minHeight = '';
      ph.style.transition = 'none';
      ph.style.transform = 'none';
      cur = null;
      busy = false;
      grid.children[i].focus({ preventScroll: true });
    };
    if (reduce) { done(); return; }
    ph.style.transition = `transform ${DUR}ms ${EASE}`;
    ph.style.transform = delta(start, end);
    setTimeout(done, DUR + 20);
  }
  ph.addEventListener('click', closeDev);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && cur !== null) closeDev(); });
})();
