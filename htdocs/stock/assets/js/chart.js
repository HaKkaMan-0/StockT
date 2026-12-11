/*
 * Lightweight Charts 4.2.0 包裝：主圖（K 線、量、均線類指標）+ 副圖（MACD、RSI、KD、ER）。
 * 主圖與副圖的時間軸與十字線同步。台股慣例：紅漲綠跌。
 * 依授權要求開啟 attributionLogo，並在頁面上標示 TradingView 與連結。
 */
(function () {
  'use strict';
  const LWC = window.LightweightCharts;
  const I = window.Indicators;

  const UP = '#ef5350';
  const DOWN = '#26a69a';
  const TZ_OFFSET = 8 * 3600; // 圖表以 UTC 顯示，分 K 時間加 8 小時才會是台北時間
  const C = {
    ma5: '#f5c542', ma10: '#e46cf5', ma20: '#4fc3f7', ma60: '#ff8a65',
    ema20: '#ffd54f', ema50: '#90caf9', bb: '#9575cd',
    dif: '#4fc3f7', dea: '#ffb74d', rsi: '#ce93d8', k: '#4fc3f7', d: '#ffb74d', er: '#80cbc4',
  };

  function chartOptions(timeVisible) {
    return {
      autoSize: true,
      layout: {
        background: { type: 'solid', color: '#131722' },
        textColor: '#b2bac6',
        fontFamily: '-apple-system, "Segoe UI", "Microsoft JhengHei", "PingFang TC", sans-serif',
        attributionLogo: true,
      },
      grid: { vertLines: { color: '#1e2431' }, horzLines: { color: '#1e2431' } },
      rightPriceScale: { borderColor: '#2a3140', minimumWidth: 72 },
      timeScale: { borderColor: '#2a3140', timeVisible, secondsVisible: false, rightOffset: 4 },
      crosshair: { mode: LWC.CrosshairMode.Normal },
      handleScroll: { vertTouchDrag: false }, // 手機上下滑交給頁面捲動
      localization: { locale: 'zh-TW' },
    };
  }

  const lineOpts = (color, extra = {}) => ({
    color, lineWidth: 1, priceLineVisible: false, lastValueVisible: false, crosshairMarkerVisible: false, ...extra,
  });

  const toLine = (times, values) => values.map((v, i) => (v === null || Number.isNaN(v) ? { time: times[i] } : { time: times[i], value: v }));

  /** 副圖定義：建立 series、填資料 */
  const SUBS = {
    macd: {
      label: 'MACD 12,26,9',
      create(chart) {
        return {
          hist: chart.addHistogramSeries({ priceLineVisible: false, lastValueVisible: false }),
          dif: chart.addLineSeries(lineOpts(C.dif)),
          dea: chart.addLineSeries(lineOpts(C.dea)),
        };
      },
      fill(s, t, bars) {
        const m = I.macd(bars.map((b) => b.close));
        s.hist.setData(m.hist.map((v, i) => (v === null ? { time: t[i] } : { time: t[i], value: v, color: v >= 0 ? UP : DOWN })));
        s.dif.setData(toLine(t, m.dif));
        s.dea.setData(toLine(t, m.dea));
        return (i) => `DIF ${fmt(m.dif[i], 2)}  DEA ${fmt(m.dea[i], 2)}  OSC ${fmt(m.hist[i], 2)}`;
      },
    },
    rsi: {
      label: 'RSI 14',
      create(chart) {
        const line = chart.addLineSeries(lineOpts(C.rsi, { autoscaleInfoProvider: () => ({ priceRange: { minValue: 0, maxValue: 100 } }) }));
        line.createPriceLine({ price: 70, color: '#555d6b', lineStyle: 2, lineWidth: 1, axisLabelVisible: false });
        line.createPriceLine({ price: 30, color: '#555d6b', lineStyle: 2, lineWidth: 1, axisLabelVisible: false });
        return { line };
      },
      fill(s, t, bars) {
        const r = I.rsi(bars.map((b) => b.close), 14);
        s.line.setData(toLine(t, r));
        return (i) => `RSI ${fmt(r[i], 1)}`;
      },
    },
    kd: {
      label: 'KD 9,3,3',
      create(chart) {
        const k = chart.addLineSeries(lineOpts(C.k));
        const d = chart.addLineSeries(lineOpts(C.d));
        k.createPriceLine({ price: 80, color: '#555d6b', lineStyle: 2, lineWidth: 1, axisLabelVisible: false });
        k.createPriceLine({ price: 20, color: '#555d6b', lineStyle: 2, lineWidth: 1, axisLabelVisible: false });
        return { k, d };
      },
      fill(s, t, bars) {
        const r = I.kd(bars.map((b) => b.high), bars.map((b) => b.low), bars.map((b) => b.close), 9, 3, 3);
        s.k.setData(toLine(t, r.k));
        s.d.setData(toLine(t, r.d));
        return (i) => `K ${fmt(r.k[i], 1)}  D ${fmt(r.d[i], 1)}`;
      },
    },
    er: {
      label: 'ER 20',
      create(chart) {
        // 跟插件一樣：固定 0～1，畫出盤整（0.25）與趨勢（0.45）門檻
        const line = chart.addLineSeries(lineOpts(C.er, { autoscaleInfoProvider: () => ({ priceRange: { minValue: 0, maxValue: 1 } }) }));
        line.createPriceLine({ price: I.ER_RANGE, color: '#e9a84c', lineStyle: 2, lineWidth: 1, axisLabelVisible: true, title: '' });
        line.createPriceLine({ price: I.ER_TREND, color: UP, lineStyle: 2, lineWidth: 1, axisLabelVisible: true, title: '' });
        return { line };
      },
      fill(s, t, bars) {
        const r = I.er(bars.map((b) => b.close), 20);
        s.line.setData(toLine(t, r));
        const name = { range: '盤整', trend: '趨勢', neutral: '中性' };
        return (i) => `ER ${fmt(r[i], 2)}  ${r[i] === null ? '' : name[I.regimeOf(r[i])]}`;
      },
    },
  };

  /** 'YYYY-MM-DD' → ISO 週代號，例如 '2026-W50' */
  function isoWeek(ymd) {
    const d = new Date(ymd + 'T00:00:00Z');
    const day = (d.getUTCDay() + 6) % 7; // 週一 = 0
    d.setUTCDate(d.getUTCDate() - day + 3); // 該週的週四決定年份
    const firstThu = new Date(Date.UTC(d.getUTCFullYear(), 0, 4));
    const week = 1 + Math.round(((d - firstThu) / 86400000 - 3 + ((firstThu.getUTCDay() + 6) % 7)) / 7);
    return `${d.getUTCFullYear()}-W${week}`;
  }

  function fmt(v, d) {
    return v === null || v === undefined || Number.isNaN(v) ? '—' : Number(v).toFixed(d);
  }

  class StockChart {
    constructor(mainEl, subsEl, legendEl) {
      this.mainEl = mainEl;
      this.subsEl = subsEl;
      this.legendEl = legendEl;
      this.bars = [];
      this.intraday = false;
      this.inds = new Set();
      this.overlays = [];
      this.subs = []; // {key, chart, series, legendEl, legendFn}
      this.syncing = false;

      this.main = LWC.createChart(mainEl, chartOptions(false));
      this.candle = this.main.addCandlestickSeries({
        upColor: UP, downColor: DOWN, borderUpColor: UP, borderDownColor: DOWN, wickUpColor: UP, wickDownColor: DOWN,
      });
      this.volume = this.main.addHistogramSeries({ priceScaleId: 'vol', priceFormat: { type: 'volume' }, priceLineVisible: false, lastValueVisible: false });
      this.main.priceScale('vol').applyOptions({ scaleMargins: { top: 0.82, bottom: 0 } });
      this.candle.priceScale().applyOptions({ scaleMargins: { top: 0.06, bottom: 0.22 } });

      this.main.timeScale().subscribeVisibleLogicalRangeChange((r) => this.syncRange(this.main, r));
      this.main.subscribeCrosshairMove((p) => this.onCrosshair(this.main, p));
    }

    /** bars: [{time, open, high, low, close, volume}]；分 K 的 time 是 unix 秒 */
    setData(bars, { intraday, weekly = false }) {
      const changedMode = intraday !== this.intraday;
      this.intraday = intraday;
      this.weekly = weekly;
      this.bars = bars.map((b) => ({ ...b }));
      if (changedMode) {
        const opts = { timeScale: { timeVisible: intraday } };
        this.main.applyOptions(opts);
        this.subs.forEach((s) => s.chart.applyOptions(opts));
      }
      this.fill();
      this.main.timeScale().fitContent();
      if (!intraday && this.bars.length > 120) {
        const n = this.bars.length;
        this.main.timeScale().setVisibleLogicalRange({ from: n - 120, to: n + 3 });
      }
    }

    setIndicators(inds) {
      this.inds = new Set(inds);
      this.rebuildOverlays();
      this.rebuildSubs();
      this.fill();
      const r = this.main.timeScale().getVisibleLogicalRange();
      if (r) this.syncRange(this.main, r);
    }

    /** 用最新成交價更新最後一根 K 棒（日 K 換日、週 K 換週時新增一根） */
    updateLast(price, quote) {
      if (!this.bars.length || price === null || price === undefined) return;
      const last = this.bars[this.bars.length - 1];
      if (!this.intraday && quote && quote.time) {
        const day = quote.time.slice(0, 10);
        if (day > last.time && !(this.weekly && isoWeek(day) === isoWeek(last.time))) {
          this.bars.push({ time: day, open: quote.open ?? price, high: quote.high ?? price, low: quote.low ?? price, close: price, volume: 0 });
          this.fill();
          return;
        }
        if (day < last.time) return;
      }
      last.close = price;
      last.high = Math.max(last.high, price);
      last.low = Math.min(last.low, price);
      this.fill();
    }

    times() {
      return this.bars.map((b) => (this.intraday ? b.time + TZ_OFFSET : b.time));
    }

    rebuildOverlays() {
      this.overlays.forEach((o) => this.main.removeSeries(o.series));
      this.overlays = [];
      const add = (key, label, color, calc, extra) => {
        this.overlays.push({ key, label, color, calc, series: this.main.addLineSeries(lineOpts(color, extra)) });
      };
      const closes = () => this.bars.map((b) => b.close);
      if (this.inds.has('ma')) {
        [5, 10, 20, 60].forEach((n) => add(`ma${n}`, `MA${n}`, C[`ma${n}`], () => I.sma(closes(), n)));
      }
      if (this.inds.has('ema')) {
        [20, 50].forEach((n) => add(`ema${n}`, `EMA${n}`, C[`ema${n}`], () => I.ema(closes(), n), { lineStyle: 2 }));
      }
      if (this.inds.has('bb')) {
        let cache = null;
        const bb = () => (cache && cache.n === this.bars.length && cache.c === this.bars.at(-1)?.close ? cache.v : (cache = { n: this.bars.length, c: this.bars.at(-1)?.close, v: I.bollinger(closes(), 20, 2) }).v);
        add('bbU', 'BB上', C.bb, () => bb().upper);
        add('bbM', 'BB中', C.bb, () => bb().mid, { lineStyle: 2 });
        add('bbL', 'BB下', C.bb, () => bb().lower);
      }
    }

    rebuildSubs() {
      const want = Object.keys(SUBS).filter((k) => this.inds.has(k));
      // 移除不要的
      this.subs = this.subs.filter((s) => {
        if (want.includes(s.key)) return true;
        s.chart.remove();
        s.wrap.remove();
        return false;
      });
      // 依固定順序補上缺的
      want.forEach((key) => {
        if (this.subs.some((s) => s.key === key)) return;
        const wrap = document.createElement('div');
        wrap.className = 'sub-chart';
        const legend = document.createElement('div');
        legend.className = 'legend sub-legend';
        const el = document.createElement('div');
        el.className = 'sub-chart-canvas';
        wrap.append(legend, el);
        // 主圖已顯示 TradingView 標誌、頁面下方也有連結，副圖就不重複顯示
        const base = chartOptions(this.intraday);
        const chart = LWC.createChart(el, {
          ...base,
          layout: { ...base.layout, attributionLogo: false },
          timeScale: { ...base.timeScale, visible: false },
        });
        chart.timeScale().subscribeVisibleLogicalRangeChange((r) => this.syncRange(chart, r));
        chart.subscribeCrosshairMove((p) => this.onCrosshair(chart, p));
        this.subs.push({ key, chart, wrap, legendEl: legend, series: SUBS[key].create(chart), legendFn: null });
      });
      const order = Object.keys(SUBS);
      this.subs.sort((a, b) => order.indexOf(a.key) - order.indexOf(b.key));
      this.subs.forEach((s) => this.subsEl.appendChild(s.wrap));
    }

    fill() {
      const t = this.times();
      const data = this.bars.map((b, i) => ({ time: t[i], open: b.open, high: b.high, low: b.low, close: b.close }));
      this.candle.setData(data);
      this.volume.setData(this.bars.map((b, i) => ({
        time: t[i], value: b.volume || 0, color: b.close >= b.open ? 'rgba(239,83,80,0.45)' : 'rgba(38,166,154,0.45)',
      })));
      this.overlayValues = {};
      this.overlays.forEach((o) => {
        const v = o.calc();
        this.overlayValues[o.key] = v;
        o.series.setData(toLine(t, v));
      });
      this.subs.forEach((s) => {
        s.legendFn = SUBS[s.key].fill(s.series, t, this.bars);
      });
      this.renderLegend(this.bars.length - 1);
    }

    syncRange(source, range) {
      if (this.syncing || !range) return;
      this.syncing = true;
      [this.main, ...this.subs.map((s) => s.chart)].forEach((c) => {
        if (c !== source) c.timeScale().setVisibleLogicalRange(range);
      });
      this.syncing = false;
    }

    onCrosshair(source, param) {
      if (this.syncingCross) return;
      this.syncingCross = true;
      const idx = param && param.logical !== undefined && param.time !== undefined
        ? Math.max(0, Math.min(this.bars.length - 1, Math.round(param.logical)))
        : this.bars.length - 1;
      const charts = [{ chart: this.main, series: this.candle }, ...this.subs.map((s) => ({ chart: s.chart, series: Object.values(s.series).at(-1) }))];
      charts.forEach(({ chart, series }) => {
        if (chart === source) return;
        if (param && param.time !== undefined) chart.setCrosshairPosition(this.bars[idx]?.close ?? 0, param.time, series);
        else chart.clearCrosshairPosition();
      });
      this.renderLegend(idx);
      this.syncingCross = false;
    }

    renderLegend(i) {
      const b = this.bars[i];
      if (!b) {
        this.legendEl.textContent = '';
        this.subs.forEach((s) => (s.legendEl.textContent = SUBS[s.key].label));
        return;
      }
      const prev = this.bars[i - 1];
      const chg = prev ? ((b.close - prev.close) / prev.close) * 100 : null;
      const cls = chg === null ? '' : chg >= 0 ? 'up' : 'down';
      const timeLabel = this.intraday
        ? new Date((b.time + TZ_OFFSET) * 1000).toISOString().slice(5, 16).replace('T', ' ')
        : this.weekly ? `${b.time} 當週` : b.time;
      let html = `<span class="muted">${timeLabel}</span> 開 ${b.open} 高 ${b.high} 低 ${b.low} 收 <span class="${cls}">${b.close}</span>`
        + (chg === null ? '' : ` <span class="${cls}">(${chg >= 0 ? '+' : ''}${chg.toFixed(2)}%)</span>`)
        + ` 量 ${(b.volume || 0).toLocaleString()}`;
      const ov = this.overlays.map((o) => `<span style="color:${o.color}">${o.label} ${fmt(this.overlayValues?.[o.key]?.[i], 2)}</span>`).join(' ');
      if (ov) html += `<br>${ov}`;
      this.legendEl.innerHTML = html;
      this.subs.forEach((s) => {
        s.legendEl.textContent = `${SUBS[s.key].label}  ${s.legendFn ? s.legendFn(i) : ''}`;
      });
    }
  }

  window.StockChart = StockChart;
})();
