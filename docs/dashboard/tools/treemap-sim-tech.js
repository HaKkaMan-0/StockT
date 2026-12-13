#!/usr/bin/env node
/* 技術總監 v5（2026-12-13，tech-spec v5 第 2.4.4a 節的依據）：h-map 在 Josh 桌機版面（9×17）與美術最小尺寸下，
   追蹤 7 個板塊 × 每板塊 7 檔（v4 預設 per_sector）是不是每一塊都 ≥ 下限 28×20（tech 2.4.4：小於這個連代號都放不下）。
   v1 版（比較 art v1／tech v1 面積規則）已不適用，整支改寫；排版算法改成和 art 的 tools/min-size.js 完全相同：
   - 面積：桌機 w = √成交值；個股下限 max(w, 0.15 × 板塊平均 w)；板塊下限 min(12%, 50% ÷ 板塊數)（PM 裁決 4、tech 2.4.4）
   - 兩層 squarified treemap（Bruls 等 2000）；區頭 20、板塊縫 2、方塊縫 1（art 4.2、4.4）
   - h-map 內容區：桌機 1280 視窗（扣捲軸 15、.grid 左右 8）＝ 1249px 12 欄；邊框 2、標題列 31、內距 5（art 7.4）
   只做桌機（Josh 12-13：手機版暫不開發），所以沒有手機列。
   成交值是「示意值」（單位億元，不是實際資料）；另外用固定亂數種子跑 2000 組隨機分布（對數常態），看結論會不會因為示意值剛好而成立。
   用法：node treemap-sim-tech.js（約 2 秒）
   結束碼：Josh 版面 h-map 9×17 在「7 板塊 × 7 檔」示意值有任何一塊 < 28×20 時為 1；其他列只報告、不影響結束碼（不過的交 PM）。 */
'use strict';

// ---- 常數（和 tech-spec v5、_market.php 同名常數一致）
const SECTOR_MAX = 7, SECTOR_PER_MAX = 10, SECTOR_TOTAL_CAP = 50;
const perSector = (n) => (n <= 0 ? SECTOR_PER_MAX : Math.min(SECTOR_PER_MAX, Math.floor(SECTOR_TOTAL_CAP / n)));
const MIN_TILE = { w: 28, h: 20 };                      // tech 2.4.4：桌機方塊下限
const JOSH = { w: 9, h: 17 };                           // final-layout.json heatmap h-map
const ART_MIN = { w: 6, h: 10 };                        // art-spec v4 7.3 h-map 桌機最小（7 板塊還沒重算）

// ---- 示意成交值（億元）：前 5 個＝DEFAULT_SECTORS，後 2 個＝tech v4 2.4.4 的示意板塊
const SECTORS = {
  半導體業: [350, 60, 45, 30, 25, 20, 15, 12, 10, 8],
  電子零組件業: [40, 30, 25, 20, 15, 12, 10, 8, 6, 5],
  航運業: [35, 25, 20, 10, 6, 4, 3, 2, 1.5, 1],
  金融保險: [20, 18, 15, 12, 10, 9, 8, 7, 6, 5],
  通信網路業: [15, 10, 8, 6, 5, 4, 3, 2.5, 2, 1.5],
  電腦及週邊設備業: [60, 30, 20, 15, 10, 8, 6, 5, 4, 3],
  光電業: [20, 15, 10, 8, 6, 5, 4, 3, 2, 1.5],
};
const NAMES = Object.keys(SECTORS);
if (NAMES.length !== SECTOR_MAX) throw new Error('示意板塊數應為 SECTOR_MAX');

// ---- 格子 → px（和 min-size.js box('h-map', 'd', w, h) 相同）
const COL = (1249 - 11 * 8) / 12;
const hmapBox = (w, h) => ({ w: w * COL + (w - 1) * 8 - 2 - 10, h: h * 34 + (h - 1) * 8 - 2 - 31 - 10 });

