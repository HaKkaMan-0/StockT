/* 美術總監提供（2026-12-12）：KLineChart 10.1.1 的深色／淺色樣式。由 docs/design/ 收錄，未改動。 */
(function (global) {
  'use strict';
  var PALETTE = {
    dark: { up: '#ff5a5a', down: '#2bc47e', flat: '#9ba5b4', line: '#232a36', line2: '#313a49', text: '#e8ecf2', text2: '#9ba5b4', text3: '#808a99', accent: '#4d8dff', panel: '#11151c', series: ['#f0b44c', '#56c2f5', '#b592ff', '#c9d1dc'] },
    light: { up: '#d0262f', down: '#087a4b', flat: '#566070', line: '#e1e5eb', line2: '#cdd3dc', text: '#151a22', text2: '#566070', text3: '#636c7a', accent: '#2160d9', panel: '#ffffff', series: ['#b07800', '#0b6fa8', '#6d3fd6', '#4a5361'] }
  };
  var FONT = 'Inter, "Noto Sans TC", "PingFang TC", "Microsoft JhengHei", system-ui, sans-serif';
  function currentTheme() { return document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark'; }
  function alpha(hex, a) { var n = parseInt(hex.slice(1), 16); return 'rgba(' + (n >> 16 & 255) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')'; }
  function styles(theme, prevClose) {
    var p = PALETTE[theme || currentTheme()] || PALETTE.dark;
    var up = p.up, dn = p.down, flat = p.flat, line = p.line, line2 = p.line2, t1 = p.text, t2 = p.text2, t3 = p.text3, acc = p.accent, panel = p.panel, font = FONT, series = p.series;
    var axis = { axisLine: { show: false }, tickLine: { show: false }, tickText: { color: t2, size: 11, family: font } };
    var crossText = { color: t1, backgroundColor: line2, borderColor: line2, size: 11, family: font, borderRadius: 2 };
    var crossLine = { color: t3, style: 'dashed', dashedValue: [4, 3], size: 1 };
    var out = {
      grid: { show: true, horizontal: { show: true, color: line, style: 'dashed', dashedValue: [2, 4], size: 1 }, vertical: { show: false } },
      candle: {
        type: 'candle_solid',
        bar: { compareRule: 'current_open', upColor: up, downColor: dn, noChangeColor: flat, upBorderColor: up, downBorderColor: dn, noChangeBorderColor: flat, upWickColor: up, downWickColor: dn, noChangeWickColor: flat },
        priceMark: {
          show: true,
          high: { show: true, color: t2, textSize: 11, textFamily: font },
          low: { show: true, color: t2, textSize: 11, textFamily: font },
          last: { show: true, compareRule: 'previous_close', upColor: up, downColor: dn, noChangeColor: flat, line: { show: true, style: 'dashed', dashedValue: [4, 4], size: 1 }, text: { show: true, color: '#ffffff', size: 11, family: font } }
        },
        tooltip: { showRule: 'always', title: { color: t1, size: 12, family: font }, legend: { color: t2, size: 12, family: font } }
      },
      indicator: {
        ohlc: { compareRule: 'current_open', upColor: up, downColor: dn, noChangeColor: flat },
        bars: [{ upColor: alpha(up, 0.55), downColor: alpha(dn, 0.55), noChangeColor: alpha(flat, 0.55) }],
        lines: series.map(function (c) { return { color: c, size: 1.25 }; }),
        lastValueMark: { show: false },
        tooltip: { title: { color: t2, size: 12, family: font }, legend: { color: t2, size: 12, family: font } }
      },
      xAxis: axis, yAxis: axis,
      separator: { size: 1, color: line, activeBackgroundColor: alpha(acc, 0.14) },
      crosshair: { show: true, horizontal: { show: true, line: crossLine, text: crossText }, vertical: { show: true, line: crossLine, text: crossText } },
      overlay: { line: { color: acc }, point: { color: acc, borderColor: panel, activeColor: acc, activeBorderColor: panel } }
    };
    if (typeof prevClose === 'number' && prevClose > 0) {
      var vsPrev = function (data) { var c = data && data.current ? data.current.close : null; return c == null || c === prevClose ? flat : (c > prevClose ? up : dn); };
      out.candle.priceMark.last.line.color = vsPrev;
      out.candle.priceMark.last.text.backgroundColor = vsPrev;
    }
    return out;
  }
  function initOptions(theme, prevClose) { return { locale: 'zh-TW', timezone: 'Asia/Taipei', thousandsSeparator: { sign: ',' }, styles: styles(theme, prevClose), layout: { yAxis: { position: 'right' } } }; }
  function registerZhTW() {
    if (!global.klinecharts || !global.klinecharts.registerLocale) return;
    global.klinecharts.registerLocale('zh-TW', { time: '時間', open: '開', high: '高', low: '低', close: '收', volume: '量', change: '漲跌', turnover: '成交值', second: '秒', minute: '分', hour: '時', day: '日', week: '週', month: '月', year: '年' });
  }
  function apply(chart, theme, prevClose) { chart.setStyles(styles(theme, prevClose)); }
  global.StockTChart = { PALETTE: PALETTE, styles: styles, initOptions: initOptions, registerZhTW: registerZhTW, apply: apply };
})(window);
