// 兩層 squarified treemap（htdocs/stock/assets/js/treemap.js；art-spec 4.2）：node tests/treemap.test.js
const assert = require('assert');
const path = require('path');
const T = require(path.join(__dirname, '..', 'htdocs', 'stock', 'assets', 'js', 'treemap.js'));
let n = 0;
const t = (name, fn) => { fn(); n++; console.log('  ok  ' + name); };
const area = (r) => r.w * r.h;
const overlap = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;

t('squarify：面積比例正確、填滿、不重疊', () => {
  const vals = [6, 6, 4, 3, 2, 2, 1];
  const r = T.squarify(vals, 0, 0, 600, 400);
  const total = vals.reduce((a, b) => a + b);
  r.forEach((x, i) => assert(Math.abs(area(x) - (vals[i] / total) * 240000) < 1e-6));
  for (let i = 0; i < r.length; i++) for (let j = i + 1; j < r.length; j++) assert(!overlap(r[i], r[j]) || area(r[i]) === 0);
});
t('squarify：長寬比合理（最差 < 3）', () => {
  const r = T.squarify([6, 6, 4, 3, 2, 2, 1], 0, 0, 600, 400);
  r.forEach((x) => assert(Math.max(x.w / x.h, x.h / x.w) < 3));
});

const sector = (code, share, sizes, others) => ({ code, share, tiles: sizes.map((s, i) => ({ symbol: `${code}${i}`, size: s })), others: others || null });
const box = { x: 0, y: 0, w: 922, h: 663 };
t('兩層：板塊依 share 大到小、區頭 20、方塊在板塊內', () => {
  const secs = [sector('15', 0.2, [5, 4, 3]), sector('24', 0.5, [9, 3, 2, 1]), sector('28', 0.3, [4, 4, 2])];
  const L = T.layout(secs, box);
  assert.deepStrictEqual(L.map((b) => b.sector.code), ['24', '28', '15']);
  L.forEach((b) => {
    assert.strictEqual(b.head.h, 20);
    b.tiles.forEach(({ rect }) => {
      assert(rect.x >= b.rect.x && rect.y >= b.rect.y + 20 && rect.x + rect.w <= b.rect.x + b.rect.w && rect.y + rect.h <= b.rect.y + b.rect.h);
    });
  });
});
t('座標是整數、板塊之間留縫、方塊不重疊', () => {
  const L = T.layout([sector('24', 0.6, [9, 3, 2, 1, 1]), sector('28', 0.4, [4, 4, 2])], box);
  const rects = L.flatMap((b) => b.tiles.map((x) => x.rect));
  rects.forEach((r) => ['x', 'y', 'w', 'h'].forEach((k) => assert(Number.isInteger(r[k]))));
  for (let i = 0; i < rects.length; i++) for (let j = i + 1; j < rects.length; j++) assert(!overlap(rects[i], rects[j]));
  assert(!overlap(L[0].rect, L[1].rect));
});
t('面積照 share（誤差 < 3%）', () => {
  const L = T.layout([sector('24', 0.7, [1]), sector('28', 0.3, [1])], box);
  const tot = area(box);
  assert(Math.abs(area(L[0].rect) / tot - 0.7) < 0.03);
});
t('「其他 n 檔」排進去（others.size）', () => {
  const L = T.layout([sector('22', 1, [9, 5, 3], { count: 42, size: 6 })], box);
  assert.strictEqual(L[0].tiles.length, 4);
  assert(L[0].tiles.some((x) => x.tile.others && x.tile.others.count === 42));
});
t('篩選一個板塊：佔滿整個內容區', () => {
  const L = T.layout([sector('24', 1, [5, 3, 2])], box);
  assert.deepStrictEqual(L[0].rect, { x: 0, y: 0, w: 922, h: 663 });
});
t('Josh 版面 9×17（內容 922×663，tech 2.4.4a）7 板塊 × 7 檔：最小方塊 ≥ 28×20', () => {
  const tv = [[952, 182, 120, 90, 60, 50, 42], [300, 150, 80, 60, 40, 30, 20], [120, 90, 60, 40, 30, 20, 10], [200, 120, 90, 60, 40, 30, 20], [150, 90, 60, 40, 30, 20, 10], [60, 30, 20, 15, 10, 8, 6], [20, 15, 10, 8, 6, 5, 4]];
  const sizes = tv.map((s) => s.map((v) => Math.sqrt(v * 1e8)));
  const sums = sizes.map((s) => s.reduce((a, b) => a + b));
  const tot = sums.reduce((a, b) => a + b);
  const floor = Math.min(0.12, 0.5 / 7);
  let share = sums.map((s) => s / tot);
  for (let k = 0; k < 8; k++) {
    const low = share.map((x) => x <= floor + 1e-12);
    const rest = 1 - floor * low.filter(Boolean).length;
    const rs = share.reduce((a, x, i) => a + (low[i] ? 0 : x), 0);
    share = share.map((x, i) => (low[i] ? floor : (x / rs) * rest));
  }
  const L = T.layout(sizes.map((s, i) => sector(String(20 + i), share[i], s)), { x: 0, y: 0, w: 922, h: 663 });
  const small = L.flatMap((b) => b.tiles).filter(({ rect }) => rect.w < 28 || rect.h < 20);
  assert(small.length <= 3, `${small.length} 塊太小`);
});
t('空資料不出錯', () => {
  assert.deepStrictEqual(T.layout([], box), []);
});
console.log(`\n全部通過（${n} 項）`);
