// 指標單元測試：node tests/indicators.test.js
// Obsidian 插件的指標搬過來後，可以在這裡加上「兩邊結果一致」的比對。
'use strict';
const assert = require('assert');
const I = require('../htdocs/stock/assets/js/indicators.js');

let n = 0;
function t(name, fn) {
  fn();
  n++;
  console.log('  ok  ' + name);
}
const near = (a, b, eps = 0.01) => assert.ok(Math.abs(a - b) < eps, `${a} ≠ ${b}`);

t('SMA', () => {
  assert.deepStrictEqual(I.sma([1, 2, 3, 4, 5], 3), [null, null, 2, 3, 4]);
});

t('EMA 以 SMA 當種子', () => {
  const e = I.ema([1, 2, 3, 4, 5], 3);
  assert.deepStrictEqual(e.slice(0, 3), [null, null, 2]);
  near(e[3], 3); // 4×0.5 + 2×0.5
  near(e[4], 4);
});

// StockCharts「RSI」教學範例的收盤價與 RSI(14)。
// 他們的試算表把平均漲跌四捨五入到小數兩位，所以表上的值比精確值高約 0.07，容許誤差設 0.1。
const closes = [44.34, 44.09, 44.15, 43.61, 44.33, 44.83, 45.10, 45.42, 45.84, 46.08, 45.89, 46.03, 45.61, 46.28, 46.28, 46.00, 46.03, 46.41, 46.22, 45.64];
t('RSI 14（Wilder）對照 StockCharts 範例', () => {
  const r = I.rsi(closes, 14);
  assert.strictEqual(r[13], null);
  [70.53, 66.32, 66.55, 69.41, 66.36, 57.97].forEach((want, i) => near(r[14 + i], want, 0.1));
});

t('RSI 一路上漲 = 100', () => {
  assert.strictEqual(I.rsi([1, 2, 3, 4, 5, 6], 3).at(-1), 100);
});

t('布林中軌 = SMA，上下軌對稱', () => {
  const b = I.bollinger(closes, 20, 2);
  near(b.mid[19], I.sma(closes, 20)[19], 1e-9);
  near(b.upper[19] - b.mid[19], b.mid[19] - b.lower[19], 1e-9);
});

t('MACD 柱狀 = DIF − DEA', () => {
  const xs = Array.from({ length: 80 }, (_, i) => 100 + Math.sin(i / 5) * 5 + i * 0.1);
  const m = I.macd(xs);
  assert.strictEqual(m.dif[24], null);
  assert.notStrictEqual(m.dif[25], null);
  assert.strictEqual(m.dea[32], null);
  assert.notStrictEqual(m.dea[33], null);
  near(m.hist[60], m.dif[60] - m.dea[60], 1e-12);
});

t('ER：單邊走勢 = 1、來回震盪 = 0', () => {
  assert.strictEqual(I.er([1, 2, 3, 4, 5, 6], 5)[5], 1);
  assert.strictEqual(I.er([1, 2, 1, 2, 1, 2, 1], 6)[6], 0);
});

t('KD 介於 0～100，收在最高點時 K 往上', () => {
  const h = [10, 11, 12, 13, 14, 15, 16, 17, 18, 19];
  const l = h.map((x) => x - 1);
  const c = h.slice();
  const r = I.kd(h, l, c, 9, 3, 3);
  assert.strictEqual(r.k[7], null);
  near(r.k[8], 50 * 2 / 3 + 100 / 3);
  assert.ok(r.k[9] > r.k[8] && r.k[9] <= 100);
  assert.ok(r.d[9] < r.k[9]);
});

console.log(`\n全部通過（${n} 項）`);
