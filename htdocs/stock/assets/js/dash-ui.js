/*
 * 儀表板、熱力圖共用的小工具（art-spec 0.1、0.4）：數字格式、ⓘ 浮層、骨架、空狀態、錯誤、tooltip、標題列右側。
 * 字串一律 textContent（U.el），不用 innerHTML。
 */
(function () {
  'use strict';
  const { el } = U;
  const minus = (s) => String(s).replace(/^-/, '−');

  const D = {
    /** 金額千分位整數 */
    money: (v) => U.money(v),
    /** 帶正負號的金額「+12,345」 */
    smoney: (v) => (v === null || v === undefined ? '—' : (v > 0 ? '+' : '') + U.money(v)),
    /** 百分比兩位帶正負號「+1.23%」 */
    spct: (v) => (v === null || v === undefined ? '—' : (v > 0 ? '+' : v < 0 ? '−' : '') + Math.abs(Number(v)).toFixed(2) + '%'),
    /** 漲跌幅帶箭頭「▲ +1.23%」；0 不帶箭頭 */
    apct: (v) => (v === null || v === undefined ? '—' : (v > 0 ? '▲ ' : v < 0 ? '▼ ' : '') + D.spct(v)),
    /** 依正負的文字色 class */
    tone: (v) => (v === null || v === undefined ? 'tx3' : v > 0 ? 'up' : v < 0 ? 'down' : 'flat'),
    /** 2026-12-11 → 12/11 */
    mmdd: (d) => (d ? `${d.slice(5, 7)}/${d.slice(8, 10)}` : '—'),
    today: () => {
      const t = new Date(Date.now() + 8 * 3600e3);
      return t.toISOString().slice(0, 10);
    },
    /** 最新報價：今天「10:32:03」、不是今天「12/11 13:29」、null「—」 */
    quoteTime(ts) {
      if (!ts) return '—';
      return ts.slice(0, 10) === D.today() ? ts.slice(11, 19) : `${D.mmdd(ts)} ${ts.slice(11, 16)}`;
    },
    /** 億元：352.6 億 */
    yi: (v) => (v === null || v === undefined ? '—' : `${(v / 1e8).toLocaleString('zh-TW', { maximumFractionDigits: 1 })} 億`),
    minus,
    /** 實際字寬（canvas measureText，art 4.3）；字型跟頁面 */
    textWidth: (() => {
      let ctx = null, fam = null;
      return (str, px, weight = 400) => {
        if (!ctx) { ctx = document.createElement('canvas').getContext('2d'); fam = getComputedStyle(document.body).fontFamily; }
        ctx.font = `${weight} ${px}px ${fam}`;
        return ctx.measureText(String(str)).width;
      };
    })(),
    /** 標題列延遲標籤「延遲 · 13:24 更新」（art 0.1）；times＝更新時間字串（YYYY-MM-DD HH:MM:SS 或 HH:MM:SS），取最舊的 */
    staleText(times) {
      const t = times.filter(Boolean).map((x) => (x.length > 8 ? x.slice(11, 16) : x.slice(0, 5))).sort()[0];
      return t ? `延遲 · ${t} 更新` : '延遲';
    },
    /** 方塊第二行（art 3.1）：寬 ≥ 72 帶 ▲▼，窄的只帶＋−；漲停跌停窄的只寫「漲停」 */
    tilePctFor(t, w) {
      if (t.state === 'nodata' || t.no_data) return '—';
      if (t.level === 'ul' || t.level === 'dl') return w >= 72 ? D.tilePct(t, false) : D.tilePct(t, true);
      if (t.level === 'flat') return '0.00%';
      return w >= 72 ? D.tilePct(t, false) : D.spct(t.change_pct);
    },
    /**
     * 帳戶類模組（d-summary、d-positions、d-alloc）的載入失敗（art 0.1）：沒有舊資料 → 「⚠ 讀取失敗」＋重試；
     * 有舊資料 → 保留資料，標題列右側 ⚠（title 寫原因）。回傳取消訂閱。
     */
    accountErrors(body, mark, hasData) {
      return Store.on('accountError', (msg) => {
        mark.hidden = !(msg && hasData());
        mark.title = msg || '';
        if (msg && !hasData()) body.replaceChildren(D.error(() => Trading.refresh()));
      });
    },
    /** 讀屏：「平均上漲 1.23%」「平均下跌 7.46%」「平均平盤」（不重複正負號，art 5） */
    avgWords: (v) => (v === null || v === undefined ? '平均沒有資料' : v > 0 ? `平均上漲 ${Math.abs(v).toFixed(2)}%` : v < 0 ? `平均下跌 ${Math.abs(v).toFixed(2)}%` : '平均平盤'),
    NO_DATA: { not_yet: '今天還沒輪到', no_quote: '無今日資料', ex_rights: '除權息日', no_trade: '今日未成交', bad_ref: '無今日資料', no_session: '今日未開盤' },

    skeleton(n = 3) {
      const w = ['90%', '70%', '50%', '80%', '60%', '75%'];
      return el('div', { 'aria-busy': 'true' }, ...Array.from({ length: n }, (_, i) => el('div', { class: 'sk', style: `width:${w[i % w.length]}` })));
    },
    empty(text, link) {
      return el('div', { class: 'empty' }, el('div', {}, text), link ? el('a', { href: link[1] }, link[0]) : null);
    },
    error(retry, msg = '⚠ 讀取失敗') {
      return el('div', { class: 'err-line' }, el('span', {}, msg), retry ? el('button', { class: 'btn small', type: 'button', onclick: retry }, '重試') : null);
    },

    /** 標題列右側容器（每個模組一個） */
    headRight(ctx) {
      let box = ctx.head.querySelector('.hd-right');
      if (!box) {
        box = el('span', { class: 'hd-right' });
        ctx.head.appendChild(box);
      }
      return box;
    },

    /** ⓘ 按鈕：點開 --panel 浮層；lines() 回傳要顯示的句子陣列 */
    info(lines, label = '說明') {
      const btn = el('button', { class: 'info-btn', type: 'button', 'aria-expanded': 'false', 'aria-label': label }, 'i');
      let pop = null;
      const close = () => {
        pop?.remove();
        pop = null;
        btn.setAttribute('aria-expanded', 'false');
        document.removeEventListener('mousedown', outside, true);
        document.removeEventListener('keydown', esc, true);
      };
      const outside = (e) => { if (pop && !pop.contains(e.target) && e.target !== btn) close(); };
      const esc = (e) => { if (e.key === 'Escape') { e.stopPropagation(); close(); btn.focus(); } };
      btn.addEventListener('click', () => {
        if (pop) { close(); return; }
        pop = el('div', { class: 'info-pop', role: 'dialog', 'aria-label': label }, ...lines().filter(Boolean).map((t) => el('p', {}, t)));
        document.body.appendChild(pop);
        const r = btn.getBoundingClientRect();
        const w = Math.min(360, window.innerWidth - 16);
        pop.style.left = `${Math.max(8, Math.min(r.left, window.innerWidth - w - 8))}px`;
        pop.style.top = `${r.bottom + 6}px`;
        const pr = pop.getBoundingClientRect();
        if (pr.bottom > window.innerHeight - 8) pop.style.top = `${Math.max(8, r.top - pr.height - 6)}px`;
        btn.setAttribute('aria-expanded', 'true');
        document.addEventListener('mousedown', outside, true);
        document.addEventListener('keydown', esc, true);
      });
      return btn;
    },

    /** 跟著游標的 tooltip（右下，碰邊翻面） */
    tip: (() => {
      let box = null;
      return {
        show(e, lines) {
          if (!box) {
            box = el('div', { class: 'dtip', role: 'tooltip' });
            document.body.appendChild(box);
          }
          box.replaceChildren(...lines.filter(Boolean).map((t) => el('div', {}, t)));
          box.style.display = 'block';
          const r = box.getBoundingClientRect();
          let x = e.clientX + 14;
          let y = e.clientY + 14;
          if (x + r.width > window.innerWidth - 8) x = e.clientX - r.width - 10;
          if (y + r.height > window.innerHeight - 8) y = e.clientY - r.height - 10;
          box.style.left = `${x}px`;
          box.style.top = `${y}px`;
        },
        hide() { if (box) box.style.display = 'none'; },
      };
    })(),

    /** 時鐘小圖示（延遲方塊右上角） */
    clock() {
      const NS = 'http://www.w3.org/2000/svg';
      const span = el('span', { class: 'hm-clock', 'aria-hidden': 'true' });
      const svg = document.createElementNS(NS, 'svg');
      svg.setAttribute('viewBox', '0 0 10 10');
      const c = document.createElementNS(NS, 'circle');
      c.setAttribute('cx', '5'); c.setAttribute('cy', '5'); c.setAttribute('r', '4.2');
      const p = document.createElementNS(NS, 'path');
      p.setAttribute('d', 'M5 2.6V5l1.7 1.1');
      svg.append(c, p);
      span.appendChild(svg);
      return span;
    },

    /** 方塊的讀屏文字（art 5、1-7）：「2330 台積電，上漲 1.40%，成交價 1,085，前一交易日成交值 352.6 億」 */
    tileLabel(t, eod) {
      const parts = [`${t.symbol} ${t.name}`];
      if (t.state === 'nodata' || t.no_data) {
        parts.push(D.NO_DATA[t.no_data_reason] || '無今日資料');
      } else {
        const p = t.change_pct;
        parts.push(t.level === 'ul' ? `漲停 ${D.spct(p)}` : t.level === 'dl' ? `跌停 ${D.spct(p)}` : p > 0 ? `上漲 ${Math.abs(p).toFixed(2)}%` : p < 0 ? `下跌 ${Math.abs(p).toFixed(2)}%` : '平盤');
        if (t.price !== null && t.price !== undefined) parts.push(`${eod ? '收盤價' : '成交價'} ${U.price(t.price, t.symbol)}`);
      }
      if (t.trade_value !== null && t.trade_value !== undefined) parts.push(`${eod ? '當日' : '前一交易日'}成交值 ${D.yi(t.trade_value)}`);
      if (t.state === 'stale') parts.push(`資料延遲，${(t.updated_at || '').slice(11, 19)} 更新`);
      return parts.join('，');
    },

    /** 漲跌幅文字（方塊第二行）：漲停「漲停 +9.96%」、平盤「0.00%」、沒資料「—」 */
    tilePct(t, short) {
      if (t.state === 'nodata' || t.no_data) return '—';
      if (t.level === 'ul') return short ? '漲停' : `漲停 ${D.spct(t.change_pct)}`;
      if (t.level === 'dl') return short ? '跌停' : `跌停 ${D.spct(t.change_pct)}`;
      if (t.level === 'flat') return '0.00%';
      return short ? D.spct(t.change_pct) : D.apct(t.change_pct).replace(' ', '');
    },
  };
  window.D = D;
})();
