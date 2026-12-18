/*
 * K 線圖（KLineChart）＋多圖分割：1／2／4 格。
 *   第 1 格：目前股票，刻度跟著「刻度切換」模組，報價每 3 秒即時更新最後一根。
 *   第 2～4 格：各自選股票與刻度。
 *   每格可選圖內副圖（MACD／RSI／KD／ER）；主圖疊加（MA／EMA／布林）全部格子共用。
 *   設定存在版面（ctx.saveOpts）：{split, overlays, panes:[{symbol, tf, sub}]}
 * 往左拖到最舊一根：用 candles.php?before= 分段載入更早的資料（資料庫不夠時 worker 去抓，這裡稍等再讀）。
 * 繪圖：線段、水平直線、矩形框、斐波那契回撤、日期與價格範圍；畫在「作用中」的那一格（點一下格子切換），
 *   按使用者 × 股票存在伺服器（drawings.php），用時間與價格定位，換刻度也在原位。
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

      // ---- 繪圖工具列
      const toolBtns = {};
      const drawBar = el('div', { class: 'draw-bar', role: 'toolbar', 'aria-label': '繪圖工具' });
      Object.entries(KChart.DRAW_TOOLS).forEach(([name, label]) => {
        toolBtns[name] = el('button', { type: 'button', class: 'btn small', 'aria-pressed': 'false', onclick: () => startTool(name) }, label);
        drawBar.append(toolBtns[name]);
      });
      const delBtn = el('button', { type: 'button', class: 'btn small', disabled: true, title: '刪除選取的圖形（Delete 鍵）', onclick: () => deleteSelected() }, '刪除');
      const clearBtn = el('button', { type: 'button', class: 'btn small', title: '清除這檔股票的所有圖形', onclick: () => clearAll() }, '清除全部');
      drawBar.append(delBtn, clearBtn);

      body.append(el('div', { class: 'chart-mod' }, el('div', { class: 'chart-bar' }, splitSeg, ovl), drawBar, grid));

      let panes = [];
      let active = null; // 作用中的格子：繪圖畫在這裡

      function setActive(p) {
        active = p;
        panes.forEach((x) => x.wrap.classList.toggle('act', x === p && panes.length > 1));
        syncTools();
      }
      function syncTools(drawing = null) {
        Object.entries(toolBtns).forEach(([n, b]) => { b.classList.toggle('on', n === drawing); b.setAttribute('aria-pressed', String(n === drawing)); });
        delBtn.disabled = !active?.kc.selectedDrawing;
      }
      function startTool(name) {
        const p = active || panes[0];
        if (!p?.loadedKey) return;
        p.kc.startDrawing(name);
        syncTools(name);
      }
      async function deleteSelected() {
        const p = active || panes[0];
        const dbId = p?.kc.removeSelected();
        syncTools();
        if (dbId) await API.post('drawings.php', { action: 'delete', id: dbId }).catch((e) => alert(e.message));
      }
      async function clearAll() {
        const p = active || panes[0];
        if (!p?.symbol() || !confirm(`清除 ${p.symbol()} 的所有圖形？`)) return;
        p.kc.clearDrawings();
        syncTools();
        await API.post('drawings.php', { action: 'clear', symbol: p.symbol() }).catch((e) => alert(e.message));
      }
      const onKey = (e) => {
        if ((e.key === 'Delete' || e.key === 'Backspace') && !/INPUT|SELECT|TEXTAREA/.test(document.activeElement?.tagName || '') && active?.kc.selectedDrawing) {
          e.preventDefault();
          deleteSelected();
        }
      };
      document.addEventListener('keydown', onKey);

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
        const common = {
          compact,
          loadMore: (first) => loadOlder(p, first),
          drawings: {
            onCreate: (o) => saveNew(p, o),
            onChange: (o) => saveMove(o),
            onSelect: () => { setActive(p); syncTools(); },
          },
        };
        wrap.addEventListener('pointerdown', () => { if (active !== p) setActive(p); });
        p.kc = KChart.create(canvas, i === 0 ? {
          ...common,
          onRange: () => Store.emit('mainChart'),
          // v10 的十字線事件只給 {x, y, paneId}，要自己換算成第幾根
          onCrosshair: (c) => {
            if (!c || c.x === undefined || !p.kc) { Store.set('mainCross', null); return; }
            const pt = p.kc.chart.convertFromPixel([{ x: c.x, y: c.y ?? 0 }], { paneId: 'candle_pane' })[0];
            Store.set('mainCross', Number.isInteger(pt?.dataIndex) && pt.dataIndex < p.kc.bars.length ? pt.dataIndex : null);
          },
        } : common);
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

      /** 往左拖：要更早的一頁；資料庫不夠時 worker 去抓，每 1.5 秒再讀，最多等 18 秒 */
      async function loadOlder(p, first) {
        const sym = p.symbol();
        const tf = p.tf();
        for (let i = 0; i < 12; i++) {
          const d = await API.get(`candles.php?symbol=${encodeURIComponent(sym)}&tf=${tf}&before=${first}`);
          if (sym !== p.symbol() || tf !== p.tf()) return { candles: [], more: false };
          if (d.candles.length || !d.pending) {
            p.msg.textContent = '';
            if (!d.candles.length && !d.more) flash(p, '已經是最早的資料');
            return d;
          }
          p.msg.textContent = '載入更早的資料…';
          await new Promise((r) => setTimeout(r, 1500));
        }
        p.msg.textContent = '';
        return { candles: [], more: true }; // 先放著，再往左拖會再要一次
      }
      function flash(p, text) {
        p.msg.textContent = text;
        setTimeout(() => { if (p.msg.textContent === text) p.msg.textContent = ''; }, 2000);
      }

      // ---- 繪圖存檔（用時間與價格定位）
      const pointsOf = (o) => (o.points || []).map((pt) => ({ timestamp: pt.timestamp, value: pt.value }));
      async function saveNew(p, o) {
        syncTools();
        const points = pointsOf(o);
        if (points.some((pt) => !Number.isInteger(pt.timestamp) || !Number.isFinite(pt.value))) {
          p.kc.chart.removeOverlay({ id: o.id });
          alert('圖形要畫在有 K 棒的範圍內');
          return;
        }
        try {
          const d = await API.post('drawings.php', { action: 'create', symbol: p.symbol(), name: o.name, points });
          p.kc.setDrawingId(o.id, d.id);
        } catch (e) {
          p.kc.chart.removeOverlay({ id: o.id });
          alert(e.message);
        }
      }
      async function saveMove(o) {
        const dbId = o.extendData?.dbId;
        if (dbId) await API.post('drawings.php', { action: 'update', id: dbId, points: pointsOf(o) }).catch((e) => alert(e.message));
      }
      async function loadDrawings(p) {
        const sym = p.symbol();
        try {
          const list = await API.get(`drawings.php?symbol=${encodeURIComponent(sym)}`);
          if (sym === p.symbol()) p.kc.showDrawings(list);
        } catch (e) { console.warn(e.message); }
        syncTools();
      }

      /** 讀快取；worker 還沒抓到（空的）就 3 秒後再試，最多 20 次 */
      async function fetchBars(p) {
        const sym = p.symbol();
        const tf = p.tf();
        if (!sym) return null;
        const d = await API.get(`candles.php?symbol=${encodeURIComponent(sym)}&tf=${tf}`);
        if (sym !== p.symbol() || tf !== p.tf()) return null; // 已經換了
        p.note = d.note || null;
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
          p.msg.textContent = p.note || (p.tries > 20 ? '還沒有資料（盤中才有當天的分 K）' : '正在抓資料…');
          return;
        }
        p.msg.textContent = '';
        if (p.loadedKey !== key) {
          p.kc.load(p.symbol(), p.tf(), list);
          p.loadedKey = key;
          loadDrawings(p);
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
        setActive(panes[0]);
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
        destroy() { offs.forEach((f) => f()); document.removeEventListener('keydown', onKey); teardown(); Store.set('mainChart', null); },
      };
    },
  });

  window.ChartUtil = { periodStart };
})();
