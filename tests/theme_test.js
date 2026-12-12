// 美術規範整合檢查（審查 D1、D1b）：node tests/theme_test.js
'use strict';
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const root = path.join(__dirname, '..', 'htdocs', 'stock', 'assets');
const css = fs.readFileSync(path.join(root, 'css', 'style.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, ''); // 去掉註解
let n = 0;
const t = (name, fn) => { fn(); n++; console.log('  ok  ' + name); };

// 變數定義區塊（選擇器有 :root 的）以外，不應該有寫死的色碼（#fff 白字除外）
const blocks = [...css.matchAll(/([^{}]*):root([^{}]*)\{([^}]*)\}/g)];
const body = css.replace(/[^{}]*:root[^{}]*\{[^}]*\}/g, '');
t('style.css 除了配色變數，沒有寫死的色碼', () => {
  const hits = (body.match(/#[0-9a-fA-F]{3,8}\b|rgba?\(/g) || []).filter((h) => h.toLowerCase() !== '#fff');
  assert.deepStrictEqual(hits, []);
});

// 依 CSS 疊加順序算出每個方案 × 深淺的最終變數（審查配色方案 v2）
const SCHEMES = ['gold', 'night', 'sea', 'paper', 'neon'];
const varsOf = (text) => Object.fromEntries([...text.matchAll(/--([\w-]+):\s*(#[0-9a-fA-F]{6})/g)].map((m) => [m[1], m[2]]));
function block(sel) {
  const b = blocks.find((m) => (m[1] + ':root' + m[2]).replace(/\s/g, '').split(',').includes(sel));
  assert.ok(b, `找不到 ${sel}`);
  return varsOf(b[3]);
}
function resolve(scheme, theme) {
  let v = { ...block(':root[data-scheme=gold]') };
  if (theme === 'light') v = { ...v, ...block(':root[data-theme=light]') };
  if (scheme !== 'gold') v = { ...v, ...block(`:root[data-scheme=${scheme}]`) };
  if (theme === 'light') v = { ...v, ...block(`:root[data-scheme=${scheme}][data-theme=light]`) };
  return v;
}
const combos = SCHEMES.flatMap((s) => ['dark', 'light'].map((th) => [s, th, resolve(s, th)]));

function lum(hex) {
  const c = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
  return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
}
const contrast = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
const need = (label, fg, bg, min) => { const c = contrast(fg, bg); assert.ok(c >= min, `${label}：${fg} on ${bg} = ${c.toFixed(2)} < ${min}`); };

t('買賣按鈕用 --buy／--sell 當底色（審查 D1b）', () => {
  assert.match(css, /\.btn\.primary\.buy, \.btn\.buy \{ background: var\(--buy\)/);
  assert.match(css, /\.btn\.primary\.sell, \.btn\.sell \{ background: var\(--sell\)/);
  assert.match(css, /\.order-seg button\.b\.active \{ background: var\(--buy\)/);
  assert.match(css, /\.order-seg button\.s\.active \{ background: var\(--sell\)/);
  // 白字不能放在 --up／--down 底色上（.ds.live::before 的小圓點不是白字，可以）
  const whiteOnUpDown = body.split('}').filter((r) => /background:\s*var\(--(up|down)\)/.test(r) && /color:\s*#fff/.test(r));
  assert.deepStrictEqual(whiteOnUpDown, []);
});
t('十種組合都定義齊全', () => {
  for (const [s, th, v] of combos) {
    for (const k of ['bg', 'panel', 'text', 'text-2', 'up', 'down', 'buy', 'sell', 'accent-strong', 'accent-text', 'band', 'band-text', 'band-text-2']) {
      assert.ok(v[k], `${s}/${th} 缺 --${k}`);
    }
  }
});
t('十種組合：買賣按鈕白字對比 ≥ 4.5', () => {
  for (const [s, th, v] of combos) { need(`${s}/${th} 買`, '#ffffff', v.buy, 4.5); need(`${s}/${th} 賣`, '#ffffff', v.sell, 4.5); }
});
t('十種組合：漲跌與文字在面板上 ≥ 4.5', () => {
  for (const [s, th, v] of combos) for (const k of ['up', 'down', 'text', 'text-2']) need(`${s}/${th} --${k}`, v[k], v.panel, 4.5);
});
t('十種組合：主要按鈕（accent-text on accent-strong）≥ 4.5', () => {
  for (const [s, th, v] of combos) need(`${s}/${th} 主要按鈕`, v['accent-text'], v['accent-strong'], 4.5);
});
t('十種組合：頁首色帶文字 ≥ 4.5、次要文字 ≥ 3', () => {
  for (const [s, th, v] of combos) { need(`${s}/${th} 色帶`, v['band-text'], v.band, 4.5); need(`${s}/${th} 色帶次要`, v['band-text-2'], v.band, 3); }
});
t('主要按鈕：深色方案深色字、淺色方案白字', () => {
  for (const [s, th, v] of combos) {
    if (th === 'light') assert.strictEqual(v['accent-text'], '#ffffff', `${s}/light`);
    else assert.ok(lum(v['accent-text']) < 0.05, `${s}/dark 應是深色字 ${v['accent-text']}`);
  }
});

t('下單區窄的時候不溢出：快速價格整排換行、按鈕字不折、可用現金可換行、標題省略', () => {
  assert.match(css, /\.order-top \{[^}]*flex-wrap: wrap/);
  assert.match(css, /\.order-quick \{[^}]*min-width: 132px/);
  assert.match(css, /\.order-quick \.btn \{[^}]*white-space: nowrap/);
  assert.match(css, /\.mod-title \{[^}]*text-overflow: ellipsis/);
});
t('kchart.js 與指標副圖沒有寫死的色碼（都從 StockTChart.PALETTE 取）', () => {
  for (const f of ['js/kchart.js', 'js/modules/indicator.js', 'js/modules/chart.js']) {
    const src = fs.readFileSync(path.join(root, f), 'utf8');
    assert.deepStrictEqual(src.match(/'#[0-9a-fA-F]{3,8}'|rgba?\(/g) || [], [], f);
  }
});

// chart-theme.js 在 node 裡跑一次：五套 × 深淺，跟 CSS 同一組色，現價標籤字看得清楚
let attrs = { 'data-theme': 'dark', 'data-scheme': null };
global.window = {};
global.document = { documentElement: { getAttribute: (k) => attrs[k] } };
require(path.join(root, 'js', 'chart-theme.js'));
const T = window.StockTChart;
t('chart-theme：沒有或不認得的 data-scheme 一律墨金', () => {
  assert.strictEqual(T.currentScheme(), 'gold');
  attrs['data-scheme'] = 'xxx';
  assert.strictEqual(T.currentScheme(), 'gold');
  assert.strictEqual(T.styles().candle.bar.upColor, '#ff5d4f');
});
t('chart-theme：PALETTE.dark／light 跟著目前方案（kchart、indicator 不用改）', () => {
  attrs['data-scheme'] = 'sea';
  assert.strictEqual(T.PALETTE.dark.up, '#ff8a8a');
  assert.strictEqual(T.PALETTE.light.up, '#c81f2b');
});
t('chart-theme：五套 × 深淺的漲跌與主色跟 CSS 一致', () => {
  for (const [s, th, v] of combos) {
    const p = T.palette(th, s);
    assert.strictEqual(p.up, v.up, `${s}/${th} up`);
    assert.strictEqual(p.down, v.down, `${s}/${th} down`);
    assert.strictEqual(p.panel, v.panel, `${s}/${th} panel`);
  }
});
t('chart-theme：現價標籤字（markText）在漲跌色上看得清楚（≥ 3）', () => {
  for (const s of SCHEMES) for (const th of ['dark', 'light']) {
    const p = T.palette(th, s);
    need(`${s}/${th} 漲`, p.markText, p.up, 3);
    need(`${s}/${th} 跌`, p.markText, p.down, 3);
  }
});
t('chart-theme：給昨收時現價線顏色跟昨收比', () => {
  attrs['data-scheme'] = 'gold';
  const color = T.styles('dark', 100).candle.priceMark.last.line.color;
  assert.strictEqual(color({ current: { close: 101 } }), '#ff5d4f');
  assert.strictEqual(color({ current: { close: 99 } }), '#2fd47c');
  assert.strictEqual(color({ current: { close: 100 } }), '#dccbaa');
});
t('每套都有名稱、說明、深淺預覽色', () => {
  for (const s of SCHEMES) {
    assert.ok(T.SCHEMES[s].name && T.SCHEMES[s].desc);
    assert.strictEqual(T.SCHEMES[s].swatch.dark.length, 5);
    assert.strictEqual(T.SCHEMES[s].swatch.light.length, 5);
  }
  assert.strictEqual(T.DEFAULT_SCHEME, 'gold');
});

console.log(`\n全部通過（${n} 項）`);
