// 日期與價格範圍工具的統計文字（U.rangeStats）：node tests/drawing_test.js
const assert = require('assert');
const path = require('path');
global.window = {};
global.Node = function () {};
require(path.join(__dirname, '..', 'htdocs', 'stock', 'assets', 'js', 'util.js'));
const U = window.U;

let n = 0;
const t = (name, fn) => { fn(); n++; console.log('  ok  ' + name); };
const day = (d) => Date.UTC(2026, 0, d) - 8 * 3600e3;

t('往上：根數、天數、漲幅與百分比', () => {
  const s = U.rangeStats({ dataIndex: 10, timestamp: day(1), value: 1000 }, { dataIndex: 22, timestamp: day(17), value: 1081 }, '2330');
  assert.strictEqual(s.bars, 12);
  assert.strictEqual(s.days, 16);
  assert.strictEqual(s.change, 81);
  assert.strictEqual(s.pct.toFixed(2), '8.10');
  assert.strictEqual(s.label, '12 根・16 天｜▲ 81（+8.10%）');
});
t('往下、反方向畫（右到左）：根數天數取絕對值，漲跌看終點減起點', () => {
  const s = U.rangeStats({ dataIndex: 30, timestamp: day(20), value: 50.5 }, { dataIndex: 25, timestamp: day(13), value: 48.2 }, '2603');
  assert.strictEqual(s.bars, 5);
  assert.strictEqual(s.days, 7);
  assert.strictEqual(s.label, '5 根・7 天｜▼ 2.3（−4.55%）');
});
t('ETF 用兩位小數；沒動時顯示 0', () => {
  const s = U.rangeStats({ dataIndex: 1, timestamp: day(1), value: 150 }, { dataIndex: 1, timestamp: day(1), value: 150 }, '0050');
  assert.strictEqual(s.label, '0 根・0 天｜0.00（0.00%）');
});
t('點還沒畫完（第二點缺 dataIndex）時不壞掉', () => {
  const s = U.rangeStats({ dataIndex: 3, timestamp: day(1), value: 100 }, { timestamp: day(2), value: 101 }, '2330');
  assert.strictEqual(s.bars, null);
  assert.match(s.label, /^1 天｜▲ 1/);
});
console.log(`\n全部通過（${n} 項）`);