function squarify(items, x, y, w, h) {
  const out = []; const total = items.reduce((s, i) => s + i.v, 0); const k = (w * h) / total;
  let rest = items.map((i) => ({ ...i, a: i.v * k }));
  const worst = (row, side) => { const s = row.reduce((a, r) => a + r.a, 0); const mx = Math.max(...row.map((r) => r.a)), mn = Math.min(...row.map((r) => r.a)); return Math.max((side * side * mx) / (s * s), (s * s) / (side * side * mn)); };
  while (rest.length) {
    const side = Math.min(w, h); let row = [rest[0]], i = 1;
    while (i < rest.length && worst(row.concat(rest[i]), side) <= worst(row, side)) { row.push(rest[i]); i++; }
    rest = rest.slice(i); const s = row.reduce((a, r) => a + r.a, 0);
    if (w >= h) { const cw = s / h; let cy = y; for (const r of row) { const rh = r.a / cw; out.push({ ...r, x, y: cy, w: cw, h: rh }); cy += rh; } x += cw; w -= cw; }
    else { const ch = s / w; let cx = x; for (const r of row) { const rw = r.a / ch; out.push({ ...r, x: cx, y, w: rw, h: ch }); cx += rw; } y += ch; h -= ch; }
  }
  return out;
}
// sectors: [{name, vals:[成交值...]}]；回傳 [{sec, w, h}]（整數 px，已扣方塊縫）
function treemap(W, H, sectors) {
  const n = sectors.length, floor = Math.min(0.12, 0.5 / n);
  const secs = sectors.map(({ name, vals }) => {
    let tiles = vals.map((v) => ({ v: Math.sqrt(v) }));
    const avg = tiles.reduce((a, t) => a + t.v, 0) / tiles.length;
    tiles = tiles.map((t) => ({ v: Math.max(t.v, 0.15 * avg) })).sort((a, b) => b.v - a.v);
    return { name, tiles, v: tiles.reduce((a, t) => a + t.v, 0) };
  });
  const tot = secs.reduce((a, s) => a + s.v, 0); secs.forEach((s) => { s.v = Math.max(s.v, floor * tot); });
  secs.sort((a, b) => b.v - a.v);
  const out = [];
  for (const r of squarify(secs, 0, 0, W, H)) for (const t of squarify(r.tiles, r.x + 1, r.y + 21, r.w - 2, r.h - 22)) out.push({ sec: r.name, w: Math.round(t.w) - 1, h: Math.round(t.h) - 1 });
  return out;
}
const pick = (n, per) => NAMES.slice(0, n).map((name) => ({ name, vals: Array.from({ length: per }, (_, i) => SECTORS[name][i] ?? 1) }));
function stat(tiles) {
  const minT = tiles.reduce((m, x) => (x.w * x.h < m.w * m.h ? x : m));
  const minW = Math.min(...tiles.map((t) => t.w)), minH = Math.min(...tiles.map((t) => t.h));
  const bad = tiles.filter((t) => t.w < MIN_TILE.w || t.h < MIN_TILE.h);
  return { n: tiles.length, minT, minW, minH, bad };
}

const out = [];
const P = (s = '') => out.push(s);
let joshFail = 0;

// ---- 1. 主表：板塊數 × 每板塊檔數 × 格子尺寸
P('## 1. h-map 桌機（√成交值，示意值）：每塊都要 ≥ 28×20\n');
P('| 情況 | 格子 | 內容 px | 方塊數 | 面積最小的方塊 | 最窄 | 最矮 | < 28×20 | 結果 |');
P('|---|---|---|---:|---|---:|---:|---:|---|');
const SIZES = [['Josh 版面', JOSH.w, JOSH.h], ['美術 v4 最小', ART_MIN.w, ART_MIN.h], ['候選', 6, 11], ['候選', 6, 12], ['候選', 7, 10]];
const CASES = [
  ['5 板塊 × 10 檔（v3，50）', 5, perSector(5)],
  ['6 板塊 × 8 檔（48）', 6, perSector(6)],
  ['**7 板塊 × 7 檔（v4 預設，49）**', 7, perSector(7)],
  ['7 板塊 × 10 檔（不採用，70）', 7, 10],
];
const rowsBySize = {};
for (const [lab, w, h] of SIZES) {
  const b = hmapBox(w, h);
  for (const [clab, n, per] of CASES) {
    const s = stat(treemap(b.w, b.h, pick(n, per)));
    const ok = s.bad.length === 0;
    if (w === JOSH.w && h === JOSH.h && n === 7 && per === perSector(7) && !ok) joshFail++;
    (rowsBySize[`${w}×${h}`] ||= []).push({ n, per, ok, bad: s.bad.length });
    P(`| ${clab} | ${lab} ${w}×${h} | ${Math.floor(b.w)}×${b.h} | ${s.n} | ${s.minT.w}×${s.minT.h}（${s.minT.sec}） | ${s.minW} | ${s.minH} | ${s.bad.length}${s.bad.length ? '（' + s.bad.map((t) => `${t.sec} ${t.w}×${t.h}`).join('、') + '）' : ''} | ${ok ? '✓' : '✗'} |`);
  }
}

