/* 美術總監提供：KLineChart 10.1.1 的樣式。v2（2026-12-12）：五套配色 × 深淺，預設墨金。 */
(function (global) {
  'use strict';
  var PALETTES = {"gold":{"dark":{"up":"#ff5d4f","down":"#2fd47c","line":"#56442a","line2":"#716048","text":"#fff6e6","text2":"#dccbaa","text3":"#b6a282","accent":"#e8b44c","panel":"#21180c","markText":"#111111","flat":"#dccbaa","series":["#e8b44c","#7cc4f2","#f08fb8","#e6dcc8"]},"light":{"up":"#bf1b20","down":"#006b3a","line":"#d8c39a","line2":"#baa783","text":"#1a1308","text2":"#4a3c24","text3":"#64543a","accent":"#8a5800","panel":"#fffaef","markText":"#ffffff","flat":"#4a3c24","series":["#8a5800","#1b6596","#a8306a","#4a3c24"]}},"night":{"dark":{"up":"#ff5c5c","down":"#1fd47f","line":"#2c4270","line2":"#4c5f87","text":"#f3f7ff","text2":"#b9c8e4","text3":"#93a6c8","accent":"#4c94ff","panel":"#0f1b31","markText":"#111111","flat":"#b9c8e4","series":["#ffc14d","#6fd0ff","#c39bff","#e2e8f2"]},"light":{"up":"#cf1d29","down":"#00773f","line":"#b2c6e6","line2":"#97aac7","text":"#0a1426","text2":"#34445f","text3":"#4f607b","accent":"#1a59d4","panel":"#ffffff","markText":"#ffffff","flat":"#34445f","series":["#9a6200","#0b6aa6","#6a3cd4","#3b465a"]}},"sea":{"dark":{"up":"#ff8a8a","down":"#3ee88f","line":"#1d6680","line2":"#3e7e94","text":"#e9fbff","text2":"#ace0ec","text3":"#86c2d1","accent":"#2ec4ff","panel":"#063343","markText":"#111111","flat":"#ace0ec","series":["#ffc65a","#2ec4ff","#f28fd6","#d7eef4"]},"light":{"up":"#c81f2b","down":"#007248","line":"#a8d2dc","line2":"#8eb6c0","text":"#03222c","text2":"#24525e","text3":"#3e6772","accent":"#00688f","panel":"#ffffff","markText":"#ffffff","flat":"#24525e","series":["#946100","#00688f","#9e2f86","#2f4f57"]}},"paper":{"dark":{"up":"#ff8a82","down":"#3ccc86","line":"#605f58","line2":"#797871","text":"#fbfaf5","text2":"#d2d0c7","text3":"#bdbbb1","accent":"#8fb4ff","panel":"#323230","markText":"#111111","flat":"#d2d0c7","series":["#f2b84f","#93b6ff","#e39bd8","#f1eee4"]},"light":{"up":"#c8102e","down":"#006b3f","line":"#c8c1ac","line2":"#aaa492","text":"#0c0c0b","text2":"#3a3732","text3":"#55514a","accent":"#14317f","panel":"#ffffff","markText":"#ffffff","flat":"#3a3732","series":["#a06400","#14317f","#8e2f86","#3a3732"]}},"neon":{"dark":{"up":"#ff4f72","down":"#2bec9e","line":"#4a3392","line2":"#6651a3","text":"#f6f1ff","text2":"#cdbff2","text3":"#a998d6","accent":"#b98cff","panel":"#1d0f40","markText":"#111111","flat":"#cdbff2","series":["#ffc04d","#4fd6ff","#ff8fe1","#e5dcff"]},"light":{"up":"#cc1236","down":"#00774a","line":"#cbbcf0","line2":"#aea0d2","text":"#140a33","text2":"#3e3266","text3":"#564a80","accent":"#5a22d6","panel":"#ffffff","markText":"#ffffff","flat":"#3e3266","series":["#9a5f00","#0a6c9a","#5a22d6","#3e3266"]}}};
  var SCHEMES = {"gold":{"name":"墨金","desc":"暖黑配金色，質感沉穩（預設）","swatch":{"dark":["#150f07","#e8b44c","#ff5d4f","#2fd47c","#1a1206"],"light":["#ecd8ac","#e8b44c","#bf1b20","#006b3a","#1a1208"]}},"night":{"name":"夜幕藍","desc":"藍黑配亮藍，冷靜專業","swatch":{"dark":["#08101e","#1f56c8","#ff5c5c","#1fd47f","#ffffff"],"light":["#e4ecf9","#1a59d4","#cf1d29","#00773f","#ffffff"]}},"sea":{"name":"深海","desc":"深青藍配青色，長時間看盤最舒服","swatch":{"dark":["#032430","#0b6a8a","#ff8a8a","#3ee88f","#ffffff"],"light":["#bfe5e6","#06506a","#c81f2b","#007248","#ffffff"]}},"paper":{"name":"紙本財經","desc":"米白紙配黑字，投影列印最清楚","swatch":{"dark":["#272725","#f1eee4","#ff8a82","#3ccc86","#141412"],"light":["#f1ede2","#0c0c0b","#c8102e","#006b3f","#ffffff"]}},"neon":{"name":"霓虹夜市","desc":"紫黑配電光紫，年輕有活力","swatch":{"dark":["#13072b","#6c2bf0","#ff4f72","#2bec9e","#ffffff"],"light":["#e6dcfb","#5a22d6","#cc1236","#00774a","#ffffff"]}}};
  var DEFAULT_SCHEME = 'gold';
  var FONT = 'Inter, "Noto Sans TC", "PingFang TC", "Microsoft JhengHei", system-ui, sans-serif';
  function currentTheme() { return document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark'; }
  function currentScheme() { var s = document.documentElement.getAttribute('data-scheme'); return PALETTES[s] ? s : DEFAULT_SCHEME; }
  function palette(theme, scheme) { var set = PALETTES[scheme] || PALETTES[currentScheme()]; return set[theme || currentTheme()] || set.dark; }
  // 相容 v1：PALETTE.dark／PALETTE.light 回傳「目前方案」的色票（kchart.js、indicator.js 不用改）
  var PALETTE = {};
  Object.defineProperty(PALETTE, 'dark', { enumerable: true, get: function () { return palette('dark'); } });
  Object.defineProperty(PALETTE, 'light', { enumerable: true, get: function () { return palette('light'); } });
  function alpha(hex, a) { var n = parseInt(hex.slice(1), 16); return 'rgba(' + (n >> 16 & 255) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')'; }
  function styles(theme, prevClose) {
    var p = palette(theme);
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
          last: { show: true, compareRule: 'previous_close', upColor: up, downColor: dn, noChangeColor: flat, line: { show: true, style: 'dashed', dashedValue: [4, 4], size: 1 }, text: { show: true, color: p.markText, size: 11, family: font } }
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
  global.StockTChart = { PALETTE: PALETTE, PALETTES: PALETTES, SCHEMES: SCHEMES, DEFAULT_SCHEME: DEFAULT_SCHEME, palette: palette, currentScheme: currentScheme, styles: styles, alpha: alpha, initOptions: initOptions, registerZhTW: registerZhTW, apply: apply };
})(window);
