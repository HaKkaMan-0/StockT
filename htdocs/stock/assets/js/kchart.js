/*
 * KLineChart 10 包裝：台股樣式（紅漲綠跌、深色）、繁中語系、台北時區，
 * 以及用 indicators.js（Pulse 插件演算法）註冊的自訂指標。
 *
 *   const c = KChart.create(el, { onRange, onCrosshair });
 *   c.load(symbol, tf, bars)      // bars: [{timestamp(ms), open, high, low, close, volume}]
 *   c.push(bar)                   // 更新最後一根或新增一根
 *   c.setOverlays(['TW_MA', 'PULSE_BOLL'])   // 主圖疊加
 *   c.setSub('PULSE_MACD' | null)            // 圖內副圖（多圖分割每格用）
 */
(function () {
  'use strict';
  const K = window.klinecharts;
  const I = window.Indicators;

  const UP = '#ef5350';
  const DOWN = '#26a69a';
  const TEXT = '#9aa4b2';
  const GRID = '#1e2431';
  const AXIS = '#2a3140';

  // ---------------------------------------------------------------- 語系

  K.registerLocale('zh-TW', {
    time: '時間：', open: '開：', high: '高：', low: '低：', close: '收：', volume: '量：',
    change: '漲跌：', turnover: '金額：', second: '秒', minute: '分', hour: '時', day: '日', week: '週', month: '月', year: '年',
  });

  // ---------------------------------------------------------------- 自訂指標（Pulse 演算法）

  const closes = (list) => list.map((k) => k.close);
  const rows = (len, cols) => Array.from({ length: len }, (_, i) => {
    const r = {};
    for (const [key, arr] of cols) if (arr[i] !== null && arr[i] !== undefined && !Number.isNaN(arr[i])) r[key] = arr[i];
    return r;
  });
  const LINE_COLORS = ['#f5c542', '#e46cf5', '#4fc3f7', '#ff8a65', '#90caf9'];
  const lineStyles = (colors) => ({ lines: colors.map((color) => ({ color, size: 1, style: 'solid', smooth: false, dashedValue: [2, 2] })) });

  K.registerIndicator({
    name: 'TW_MA', shortName: 'MA', series: 'price', precision: 2, calcParams: [5, 10, 20, 60], shouldOhlc: false,
    figures: [5, 10, 20, 60].map((p) => ({ key: `ma${p}`, title: `MA${p}: `, type: 'line' })),
    regenerateFigures: (params) => params.map((p) => ({ key: `ma${p}`, title: `MA${p}: `, type: 'line' })),
    styles: lineStyles(LINE_COLORS),
    calc: (list, ind) => rows(list.length, ind.calcParams.map((p) => [`ma${p}`, I.sma(closes(list), p)])),
  });

  K.registerIndicator({
    name: 'PULSE_EMA', shortName: 'EMA', series: 'price', precision: 2, calcParams: [20, 50],
    figures: [20, 50].map((p) => ({ key: `ema${p}`, title: `EMA${p}: `, type: 'line' })),
    regenerateFigures: (params) => params.map((p) => ({ key: `ema${p}`, title: `EMA${p}: `, type: 'line' })),
    styles: lineStyles(['#ffd54f', '#90caf9']),
    calc: (list, ind) => rows(list.length, ind.calcParams.map((p) => [`ema${p}`, I.ema(closes(list), p)])),
  });

  K.registerIndicator({
    name: 'PULSE_BOLL', shortName: 'BOLL', series: 'price', precision: 2, calcParams: [20, 2],
    figures: [{ key: 'up', title: '上: ', type: 'line' }, { key: 'mid', title: '中: ', type: 'line' }, { key: 'dn', title: '下: ', type: 'line' }],
    styles: lineStyles(['#9575cd', '#b39ddb', '#9575cd']),
    calc: (list, ind) => {
      const b = I.bollinger(closes(list), ind.calcParams[0], ind.calcParams[1]);
      return rows(list.length, [['up', b.upper], ['mid', b.mid], ['dn', b.lower]]);
    },
  });

  K.registerIndicator({
    name: 'PULSE_MACD', shortName: 'MACD', precision: 2, calcParams: [12, 26, 9],
    figures: [
      { key: 'dif', title: 'DIF: ', type: 'line' },
      { key: 'dea', title: 'DEA: ', type: 'line' },
      {
        key: 'osc', title: 'OSC: ', type: 'bar', baseValue: 0,
        styles: ({ data }) => {
          const v = data.current?.osc ?? 0;
          return { style: 'fill', color: v >= 0 ? UP : DOWN, borderColor: v >= 0 ? UP : DOWN };
        },
      },
    ],
    styles: lineStyles(['#4fc3f7', '#ffb74d']),
    calc: (list, ind) => {
      const [f, s, sig] = ind.calcParams;
      const m = I.macd(closes(list), f, s, sig);
      return rows(list.length, [['dif', m.dif], ['dea', m.dea], ['osc', m.hist]]);
    },
  });

  K.registerIndicator({
    name: 'PULSE_RSI', shortName: 'RSI', precision: 1, calcParams: [14], minValue: 0, maxValue: 100,
    figures: [{ key: 'rsi', title: 'RSI: ', type: 'line' }],
    styles: lineStyles(['#ce93d8']),
    calc: (list, ind) => rows(list.length, [['rsi', I.rsi(closes(list), ind.calcParams[0])]]),
  });

  K.registerIndicator({
    name: 'TW_KD', shortName: 'KD', precision: 1, calcParams: [9, 3, 3], minValue: 0, maxValue: 100,
    figures: [{ key: 'k', title: 'K: ', type: 'line' }, { key: 'd', title: 'D: ', type: 'line' }],
    styles: lineStyles(['#4fc3f7', '#ffb74d']),
    calc: (list, ind) => {
      const r = I.kd(list.map((k) => k.high), list.map((k) => k.low), closes(list), ...ind.calcParams);
      return rows(list.length, [['k', r.k], ['d', r.d]]);
    },
  });

  K.registerIndicator({
    name: 'PULSE_ER', shortName: 'ER', precision: 2, calcParams: [20], minValue: 0, maxValue: 1,
    figures: [{ key: 'er', title: 'ER: ', type: 'line' }],
    styles: lineStyles(['#80cbc4']),
    calc: (list, ind) => rows(list.length, [['er', I.er(closes(list), ind.calcParams[0])]]),
  });

  const OVERLAYS = { TW_MA: 'MA', PULSE_EMA: 'EMA', PULSE_BOLL: '布林' };
  const SUBS = { PULSE_MACD: 'MACD', PULSE_RSI: 'RSI', TW_KD: 'KD', PULSE_ER: 'ER' };

  // ---------------------------------------------------------------- 樣式

  const STYLES = {
    grid: { horizontal: { color: GRID }, vertical: { color: GRID } },
    candle: {
      bar: {
        compareRule: 'current_open',
        upColor: UP, downColor: DOWN, noChangeColor: TEXT,
        upBorderColor: UP, downBorderColor: DOWN, noChangeBorderColor: TEXT,
        upWickColor: UP, downWickColor: DOWN, noChangeWickColor: TEXT,
      },
      priceMark: {
        high: { color: TEXT }, low: { color: TEXT },
        last: { upColor: UP, downColor: DOWN, noChangeColor: TEXT },
      },
      tooltip: { title: { show: false }, legend: { color: TEXT } },
    },
    indicator: {
      ohlc: { upColor: 'rgba(239,83,80,.55)', downColor: 'rgba(38,166,154,.55)', noChangeColor: TEXT },
      bars: [{ upColor: 'rgba(239,83,80,.55)', downColor: 'rgba(38,166,154,.55)', noChangeColor: TEXT }],
      tooltip: { title: { color: TEXT }, legend: { color: TEXT } },
      lastValueMark: { show: false },
    },
    xAxis: { axisLine: { color: AXIS }, tickLine: { color: AXIS }, tickText: { color: TEXT } },
    yAxis: { axisLine: { color: AXIS }, tickLine: { color: AXIS }, tickText: { color: TEXT } },
    separator: { color: AXIS },
    crosshair: {
      horizontal: { line: { color: '#5d6675' }, text: { backgroundColor: '#363c4e', borderColor: '#363c4e' } },
      vertical: { line: { color: '#5d6675' }, text: { backgroundColor: '#363c4e', borderColor: '#363c4e' } },
    },
  };

  const PERIODS = {
    1: { type: 'minute', span: 1 }, 5: { type: 'minute', span: 5 }, 15: { type: 'minute', span: 15 },
    60: { type: 'minute', span: 60 }, 240: { type: 'hour', span: 4 }, D: { type: 'day', span: 1 }, W: { type: 'week', span: 1 },
  };
  const TF_LABEL = { 1: '1分', 5: '5分', 15: '15分', 60: '60分', 240: '4H', D: '日', W: '週' };
  // 小數位跟升降單位走（審查 D2）：500–999 元 0 位、ETF 2 位
  const precisionOf = (p, sym) => U.decimals(p, sym);

  /** compact：多圖分割的小格子，不畫成交量、圖例只在滑鼠移上去時顯示 */
  function create(el, { onRange, onCrosshair, compact = false } = {}) {
    const styles = compact ? {
      ...STYLES,
      candle: { ...STYLES.candle, tooltip: { ...STYLES.candle.tooltip, showRule: 'follow_cross' } },
      indicator: { ...STYLES.indicator, tooltip: { ...STYLES.indicator.tooltip, showRule: 'follow_cross' } },
    } : STYLES;
    const chart = K.init(el, { locale: 'zh-TW', timezone: 'Asia/Taipei', styles });
    let bars = [];
    let pushBar = null;
    let overlays = [];
    let sub = null;
    let subPaneId = null;

    if (!compact) chart.createIndicator('VOL', false);
    chart.setDataLoader({
      getBars: ({ type, callback }) => callback(type === 'init' ? bars : [], false),
      subscribeBar: ({ callback }) => { pushBar = callback; },
      unsubscribeBar: () => { pushBar = null; },
    });
    if (onRange) chart.subscribeAction('onVisibleRangeChange', onRange);
    if (onCrosshair) chart.subscribeAction('onCrosshairChange', onCrosshair);

    const ro = new ResizeObserver(() => chart.resize());
    ro.observe(el);

    return {
      chart,
      get bars() { return bars; },
      load(symbol, tf, list) {
        bars = list;
        const last = list.length ? list[list.length - 1].close : 100;
        chart.setSymbol({ ticker: `${symbol}|${tf}|${Date.now()}`, pricePrecision: precisionOf(last, symbol), volumePrecision: 0 });
        chart.setPeriod(PERIODS[tf]);
      },
      push(bar) {
        const last = bars[bars.length - 1];
        if (last && bar.timestamp === last.timestamp) bars[bars.length - 1] = bar;
        else if (!last || bar.timestamp > last.timestamp) bars.push(bar);
        else return;
        pushBar?.(bar);
      },
      setOverlays(names) {
        overlays.forEach((n) => chart.removeIndicator({ paneId: 'candle_pane', name: n }));
        overlays = names.filter((n) => OVERLAYS[n]);
        overlays.forEach((n) => chart.createIndicator({ name: n, paneId: 'candle_pane' }, true));
      },
      setSub(name) {
        if (subPaneId) chart.removeIndicator({ paneId: subPaneId });
        sub = SUBS[name] ? name : null;
        if (sub) chart.createIndicator(sub);
        subPaneId = sub ? chart.getIndicators({ name: sub })[0]?.paneId ?? null : null;
      },
      dispose() {
        ro.disconnect();
        K.dispose(el);
      },
    };
  }

  window.KChart = { create, OVERLAYS, SUBS, PERIODS, TF_LABEL, TIMEFRAMES: ['1', '5', '15', '60', '240', 'D', 'W'] };
})();
