#!/usr/bin/env node
/* 檢查 art-spec.md 第 7、9 節（美術總監 2026-12-13 v5）
   v5（PM r3：只做桌機、第一階段＝Josh 桌機版面裡的元素、N1 規格化為 h-search）：
   1. 7.3 讀 16 個元素（手機欄可以是「—」）；每格桌機最小 ≥ r1-art-on-tech 統一表（下方 UNIFIED；tech 撤回後我接受的格除外，見 ACCEPTED）、≥ tech-spec 3.5（只比桌機）。
      tech 3.5 沒有的 v5 新元素（h-search）只列出「tech 待補」，不算錯。手機欄不判定（手機版不做，Josh 12-13）。
   2. 7.1／7.2 兩份預設版面（只有 desktop）：不重疊、不超出 12 欄、第一階段元素齊全（d-orders 第一階段不做，不必出現）、每格 ≥ 7.3 桌機最小尺寸；
      並且和 final-layout.json（Josh 12:37 排定，N1 → h-search）逐格相同。
   3. 第 9 節元素表、兩頁版面 JSON 和 7.1–7.3 完全一致。
   4. Josh 版面檢查（7.6）：final-layout.json 每一格對 v5 桌機最小尺寸，不過的格子只列出（不改 Josh 的版面、不算錯）。
   用法：node check-layout.js [art-spec.md] [tech-spec.md] [final-layout.json] */
'use strict';
const fs = require('fs');
const path = require('path');
const dir = path.join(__dirname, '..');
const spec = fs.readFileSync(process.argv[2] || path.join(dir, 'art-spec.md'), 'utf8');
const techPath = process.argv[3] || path.join(dir, 'tech-spec.md');
const tech = fs.existsSync(techPath) ? fs.readFileSync(techPath, 'utf8') : '';
const josh = JSON.parse(fs.readFileSync(process.argv[4] || path.join(dir, 'final-layout.json'), 'utf8'));

let bad = 0;
const err = (s) => { bad++; console.log('✗ ' + s); };
const N_TO_ID = { N1: 'h-search' }; // PM r3-3：Josh 的 N1 備註規格化為 h-search
const PHASE1_SKIP = new Set(['d-orders']); // PM r3-2：Josh 版面沒放，第一階段不做

// 7.3：| 頁 | 編號 | id | 名稱 | 桌機 mw | 桌機 mh | 無標題列 | 手機 mw | 手機 mh | …（手機欄 v5 可為「—」）
const MIN = {}, NAME = {}, NO = {}, PAGE = {}, MOB = {};
for (const m of spec.matchAll(/^\| (儀表板|熱力圖) \| (\d+) \| ([dh]-[\w]+) \| ([^|]+) \| (\d+) \| (\d+) \|([^|]*)\| (\d+|—) \| (\d+|—) \|/gm)) {
  MIN[m[3]] = { w: +m[5], h: +m[6] };
  MOB[m[3]] = m[8] === '—' ? null : { w: +m[8], h: +m[9] };
  NAME[m[3]] = m[4].trim(); NO[m[3]] = +m[2]; PAGE[m[3]] = m[1] === '儀表板' ? 'dashboard' : 'heatmap';
}
if (Object.keys(MIN).length !== 16) { console.log(`✗ 7.3 讀到 ${Object.keys(MIN).length} 個元素（應為 16）`); process.exit(2); }

// 統一表（r1-art-on-tech 附表，PM 7 的起點）：桌機 w,h（手機不做，不再比）
const UNIFIED = {
  'd-summary': [4, 6], 'd-equity': [4, 6], 'd-alloc': [3, 6], 'd-positions': [4, 5], 'd-orders': [4, 4], 'd-watch': [3, 5],
  'd-sectors': [3, 6], 'd-status': [3, 3], 'd-shortcut': [3, 3], 'h-toolbar': [6, 1], 'h-map': [6, 10], 'h-legend': [8, 1],
  'h-sectors': [3, 6], 'h-detail': [3, 6], 'h-status': [6, 1],
};
const ACCEPTED = new Set(['d-watch h']); // tech v2 撤回、px 實算仍放得下（7.3 說明）

// tech-spec 3.5：| id | 桌機 w×h | 手機 w×h 或 — |
const TECH = {};
for (const m of tech.matchAll(/^\| ([dh]-[\w]+) \| (\d+)×(\d+) \| (?:\d+×\d+|—) \|/gm)) TECH[m[1]] = { w: +m[2], h: +m[3] }; // 手機欄可以是「—」（v5 h-search）

