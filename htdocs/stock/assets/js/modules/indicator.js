/*
 * 指標副圖：K 線第 1 格（目前股票）的 MACD／RSI／KD／ER，用 Pulse 插件的演算法（indicators.js）。
 * 自己畫在 canvas 上，x 軸用 KLineChart 的 convertToPixel 對齊主圖，跟著主圖捲動、縮放與十字線。
 */
(function () {
  'use strict';
  const I = window.Indicators;
  const AXIS_W = 64;
  // 配色跟美術規範（StockTChart.PALETTE），換主題要重畫（theme-mapping.md 第 4 節）
  const P = () => window.StockTChart.PALETTE[KChart.theme()];
  const S = (i) => P().series[i];

  const DEFS = {
    MACD: {
      calc: (b) => { const m = I.macd(b.map((x) => x.close)); return { lines: [['DIF', m.dif, S(0)], ['DEA', m.dea, S(1)]], hist: m.hist }; },
      refs: [0],
    },
    RSI: { calc: (b) => ({ lines: [['RSI', I.rsi(b.map((x) => x.close), 14), S(2)]] }), range: [0, 100], refs: [70, 30] },
    KD: {
      calc: (b) => { const r = I.kd(b.map((x) => x.high), b.map((x) => x.low), b.map((x) => x.close), 9, 3, 3); return { lines: [['K', r.k, S(0)], ['D', r.d, S(1)]] }; },
      range: [0, 100], refs: [80, 20],
    },
    ER: { calc: (b) => ({ lines: [['ER', I.er(b.map((x) => x.close), 20), S(3)]] }), range: [0, 1], refs: [0.25, 0.45] },
  };

  Modules.register('indicator', {
    title: '指標副圖',
    mount(body) {
      const { el } = U;
      let kind = localStorage.getItem('stockt.indicator') || 'MACD';
      if (!DEFS[kind]) kind = 'MACD';
      const tabs = el('div', { class: 'seg small' });
      Object.keys(DEFS).forEach((k) => tabs.append(el('button', { type: 'button', dataset: { k }, onclick: () => { kind = k; localStorage.setItem('stockt.indicator', k); paint(); } }, k)));
      const legend = el('span', { class: 'ind-legend tiny' });
      const canvas = el('canvas', { class: 'ind-canvas' });
      body.append(el('div', { class: 'ind-mod' }, el('div', { class: 'ind-bar' }, tabs, legend), canvas));

      let cache = { key: null, data: null };
      function series(bars) {
        const key = `${kind}|${KChart.theme()}|${window.StockTChart.currentScheme()}|${bars.length}|${bars[0]?.timestamp}|${bars[bars.length - 1]?.close}`;
        if (cache.key !== key) cache = { key, data: DEFS[kind].calc(bars) };
        return cache.data;
      }

      function paint() {
        tabs.querySelectorAll('button').forEach((b) => b.classList.toggle('active', b.dataset.k === kind));
        const dpr = window.devicePixelRatio || 1;
        const W = canvas.clientWidth;
        const H = canvas.clientHeight;
        if (!W || !H) return;
        canvas.width = W * dpr;
        canvas.height = H * dpr;
        const g = canvas.getContext('2d');
        g.setTransform(dpr, 0, 0, dpr, 0, 0);
        g.clearRect(0, 0, W, H);
        g.font = '11px sans-serif';

        const main = Store.get('mainChart');
        const bars = main?.kc?.bars || [];
        if (!main || bars.length < 2) {
          g.fillStyle = P().text2;
          g.fillText(main ? '等待 K 線資料…' : '版面上需要有 K 線圖', 8, 20);
          legend.textContent = '';
          return;
        }
        const chart = main.chart;
        const vr = chart.getVisibleRange();
        const from = Math.max(0, Math.floor(vr.from));
        const to = Math.min(bars.length, Math.ceil(vr.to));
        // 跟主圖同寬時直接用主圖的繪圖區寬度（y 軸寬度一樣），K 棒會完全對齊；不同寬就按比例縮放
        const mainSize = chart.getSize('candle_pane', 'main');
        const total = chart.getSize()?.width ?? 0;
        const sameWidth = mainSize?.width && Math.abs(total - W) < 3;
        const plotW = sameWidth ? mainSize.width : W - AXIS_W;
        const scaleX = sameWidth || !mainSize?.width ? 1 : plotW / mainSize.width;
        const xs = [];
        for (let i = from; i < to; i++) {
          const pt = chart.convertToPixel({ dataIndex: i }, { paneId: 'candle_pane' });
          xs[i] = (pt?.x ?? 0) * scaleX;
        }
        const d = series(bars);
        const def = DEFS[kind];
        let lo = Infinity;
        let hi = -Infinity;
        if (def.range) [lo, hi] = def.range;
        else {
          for (let i = from; i < to; i++) {
            for (const [, arr] of d.lines) if (arr[i] !== null) { lo = Math.min(lo, arr[i]); hi = Math.max(hi, arr[i]); }
            if (d.hist && d.hist[i] !== null) { lo = Math.min(lo, d.hist[i]); hi = Math.max(hi, d.hist[i]); }
          }
          if (!Number.isFinite(lo)) { lo = -1; hi = 1; }
          const pad = (hi - lo) * 0.1 || 1;
          lo -= pad; hi += pad;
        }
        const top = 6;
        const bottom = H - 6;
        const y = (v) => bottom - ((v - lo) / (hi - lo)) * (bottom - top);

        // 參考線與右側刻度
        g.strokeStyle = P().line;
        g.setLineDash([3, 3]);
        g.fillStyle = P().text2;
        for (const r of def.refs || []) {
          if (r < lo || r > hi) continue;
          g.beginPath(); g.moveTo(0, y(r)); g.lineTo(plotW, y(r)); g.stroke();
          g.fillText(String(r), plotW + 6, y(r) + 4);
        }
        g.setLineDash([]);
        g.fillText(hi.toFixed(def.range ? 0 : 2), plotW + 6, top + 8);
        g.fillText(lo.toFixed(def.range ? 0 : 2), plotW + 6, bottom);
        g.strokeStyle = P().line;
        g.beginPath(); g.moveTo(plotW + 0.5, 0); g.lineTo(plotW + 0.5, H); g.stroke();

        // MACD 柱
        const barW = Math.max(1, (plotW / Math.max(1, to - from)) * 0.6);
        if (d.hist) {
          for (let i = from; i < to; i++) {
            const v = d.hist[i];
            if (v === null) continue;
            g.fillStyle = v >= 0 ? P().up : P().down;
            const y0 = y(0);
            g.fillRect(xs[i] - barW / 2, Math.min(y0, y(v)), barW, Math.abs(y(v) - y0) || 1);
          }
        }
        // 線
        for (const [, arr, color] of d.lines) {
          g.strokeStyle = color;
          g.lineWidth = 1.2;
          g.beginPath();
          let started = false;
          for (let i = from; i < to; i++) {
            if (arr[i] === null) { started = false; continue; }
            if (!started) { g.moveTo(xs[i], y(arr[i])); started = true; } else g.lineTo(xs[i], y(arr[i]));
          }
          g.stroke();
        }
        // 十字線
        const cross = Store.get('mainCross');
        const at = cross !== null && cross !== undefined && xs[cross] !== undefined ? cross : bars.length - 1;
        if (cross !== null && cross !== undefined && xs[cross] !== undefined) {
          g.strokeStyle = P().text3;
          g.setLineDash([4, 3]);
          g.beginPath(); g.moveTo(xs[cross], 0); g.lineTo(xs[cross], H); g.stroke();
          g.setLineDash([]);
        }
        const fmt = (v) => (v === null || v === undefined ? '—' : v.toFixed(kind === 'ER' ? 2 : kind === 'MACD' ? 2 : 1));
        legend.replaceChildren(...d.lines.map(([name, arr, color]) => el('span', { style: `color:${color}` }, `${name} ${fmt(arr[at])}`)),
          d.hist ? el('span', { class: (d.hist[at] ?? 0) >= 0 ? 'up' : 'down' }, `OSC ${fmt(d.hist[at])}`) : null);
      }

      let raf = 0;
      const schedule = () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(paint); };
      const offs = [Store.on('mainChart', schedule), Store.on('mainCross', schedule), Store.on('theme', schedule)];
      const ro = new ResizeObserver(schedule);
      ro.observe(canvas);
      schedule();
      return { destroy() { offs.forEach((f) => f()); ro.disconnect(); cancelAnimationFrame(raf); } };
    },
  });
})();
