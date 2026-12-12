// 美術規範整合檢查（審查 D1、D1b）：node tests/theme_test.js
'use strict';
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const root = path.join(__dirname, '..', 'htdocs', 'stock', 'assets');
const css = fs.readFileSync(path.join(root, 'css', 'style.css'), 'utf8');
let n = 0;
const t = (name, fn) => { fn(); n++; console.log('  ok  ' + name); };

// 去掉 :root 與 [data-theme=light] 兩段變數定義，剩下的不應該有寫死的色碼（#fff 白字除外）
const body = css.replace(/:root\s*\{[^}]*\}/g, '').replace(/\[data-theme=light\]\s*\{[^}]*\}/g, '');
t('style.css 除了變數定義，沒有寫死的色碼', () => {
  const hits = (body.match(/#[0-9a-fA-F]{3,8}\b|rgba?\(/g) || []).filter((h) => h.toLowerCase() !== '#fff');
  assert.deepStrictEqual(hits, []);
});

const vars = (block) => Object.fromEntries([...block.matchAll(/--([\w-]+):\s*(#[0-9a-fA-F]{6})/g)].map((m) => [m[1], m[2]]));
const dark = vars(css.match(/:root\{color-scheme:dark;[^}]*\}/)[0]);
const light = { ...dark, ...vars(css.match(/\[data-theme=light\]\{[^}]*\}/)[0]) };

function lum(hex) {
  const c = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
  return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
}
const contrast = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };

t('買賣按鈕用 --buy／--sell 當底色（審查 D1b）', () => {
  assert.match(css, /\.btn\.primary\.buy, \.btn\.buy \{ background: var\(--buy\)/);
  assert.match(css, /\.btn\.primary\.sell, \.btn\.sell \{ background: var\(--sell\)/);
  assert.match(css, /\.order-seg button\.b\.active \{ background: var\(--buy\)/);
  assert.match(css, /\.order-seg button\.s\.active \{ background: var\(--sell\)/);
  // 白字不能放在 --up／--down 底色上（.ds.live::before 的小圓點不是白字，可以）
  const whiteOnUpDown = body.split('}').filter((r) => /background:\s*var\(--(up|down)\)/.test(r) && /color:\s*#fff/.test(r));
  assert.deepStrictEqual(whiteOnUpDown, []);
});
t('白字在 --buy／--sell 上對比 ≥ 4.5（AA）', () => {
  assert.ok(contrast('#ffffff', dark.buy) >= 4.5, `buy ${contrast('#ffffff', dark.buy).toFixed(2)}`);
  assert.ok(contrast('#ffffff', dark.sell) >= 4.5, `sell ${contrast('#ffffff', dark.sell).toFixed(2)}`);
});
t('（對照）白字在 --up／--down 上不及格，所以不能拿來當按鈕底色', () => {
  assert.ok(contrast('#ffffff', dark.up) < 4.5);
  assert.ok(contrast('#ffffff', dark.down) < 4.5);
});
t('漲跌文字在面板上可讀（深色、淺色 ≥ 4.5）', () => {
  for (const [name, v] of [['dark', dark], ['light', light]]) {
    for (const k of ['up', 'down', 'text', 'text-2']) {
      const c = contrast(v[k], v.panel);
      assert.ok(c >= 4.5, `${name} --${k} on panel ${c.toFixed(2)}`);
    }
  }
});

t('kchart.js 與指標副圖沒有寫死的色碼（都從 StockTChart.PALETTE 取）', () => {
  for (const f of ['js/kchart.js', 'js/modules/indicator.js', 'js/modules/chart.js']) {
    const src = fs.readFileSync(path.join(root, f), 'utf8');
    assert.deepStrictEqual(src.match(/'#[0-9a-fA-F]{3,8}'|rgba?\(/g) || [], [], f);
  }
});

// chart-theme.js 在 node 裡跑一次：深淺兩套樣式都產得出來，現價線跟昨收比
global.window = {};
global.document = { documentElement: { getAttribute: () => 'dark' } };
require(path.join(root, 'js', 'chart-theme.js'));
const T = window.StockTChart;
t('chart-theme：深色與淺色樣式', () => {
  assert.strictEqual(T.styles('dark').candle.bar.upColor, '#ff5a5a');
  assert.strictEqual(T.styles('light').candle.bar.upColor, '#d0262f');
});
t('chart-theme：給昨收時現價線顏色跟昨收比', () => {
  const st = T.styles('dark', 100);
  const color = st.candle.priceMark.last.line.color;
  assert.strictEqual(color({ current: { close: 101 } }), '#ff5a5a');
  assert.strictEqual(color({ current: { close: 99 } }), '#2bc47e');
  assert.strictEqual(color({ current: { close: 100 } }), '#9ba5b4');
});

console.log(`\n全部通過（${n} 項）`);
