// 指標單元測試：node tests/indicators.test.js
// 包含與 Pulse 插件雛形（tests/fixtures/pulse-prototype-indicators.js）的逐點比對。
'use strict';
const assert = require('assert');
const I = require('../htdocs/stock/assets/js/indicators.js');
const P = require('./fixtures/pulse-prototype-indicators.js');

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

t('EMA 從第一筆開始算，前 n−1 筆不顯示', () => {
  const e = I.ema([1, 2, 3, 4, 5], 3);
  // k = 0.5：1 → 1.5 → 2.25 → 3.125 → 4.0625
  assert.deepStrictEqual(e.slice(0, 2), [null, null]);
  near(e[2], 2.25, 1e-12);
  near(e[4], 4.0625, 1e-12);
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
  assert.strictEqual(m.dif[32], null);
  assert.notStrictEqual(m.dif[33], null);
  assert.notStrictEqual(m.dea[33], null);
  near(m.hist[60], m.dif[60] - m.dea[60], 1e-12);
});

t('ER：單邊走勢 = 1、來回震盪 = 0', () => {
  assert.strictEqual(I.er([1, 2, 3, 4, 5, 6], 5)[5], 1);
  assert.strictEqual(I.er(Array.from({ length: 21 }, (_, i) => i))[19], null); // 預設 20 根
  assert.strictEqual(I.er(Array.from({ length: 21 }, (_, i) => i))[20], 1);
  assert.deepStrictEqual([0.1, 0.3, 0.5, null].map((x) => I.regimeOf(x)), ['range', 'neutral', 'trend', 'neutral']);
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

// ---------------------------------------------------------------- 與插件雛形逐點比對
// 固定種子的隨機走勢（含平盤、跳空），500 根，類似 1 分 K
function series(seed, len = 500) {
  let s = seed;
  const rnd = () => ((s = (s * 1103515245 + 12345) % 2147483648) / 2147483648);
  const out = [];
  let p = 100;
  for (let i = 0; i < len; i++) {
    const r = rnd();
    p = r < 0.1 ? p : Math.max(1, p * (1 + (rnd() - 0.5) * (r > 0.97 ? 0.08 : 0.01)));
    out.push(Math.round(p * 100) / 100);
  }
  return out;
}
const same = (a, b, label) => {
  assert.strictEqual(a.length, b.length, label + ' 長度');
  a.forEach((x, i) => {
    if (x === null || b[i] === null) assert.strictEqual(x, b[i], `${label}[${i}] 空值位置不同`);
    else assert.ok(Math.abs(x - b[i]) < 1e-9, `${label}[${i}]：${x} ≠ ${b[i]}`);
  });
};
[1, 7, 42].forEach((seed) => {
  const v = series(seed);
  t(`與插件一致（種子 ${seed}）：EMA 20/50、布林、MACD、RSI、ER`, () => {
    same(I.ema(v, 20), P.ema(v, 20), 'EMA20');
    same(I.ema(v, 50), P.ema(v, 50), 'EMA50');
    const b = I.bollinger(v, 20, 2);
    const pb = P.bb(v, 20, 2);
    same(b.mid, pb.map((x) => x && x.m), 'BB 中');
    same(b.upper, pb.map((x) => x && x.u), 'BB 上');
    same(b.lower, pb.map((x) => x && x.l), 'BB 下');
    const m = I.macd(v);
    const pm = P.macd(v);
    same(m.dif, pm.map((x) => x && x.m), 'DIF');
    same(m.dea, pm.map((x) => x && x.s), 'DEA');
    same(m.hist, pm.map((x) => x && x.h), 'OSC');
    same(I.rsi(v, 14), P.rsi(v, 14), 'RSI');
    same(I.er(v, 20), P.er(v, 20), 'ER');
  });
});

t('刻意的差異：價格完全沒動時 RSI 回 50（插件回 100）', () => {
  const flat = new Array(20).fill(100);
  assert.strictEqual(I.rsi(flat, 14)[19], 50);
  assert.ok(P.rsi(flat, 14)[19] > 99.99);
});

console.log(`\n全部通過（${n} 項）`);
