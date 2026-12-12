/*
 * K 線圖（KLineChart）＋多圖分割：1／2／4 格。
 *   第 1 格：目前股票，刻度跟著「刻度切換」模組，報價每 3 秒即時更新最後一根。
 *   第 2～4 格：各自選股票與刻度。
 *   每格可選圖內副圖（MACD／RSI／KD／ER）；主圖疊加（MA／EMA／布林）全部格子共用。
 *   設定存在版面（ctx.saveOpts）：{split, overlays, panes:[{symbol, tf, sub}]}
 * 資料量：每格只讀自己那檔、那個刻度的快取；worker 對同一檔只抓一次 1 分 K，
 * 不同刻度由它合成，所以多開格子不會讓富果呼叫次數倍增。
 */
(function () {
  'use strict';
  const { el } = U;
  const TPE = 8 * 3600e3;
  const DEFAULT_OTHER = ['0050', '2317', '2454'];

  /** 目前時間所屬 K 棒的開始時間（毫秒，台北時間） */
  function periodStart(tf, ms) {
    const d = new Date(ms + TPE);
    const day = Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()) - TPE;
    if (tf === 'D') return day;
    if (tf === 'W') return day - ((d.getUTCDay() + 6) % 7) * 86400e3;
    const open = day + 9 * 3600e3;
    if (tf === '240') return ms < open + 4 * 3600e3 ? open : open + 4 * 3600e3;
    const m = Number(tf) * 60e3;
    return open + Math.floor((ms - open) / m) * m;
  }

  function normalize(o) {
    const panes = [];
    for (let i = 0; i < 4; i++) {
      const p = (o.panes || [])[i] || {};
      panes.push({
        symbol: i === 0 ? null : (p.symbol || DEFAULT_OTHER[i - 1]),
        tf: KChart.TIMEFRAMES.includes(p.tf) ? p.tf : 'D',
        sub: KChart.SUBS[p.sub] ? p.sub : null,
      });
    }
    return {
      split: [1, 2, 4].includes(o.split) ? o.split : 1,
      overlays: Array.isArray(o.overlays) ? o.overlays.filter((n) => KChart.OVERLAYS[n]) : ['TW_MA'],
      panes,
    };
  }

  Modules.register('chart', {
    title: 'K 線圖',
    mount(body, ctx) {
      const opts = normalize(ctx.opts);
      const save = () => ctx.saveOpts(opts);
      const uid = Math.random().toString(36).slice(2, 8);

      // ---- 工具列
      const splitSeg = el('div', { class: 'seg small', title: '多圖分割' });
      [1, 2, 4].forEach((n) => splitSeg.append(el('button', { type: 'button', dataset: { n }, onclick: () => { opts.split = n; save(); build(); } }, `${n} 格`)));
      const ovl = el('div', { class: 'toggles' });
      Object.entries(KChart.OVERLAYS).forEach(([name, label]) => {
        const cb = el('input', { type: 'checkbox', checked: opts.overlays.includes(name) || null });
        cb.addEventListener('change', () => {
          opts.overlays = Object.keys(KChart.OVERLAYS).filter((n) => (n === name ? cb.checked : opts.overlays.includes(n)));
          save();
          panes.forEach((p) => p.kc.setOverlays(opts.overlays));
        });
        ovl.append(el('label', {}, cb, ' ', label));
      });
      const grid = el('div', { class: 'chart-grid' });
      body.append(el('div', { class: 'chart-mod' }, el('div', { class: 'chart-bar' }, splitSeg, ovl), grid));

      let panes = [];

      function makePane(i) {
        const conf = opts.panes[i];
        const head = el('div', { class: 'pane-head' });
        const canvas = el('div', { class: 'pane-chart' });
        const msg = el('div', { class: 'pane-msg muted' });
        const wrap = el('div', { class: 'pane' + (i === 0 ? ' main' : '') }, head, canvas, msg);
        grid.append(wrap);

        const p = {
          i, wrap, msg, tries: 0, loadedKey: null,
          symbol: () => (i === 0 ? Store.get('symbol') : conf.symbol),
          tf: () => (i === 0 ? Store.get('tf') : conf.tf),
        };
        const publish = () => { if (i === 0) Store.set('mainChart', { kc: p.kc, chart: p.kc.chart, bars: p.kc.bars, tf: p.tf() }); };
        const compact = opts.split > 1 || ctx.device === 'mobile'; // 手機與分割小格不畫成交量
        p.kc = KChart.create(canvas, i === 0 ? {
          compact,
          onRange: () => Store.emit('mainChart'),
          // v10 的十字線事件只給 {x, y, paneId}，要自己換算成第幾根
          onCrosshair: (c) => {
            if (!c || c.x === undefined || !p.kc) { Store.set('mainCross', null); return; }
            const pt = p.kc.chart.convertFromPixel([{ x: c.x, y: c.y ?? 0 }], { paneId: 'candle_pane' })[0];
            Store.set('mainCross', Number.isInteger(pt?.dataIndex) && pt.dataIndex < p.kc.bars.length ? pt.dataIndex : null);
          },
        } : { compact });
        p.kc.setOverlays(opts.overlays);
        p.kc.setSub(conf.sub);

        // ---- 每格標題列
        const subSel = el('select', { 'aria-label': '圖內副圖', onchange: () => { conf.sub = subSel.value || null; p.kc.setSub(conf.sub); save(); } },
          el('option', { value: '' }, '副圖：無'), ...Object.entries(KChart.SUBS).map(([n, l]) => el('option', { value: n, selected: conf.sub === n || null }, l)));
        if (i === 0) {
          const label = el('span', { class: 'pane-title' });
          const renderLabel = () => { label.textContent = `${Store.get('symbol') || ''} ${Store.get('quote')?.name || Store.get('symbolName') || ''} · ${KChart.TF_LABEL[Store.get('tf')]}`; };
          renderLabel();
          p.offs = [Store.on('symbol', renderLabel), Store.on('tf', renderLabel), Store.on('symbolName', renderLabel)];
          head.append(el('span', { class: 'badge' }, '目前股票'), label, subSel);
        } else {
          const symIn = el('input', { value: conf.symbol, maxlength: 7, class: 'pane-sym', 'aria-label': `第 ${i + 1} 格股票代號` });
          symIn.addEventListener('change', () => {
            const s = symIn.value.trim().toUpperCase();
            if (!U.validSymbol(s)) { symIn.value = conf.symbol; return; }
            conf.symbol = s;
            save();
            reload(p);
          });
          const tfSel = el('select', { 'aria-label': `第 ${i + 1} 格刻度`, onchange: () => { conf.tf = tfSel.value; save(); reload(p); } },
            ...KChart.TIMEFRAMES.map((tf) => el('option', { value: tf, selected: tf === conf.tf || null }, KChart.TF_LABEL[tf])));
          head.append(symIn, tfSel, subSel);
          p.offs = [];
        }
        p.publish = publish;
        return p;
      }

      /** 讀快取；worker 還沒抓到（空的）就 3 秒後再試，最多 20 次 */
      async function fetchBars(p) {
        const sym = p.symbol();
        const tf = p.tf();
        if (!sym) return null;
        const d = await API.get(`candles.php?symbol=${encodeURIComponent(sym)}&tf=${tf}`);
        if (sym !== p.symbol() || tf !== p.tf()) return null; // 已經換了
        return d.candles;
      }

      async function reload(p) {
        p.tries = 0;
        p.loadedKey = null;
        p.msg.textContent = '載入中…';
        Poller.every(`chart-${uid}-${p.i}`, () => interval(p), () => refresh(p));
      }

      function interval(p) {
        if (!p.loadedKey) return 3000;                           // 還在等 worker
        const open = Store.get('status')?.market_open;
        if (['D', 'W'].includes(p.tf())) return 600000;           // 日、週 10 分鐘
        return open ? 60000 : 600000;                              // 分 K 盤中 60 秒
      }

      async function refresh(p) {
        const key = `${p.symbol()}|${p.tf()}`;
        const list = await fetchBars(p);
        if (list === null) return;
        if (!list.length) {
          p.tries++;
          p.msg.textContent = p.tries > 20 ? '沒有資料（盤中才有分 K；確認 worker 有在跑）' : '等待 worker 抓資料…';
          return;
        }
        p.msg.textContent = '';
        if (p.loadedKey !== key) {
          p.kc.load(p.symbol(), p.tf(), list);
          p.loadedKey = key;
        } else {
          // 只推送最後一根以後的變化
          const last = p.kc.bars[p.kc.bars.length - 1];
          list.filter((b) => !last || b.timestamp >= last.timestamp).forEach((b) => p.kc.push(b));
        }
        p.publish();
      }

      /** 第 1 格：每 3 秒的報價更新最後一根（只在盤中） */
      function onQuote(q) {
        const p = panes[0];
        if (!p || !q || !p.loadedKey) return;
        // 分 K、4H：現價線和昨收比；日 K、週 K 用 K 棒自己的比法（美術規範）
        p.kc.setPrevClose(['D', 'W'].includes(p.tf()) ? null : q.prev_close);
        if (q.price === null || !Store.get('status')?.market_open) return;
        const bars = p.kc.bars;
        const last = bars[bars.length - 1];
        const start = periodStart(p.tf(), q.fetched_at * 1000);
        if (last && last.timestamp >= start) {
          p.kc.push({ ...last, close: q.price, high: Math.max(last.high, q.price), low: Math.min(last.low, q.price) });
        } else if ([1, 2, 3, 4, 5].includes(new Date(start + TPE + 12 * 3600e3).getUTCDay())) {
          // 只在平日開新的一根（週末用 force_market_open 測試時不會多出空 K 棒）
          p.kc.push({ timestamp: start, open: q.price, high: q.price, low: q.price, close: q.price, volume: 0 });
        }
        p.publish();
      }

      function teardown() {
        panes.forEach((p) => {
          Poller.stop(`chart-${uid}-${p.i}`);
          p.offs.forEach((f) => f());
          p.kc.dispose();
        });
        panes = [];
        grid.replaceChildren();
      }

      function build() {
        teardown();
        grid.className = `chart-grid split-${opts.split}`;
        splitSeg.querySelectorAll('button').forEach((b) => b.classList.toggle('active', Number(b.dataset.n) === opts.split));
        for (let i = 0; i < opts.split; i++) panes.push(makePane(i));
        panes.forEach(reload);
      }

      const offs = [
        Store.on('symbol', () => panes[0] && reload(panes[0])),
        Store.on('tf', () => panes[0] && reload(panes[0])),
        Store.on('quote', onQuote),
        Store.on('theme', () => panes.forEach((p) => p.kc.applyTheme())),
      ];
      build();

      return {
        destroy() { offs.forEach((f) => f()); teardown(); Store.set('mainChart', null); },
      };
    },
  });

  window.ChartUtil = { periodStart };
})();