// ---- 2. 篩選單一板塊（h-search／h-sectors／晶片，v5）
P('\n## 2. 篩選單一板塊（v5 h-search）：h-map 只畫一個板塊\n');
P('| 情況 | 格子 | 方塊數 | 面積最小的方塊 | < 28×20 | 結果 |');
P('|---|---|---:|---|---:|---|');
// 盤後單一板塊前 30 檔＋其他（示意：半導體前 10 檔用上面的值，11～30 名從 8 億每名 ×0.85 遞減，其他 42 檔合計 31.5 億＝tech 2.6.4 盤後範例的 others）
const semi30 = [...SECTORS['半導體業'], ...Array.from({ length: 20 }, (_, i) => 8 * Math.pow(0.85, i + 1))];
const singleCases = [
  ['盤中 追蹤中板塊（代表股 7 檔）', [{ name: '半導體業', vals: SECTORS['半導體業'].slice(0, 7) }]],
  ['盤中 追蹤中板塊（追蹤 ≤ 5 個時 10 檔）', [{ name: '半導體業', vals: SECTORS['半導體業'] }]],
  ['盤後／未追蹤（前 30 檔＋其他 1 塊）', [{ name: '半導體業', vals: [...semi30, 31.5] }]],
  ['盤後 每板塊全部（示意 72 檔）', [{ name: '半導體業', vals: [...semi30, ...Array.from({ length: 42 }, (_, i) => 31.5 / 42 * (1.6 - i / 42))] }]],
];
for (const [lab, w, h] of [['Josh 版面', JOSH.w, JOSH.h], ['美術 v4 最小', ART_MIN.w, ART_MIN.h]]) {
  const b = hmapBox(w, h);
  for (const [clab, secs] of singleCases) {
    const s = stat(treemap(b.w, b.h, secs));
    P(`| ${clab} | ${lab} ${w}×${h} | ${s.n} | ${s.minT.w}×${s.minT.h} | ${s.bad.length} | ${s.bad.length ? '✗' : '✓'} |`);
  }
}

// ---- 1b. 等面積（工具列「等面積」，和成交值無關，所以是保證值）
P('\n## 1b. 等面積（h-toolbar 面積切「等面積」；和資料無關，是保證值）\n');
P('| 格子 | 7 板塊 × 7 檔 最小方塊 | 最窄 | 最矮 | < 28×20 |');
P('|---|---|---:|---:|---:|');
const eqRes = {};
for (const [lab, w, h] of SIZES) {
  const b = hmapBox(w, h); const s = stat(treemap(b.w, b.h, NAMES.map((name) => ({ name, vals: Array(7).fill(1) }))));
  eqRes[`${w}×${h}`] = s; P(`| ${lab} ${w}×${h} | ${s.minT.w}×${s.minT.h} | ${s.minW} | ${s.minH} | ${s.bad.length} |`);
}