console.log('## 7.3 桌機最小尺寸 vs 統一表、tech-spec 3.5（v5 只比桌機）\n');
console.log('| id | 本表 桌機 | 統一表 | tech 3.5 | 結果 |\n|---|---|---|---|---|');
const f = (o) => (o ? `${o.w}×${o.h}` : '—');
const techTodo = [], techBigger = [];
for (const id of Object.keys(MIN)) {
  const a = MIN[id], u = UNIFIED[id] ? { w: UNIFIED[id][0], h: UNIFIED[id][1] } : null, t = TECH[id];
  const probs = [], notes = [];
  for (const k of ['w', 'h']) {
    const lab = `桌機${k === 'w' ? '寬' : '高'}`;
    if (u && a[k] < u[k]) (ACCEPTED.has(`${id} ${k}`) ? notes : probs).push(`${lab} ${a[k]} < 統一表 ${u[k]}`);
    if (t && a[k] < t[k]) probs.push(`${lab} ${a[k]} < tech ${t[k]}`);
    if (t && a[k] > t[k]) techBigger.push(`${id} ${lab} ${t[k]}→${a[k]}`);
  }
  if (!t && tech) { if (u) probs.push('tech 3.5 沒有這一列'); else { notes.push('v5 新元素，tech 3.5 待補'); techTodo.push(id); } }
  if (probs.length) bad++;
  console.log(`| ${id} | ${f(a)} | ${f(u)} | ${f(t)} | ${probs.length ? '✗ ' + probs.join('、') : '✓' + (notes.length ? '（' + notes.join('、') + '）' : '')} |`);
}
console.log(`\ntech 3.5 要照本表加大的格（${techBigger.length}）：${techBigger.join('；') || '無'}；tech 3.5 要新增的列：${techTodo.join('、') || '無'}`);

// 7.1、7.2：前兩個 ```json 區塊（v5 只有 desktop）
const blocks = [...spec.matchAll(/```json\n([\s\S]*?)```/g)].slice(0, 2).map((m) => JSON.parse(m[1]));
if (blocks.length !== 2) err(`7.1／7.2 讀到 ${blocks.length} 個 json 版面（應為 2）`);
const joshPage = (pg) => josh[pg].desktop.map((o) => ({ ...o, id: N_TO_ID[o.id] || o.id }));
console.log('\n## 7.1／7.2 預設版面（桌機）\n');
blocks.forEach((L, bi) => {
  const pg = bi === 0 ? 'dashboard' : 'heatmap', page = bi === 0 ? '儀表板' : '熱力圖';
  const ids = Object.keys(MIN).filter((id) => PAGE[id] === pg);
  if (L.mobile) err(`${page} 7.${bi + 1} 還有 mobile（v5 只做桌機）`);
  const cols = L.grid && L.grid.desktop && L.grid.desktop.cols, items = L.desktop || [];
  if (cols !== 12) err(`${page} grid.desktop.cols 應為 12`);
  const seen = new Set(items.map((i) => i.id));
  ids.forEach((id) => { if (!seen.has(id) && !PHASE1_SKIP.has(id)) err(`${page} 少了 ${id}`); });
  items.forEach((it) => { if (!ids.includes(it.id)) err(`${page} 多了不屬於這頁的 ${it.id}`); if (PHASE1_SKIP.has(it.id)) err(`${page} ${it.id} 第一階段不做，不該在預設版面`); });
  const cells = {};
  for (const it of items) {
    if (it.x < 0 || it.y < 0 || it.x + it.w > 12) err(`${page} ${it.id} 超出 12 欄`);
    const m = MIN[it.id];
    if (m && (it.w < m.w || it.h < m.h)) err(`${page} ${it.id} ${it.w}×${it.h} 小於最小尺寸 ${m.w}×${m.h}`);
    for (let x = it.x; x < it.x + it.w; x++) for (let y = it.y; y < it.y + it.h; y++) {
      const k = x + ',' + y;
      if (cells[k]) err(`${page} ${it.id} 和 ${cells[k]} 在 (${k}) 重疊`); else cells[k] = it.id;
    }
  }
  const same = JSON.stringify(items) === JSON.stringify(joshPage(pg));
  if (!same) err(`${page} 7.${bi + 1} 和 final-layout.json（N1→h-search）不一致`);
  const rows = Math.max(...items.map((i) => i.y + i.h));
  const skipped = ids.filter((id) => PHASE1_SKIP.has(id));
  console.log(`- ${page}：${items.length} 個元素、12 欄、${rows} 列（約 ${rows * 34 + (rows - 1) * 8}px 高）；${same ? '和 final-layout.json 逐格相同' : '✗ 和 final-layout.json 不同'}${skipped.length ? '；第一階段不做：' + skipped.join('、') : ''}`);
});

// 第 9 節：不帶語言標記的兩個程式碼框（元素表、兩頁版面）
const sec9 = spec.split(/^## 9\./m)[1] || '';
const plain = [...sec9.matchAll(/```\n([\s\S]*?)```/g)].map((m) => m[1]);
console.log('\n## 第 9 節 JSON\n');
if (plain.length < 2) err(`第 9 節讀到 ${plain.length} 個 JSON 區塊（應為 2）`);
else {
  let E, P;
  try { E = JSON.parse(plain[0]); } catch (e) { err('第 9 節元素表不是合法 JSON：' + e.message); }
  try { P = JSON.parse(plain[1]); } catch (e) { err('第 9 節版面不是合法 JSON：' + e.message); }
  if (E) {
    if (E.length !== 16) err(`元素表 ${E.length} 筆（應為 16）`);
    for (const e of E) {
      const m = MIN[e.id];
      if (!m) { err(`元素表 ${e.id} 不在 7.3`); continue; }
      const mo = MOB[e.id];
      const want = { page: PAGE[e.id], no: NO[e.id], name: NAME[e.id], mw_d: m.w, mh_d: m.h, mw_m: mo ? mo.w : null, mh_m: mo ? mo.h : null };
      for (const k of Object.keys(want)) if (e[k] !== want[k]) err(`元素表 ${e.id}.${k} = ${e[k]}，7.3 是 ${want[k]}`);
      if (PHASE1_SKIP.has(e.id) !== (e.phase1 === false)) err(`元素表 ${e.id}.phase1 應${PHASE1_SKIP.has(e.id) ? '為 false' : '不寫'}`);
    }
    console.log(`- 元素表 ${E.length} 筆：和 7.3 ${bad ? '比對完' : '一致'}（phase1:false＝第一階段不做：${E.filter((e) => e.phase1 === false).map((e) => e.id).join('、')}）`);
  }
  if (P && blocks.length === 2) {
    ['dashboard', 'heatmap'].forEach((pg, i) => {
      if (JSON.stringify(P[pg]) !== JSON.stringify(blocks[i])) err(`第 9 節 ${pg} 版面和 7.${i + 1} 不一致`);
      else console.log(`- ${pg} 版面和 7.${i + 1} 一致`);
    });
  }
}

// Josh 版面檢查（7.6）：只列出，不算錯
console.log('\n## Josh 版面檢查（final-layout.json 桌機，N1→h-search）對 v5 桌機最小尺寸\n');
console.log('| 頁 | id | Josh 位置 | Josh 大小 | v5 最小 | 寬差（欄） | 高差（列） | 結果 |\n|---|---|---|---|---|---:|---:|---|');
const fails = [];
for (const pg of ['dashboard', 'heatmap']) for (const o of joshPage(pg)) {
  const page = pg === 'dashboard' ? '儀表板' : '熱力圖', m = MIN[o.id];
  if (!m) { fails.push(`${o.id}（不認得）`); console.log(`| ${page} | ${o.id} | x${o.x} y${o.y} | ${o.w}×${o.h} | — | — | — | ✗ 不認得 |`); continue; }
  const dw = o.w - m.w, dh = o.h - m.h, ok = dw >= 0 && dh >= 0;
  if (!ok) fails.push(`${o.id} ${o.w}×${o.h} < ${m.w}×${m.h}`);
  console.log(`| ${page} | ${o.id} | x${o.x} y${o.y} | ${o.w}×${o.h} | ${m.w}×${m.h} | ${dw >= 0 ? '+' : ''}${dw} | ${dh >= 0 ? '+' : ''}${dh} | ${ok ? '✓' : '✗ 不過（只列出，不改 Josh 的版面）'} |`);
}
console.log(`\nJosh 版面：${fails.length ? `${fails.length} 格不過：${fails.join('；')}` : '全部 ≥ v5 桌機最小尺寸，沒有不過的格子'}`);

console.log(bad ? `\n✗ ${bad} 個問題` : '\n✓ 7.3 ≥ 統一表與 tech 3.5（桌機）；預設版面＝Josh 桌機版面、不重疊、不超出、不小於最小尺寸；第 9 節和 7.1–7.3 一致');
process.exit(bad ? 1 : 0);