// ---- 3. 隨機分布（不依賴示意值）：7 板塊 × 7 檔，每檔成交值 = 板塊規模 × exp(N(0, σ))，板塊規模 = exp(N(0, 1.2))
// σ 越大板塊內「龍頭比第 7 名大越多」：σ 0.8 → 每組最懸殊的板塊 第 1 名 ÷ 第 7 名 中位數約 22 倍；1.0 約 49 倍；1.3 約 156 倍
P('\n## 3. 隨機分布（7 板塊 × 7 檔，每個 σ 2000 組，固定種子 20261213）：有任何一塊 < 28×20 的組數\n');
const rndState = { seed: 20261213 };
const rnd = () => { rndState.seed = (rndState.seed * 1103515245 + 12345) % 2147483648; return rndState.seed / 2147483648; };
const gauss = () => { let u = 0, v = 0; while (u === 0) u = rnd(); while (v === 0) v = rnd(); return Math.sqrt(-2 * Math.log(u)) * Math.cos(2 * Math.PI * v); };
const TRIALS = 2000;
P('| σ（板塊內懸殊程度） | 格子 | 不過的組數 | 比例 | 不過的方塊 ÷ 全部方塊 | 不過的組每組幾塊（中位數／最多） | 窄（w < 28）／矮（h < 20） | 最小的方塊 |');
P('|---|---|---:|---:|---:|---|---|---|');
const randRes = {};
for (const sig of [0.8, 1.0, 1.3]) {
  rndState.seed = 20261213;
  const sets = Array.from({ length: TRIALS }, () => NAMES.map((name) => {
    const scale = Math.exp(gauss() * 1.2);
    return { name, vals: Array.from({ length: 7 }, () => scale * Math.exp(gauss() * sig)).sort((x, y) => y - x) };
  }));
  for (const [lab, w, h] of [...SIZES.slice(0, 3), ['整頁寬（參考）', 12, 20]]) {
    const b = hmapBox(w, h); let fail = 0, badTiles = 0, all = 0, nw = 0, nh = 0, worst = null; const per = [];
    for (const set of sets) {
      const s = stat(treemap(b.w, b.h, set)); all += s.n;
      if (s.bad.length) { fail++; per.push(s.bad.length); badTiles += s.bad.length; s.bad.forEach((t) => { if (t.w < MIN_TILE.w) nw++; if (t.h < MIN_TILE.h) nh++; }); }
      if (!worst || s.minT.w * s.minT.h < worst.w * worst.h) worst = s.minT;
    }
    per.sort((x, y) => x - y);
    randRes[`${sig}|${w}×${h}`] = fail;
    P(`| ${sig} | ${lab} ${w}×${h} | ${fail} | ${(fail / TRIALS * 100).toFixed(1)}% | ${(badTiles / all * 100).toFixed(2)}% | ${per.length ? per[per.length >> 1] + '／' + per[per.length - 1] : '—'} | ${nw}／${nh} | ${worst.w}×${worst.h} |`);
  }
}

// ---- 4. 結論
P('\n## 4. 結論');
const j = rowsBySize[`${JOSH.w}×${JOSH.h}`].find((r) => r.n === 7 && r.per === perSector(7));
const a = rowsBySize[`${ART_MIN.w}×${ART_MIN.h}`].find((r) => r.n === 7 && r.per === perSector(7));
P(`- Josh h-map ${JOSH.w}×${JOSH.h}，7 板塊 × 7 檔：示意值 ${j.ok ? '✓ 每塊 ≥ 28×20' : `✗ ${j.bad} 塊 < 28×20`}；隨機（σ 0.8／1.0）2000 組有 ${randRes[`0.8|${JOSH.w}×${JOSH.h}`]}／${randRes[`1|${JOSH.w}×${JOSH.h}`]} 組不過；等面積最小 ${eqRes[`${JOSH.w}×${JOSH.h}`].minT.w}×${eqRes[`${JOSH.w}×${JOSH.h}`].minT.h}（保證）。`);
P(`- 美術 v4 最小 ${ART_MIN.w}×${ART_MIN.h}，7 板塊 × 7 檔：示意值 ${a.ok ? '✓' : `✗ ${a.bad} 塊 < 28×20（交 PM／美術，不改 Josh 版面）`}；隨機（σ 0.8／1.0）2000 組有 ${randRes[`0.8|${ART_MIN.w}×${ART_MIN.h}`]}／${randRes[`1|${ART_MIN.w}×${ART_MIN.h}`]} 組不過。`);
for (const [, w, h] of SIZES.slice(2)) { const r = rowsBySize[`${w}×${h}`].find((x) => x.n === 7 && x.per === perSector(7)); P(`- 候選 ${w}×${h}：示意值 ${r.ok ? '✓' : '✗'}${randRes[`0.8|${w}×${h}`] !== undefined ? `、隨機（σ 0.8／1.0）${randRes[`0.8|${w}×${h}`]}／${randRes[`1|${w}×${h}`]} 組不過` : ''}。`); }
P(`- 隨機分布下任何尺寸都不能保證每塊 ≥ 28×20（12×20 在 σ 1.0 仍有 ${randRes['1|12×20']} 組／2000 不過）：√成交值面積的最小方塊取決於當天成交值，不是格子數決定得了的；所以「最小尺寸」照歷來做法以示意值判定，隨機結果另列風險。`);

console.log(out.join('\n'));
process.exit(joshFail ? 1 : 0);
