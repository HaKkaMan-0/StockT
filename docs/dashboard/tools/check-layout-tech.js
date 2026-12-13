#!/usr/bin/env node
/* 技術總監（2026-12-13 v2，第 2 輪審查用；v3：d-status 預設高度改讀 art 7.1，不再固定 3）：
   1. art-spec 7.3（桌機 mw×mh、手機 mw×mh 兩組）對 tech-spec 3.5（桌機 w×h、手機 w×h），逐格比對。
      PM 裁決 7：兩表取大為準 → art 任何一格小於 tech 是錯誤；art 大於 tech 是 tech-spec 要跟著改的格。
   2. art 7.1／7.2 預設版面 對 max(art 7.3, tech 3.5)（依裝置）。
   3. 狀態組合下的寬度重算（技術自己用 StockT 935b880 style.css 的實際 CSS 估寬，不用 min-size.js 的常數）：
      h-toolbar 桌機列數、d-status 第 2 行、h-status 各時段（含「未開啟行情程式」）行數。
   4. h-map 手機盤後「前 10 檔＋其他」＝每板塊 11 塊時，等面積在 7.3 手機最小尺寸下的方塊大小。
   v5（PM 第 3 輪裁決，Josh 12-13 只做桌機、定版面）：
   - tech 3.5 多一列 h-search（v5 新元素）；art 7.3 還沒有這列時只報告「art 未定」，不算錯。
   - 新增第 5 部分：Josh 的 final-layout.json（只有 desktop；N1＝h-search）每個元素 ≥ max(art 7.3, tech 3.5) 桌機；
     另外用 px 重算 7 個板塊的 h-sectors 與 h-search 兩行內容（h-map 7 板塊見 treemap-sim-tech.js）。
   - 手機的第 1、2、4 部分照舊算（Josh 12-13：手機版暫不開發，只留參考，結果仍計入結束碼以免表格兩邊對不上）。
   用法：node check-layout-tech.js [art-spec.md] [tech-spec.md] [final-layout.json]
   有錯誤（art < tech、預設版面小於下限、狀態組合放不下）時結束碼 1。只讀不寫。 */
'use strict';
const fs = require('fs');
const path = require('path');
const art = fs.readFileSync(process.argv[2] || path.join(__dirname, '..', 'art-spec.md'), 'utf8');
const tech = fs.readFileSync(process.argv[3] || path.join(__dirname, '..', 'tech-spec.md'), 'utf8');
let errors = 0;

// ---- 讀 art 7.3：| 頁 | 編號 | id | 名稱 | 桌機 mw | 桌機 mh | 無標題列 | 手機 mw | 手機 mh | …
const ART = {};
// v5：手機欄可能是「—」（h-search 手機不做）→ mobile 為 null
for (const m of art.matchAll(/^\| (儀表板|熱力圖) \| \d+ \| ([dh]-[\w]+) \| [^|]+ \| (\d+) \| (\d+) \|([^|]*)\| (\d+|—) \| (\d+|—) \|/gm)) {
  ART[m[2]] = { desktop: { w: +m[3], h: +m[4] }, mobile: m[6] === '—' ? null : { w: +m[6], h: +m[7] }, nohead: /✓/.test(m[5]) };
}
// ---- 讀 tech 3.5：| id | 桌機 w×h | 手機 w×h | 標題列 |
const TECH = {};
for (const m of tech.matchAll(/^\| ([dh]-[\w]+) \| (\d+)×(\d+) \| (?:(\d+)×(\d+)|—)[^|]*\|/gm)) TECH[m[1]] = { desktop: { w: +m[2], h: +m[3] }, mobile: m[4] ? { w: +m[4], h: +m[5] } : null };
const NEW_V5 = ['h-search']; // tech v5 新元素；art 7.3 可能還沒有
const artMissing = Object.keys(TECH).filter((id) => !ART[id]);
if (Object.keys(ART).length < 15 || Object.keys(TECH).length < 15 || Object.keys(ART).some((id) => !TECH[id]) || artMissing.some((id) => !NEW_V5.includes(id))) {
  console.error(`讀表失敗：art 7.3 讀到 ${Object.keys(ART).length} 個、tech 3.5 讀到 ${Object.keys(TECH).length} 個（至少 15；tech 只可多出 ${NEW_V5.join('、')}）`); process.exit(2);
}
const s = (o) => (o ? `${o.w}×${o.h}` : '—');

console.log('## 1. art 7.3 對 tech 3.5（桌機對桌機、手機對手機；PM 7：取大）\n');
console.log('| id | art 桌機 | tech 桌機 | art 手機 | tech 手機 | 結果 |');
console.log('|---|---|---|---|---|---|');
const techMustChange = [];
for (const id of Object.keys(TECH)) {
  const a = ART[id], t = TECH[id], out = [];
  if (!a) { console.log(`| ${id} | — | ${s(t.desktop)} | — | ${s(t.mobile)} | art 未定（v5 新元素，等美術 v5） |`); continue; }
  for (const dev of ['desktop', 'mobile']) for (const k of ['w', 'h']) {
    const lab = `${dev === 'desktop' ? '桌機' : '手機'}${k === 'w' ? '寬' : '高'}`;
    if (!a[dev] || !t[dev]) { if (!!a[dev] !== !!t[dev]) out.push(`${lab} 一邊是「—」`); continue; }
    if (a[dev][k] < t[dev][k]) { out.push(`✗ ${lab} art ${a[dev][k]} < tech ${t[dev][k]}`); errors++; }
    else if (a[dev][k] > t[dev][k]) { out.push(`${lab} art 較大`); techMustChange.push(`${id} ${lab} ${t[dev][k]}→${a[dev][k]}`); }
  }
  console.log(`| ${id} | ${s(a.desktop)} | ${s(t.desktop)} | ${s(a.mobile)} | ${s(t.mobile)} | ${out.length ? out.join('、') : '✓ 相同'} |`);
}
console.log(`\nart 小於 tech 的格：${errors} 個。tech 3.5 要照 art 加大的格（${techMustChange.length} 格）：${techMustChange.join('；') || '無'}`);

// ---- 2. 預設版面（art 7.1、7.2 的 ```json 區塊）對 max(art, tech)
console.log('\n## 2. art 預設版面 對 max(art 7.3, tech 3.5)\n');
const blocks = [...art.matchAll(/```json\n([\s\S]*?)```/g)].map((m) => JSON.parse(m[1]));
blocks.forEach((L, bi) => {
  for (const dev of ['desktop', 'mobile']) {
    if (!L[dev]) { console.log(`- ${bi === 0 ? '儀表板' : '熱力圖'} ${dev}：（art v5 預設版面沒有 ${dev}，手機不做）`); continue; }
    const probs = L[dev].filter((it) => { const a = (ART[it.id] || {})[dev] || { w: 0, h: 0 }, t = (TECH[it.id] || {})[dev] || { w: 0, h: 0 }; return it.w < Math.max(a.w, t.w) || it.h < Math.max(a.h, t.h); })
      .map((it) => `${it.id} ${it.w}×${it.h}`);
    if (probs.length) errors += probs.length;
    console.log(`- ${bi === 0 ? '儀表板' : '熱力圖'} ${dev}：${probs.length ? '✗ ' + probs.join('；') : '✓'}`);
  }
});

// ---- 3. 狀態組合寬度重算
// 內容寬：沿用 art 7.4 的換算（桌機 1249px 12 欄、手機 344px 4 欄；邊框 2；內距 有標題列左右 10、無標題列 6），讓兩邊數字可直接對照。
const COL = { desktop: (1249 - 11 * 8) / 12, mobile: (344 - 3 * 8) / 4 };
const cw = (id, dev, w) => w * COL[dev] + (w - 1) * 8 - 2 - 2 * (ART[id].nohead ? 6 : 10);
const ch = (id, h) => h * 34 + (h - 1) * 8 - 2 - (ART[id].nohead ? 0 : 31) - 2 * (ART[id].nohead ? 3 : 8);
// 字寬：中日文與全形 1em；其餘 0.6em（和 min-size.js 同一個估法，差別只在下面各控制的 padding／字級照 style.css）
const tw = (str, px) => [...str].reduce((a, c) => a + (/[　-鿿＀-￯]/.test(c) ? px : px * 0.6), 0);
function rows(items, width, gap) { // items: {w, brk}；brk＝文字可在字間斷行
  let n = 1, x = 0;
  for (const it of items) {
    const need = (x ? gap : 0) + it.w;
    if (x + need <= width) { x += need; continue; }
    if (!it.brk) { n++; x = it.w; continue; }
    let left = it.w - Math.max(0, width - x - (x ? gap : 0));
    while (left > 0) { n++; x = Math.min(left, width); left -= width; }
  }
  return n;
}
const box = (w) => ({ w, brk: false });
const txt = (str, px = 12) => ({ w: tw(str, px), brk: true });
console.log('\n## 3. 狀態組合下放不放得下（技術依 style.css 實際 CSS 估寬）\n');
console.log('估寬依據：.mod-body 13px；.chips button＝字寬＋左右 padding 10＋邊框 1（style.css 358 行）；.seg button＝字寬＋左右 10（158 行）；'
  + 'select＝最長選項字寬＋padding 8×2＋邊框 2＋原生箭頭約 20（129–133 行）；控制之間 8（晶片間 6 也用 8 近似）。板塊名稱照 seed.php 的 sectors.name（API 回的就是它）。\n');

// 3a. h-toolbar 桌機
const chip = (name) => tw(name, 13) + 22;
const seg = (a, b) => tw(a, 13) + tw(b, 13) + 40 + 3;
const sel = (longest) => tw(longest, 13) + 16 + 2 + 20;
// v5：熱力圖最多 7 個板塊（v4 上限 7）。預設 5 個＋2 個示意；最長＝seed.php 名稱最長的 7 個
const DEFAULT_SECTORS = ['半導體業', '電子零組件業', '航運業', '金融保險', '通信網路業', '電腦及週邊設備業', '光電業'];
const LONG_SECTORS = ['電腦及週邊設備業', '電子零組件業', '生技醫療業', '油電燃氣業', '通信網路業', '電子通路業', '資訊服務業'];
function toolbarRows(width, sectors, eod, withLink) {
  const items = [box(seg('盤中', '盤後'))];
  // 晶片以「一顆」為單位換行（比 art 寫的「以控制為單位」寬鬆，取對美術有利的算法）
  ['全部', ...sectors, ...(eod ? ['全部上市產業'] : [])].forEach((n) => items.push(box(chip(n))));
  if (withLink && width >= 480) items.push(box(tw('改追蹤板塊 ›', 12))); // art 2-1：窄（< 480）時才藏
  items.push(box(sel('成交值（平方根）')));
  if (eod) { items.push(box(tw('每板塊：', 13) + 4 + sel('前 30 檔'))); items.push(box(sel('2026-12-11'))); }
  items.push(box(seg('方塊', '列表')));
  return rows(items, width, 8);
}
const tbH = (n) => n * 28 + (n - 1) * 6; // 桌機控制高 28、列距 6
const tbCases = [['art 7.3 最小', ART['h-toolbar'].desktop.w, ART['h-toolbar'].desktop.h]];
for (const L of blocks) for (const it of L.desktop) if (it.id === 'h-toolbar') tbCases.push(['art 7.2 預設（＝Josh）', it.w, it.h]);
console.log('| h-toolbar 桌機 | 內容 px | 追蹤板塊 | 改追蹤板塊連結 | 盤中列數 | 盤後列數 | 需要高 | 內容高 | 結果 |');
console.log('|---|---|---|---|---:|---:|---:|---:|---|');
for (const [lab, w, h] of tbCases) for (const [sl, secs] of [['預設 5 個＋2', DEFAULT_SECTORS], ['名稱最長的 7 個', LONG_SECTORS]]) for (const link of [false, true]) {
  const W = cw('h-toolbar', 'desktop', w), H = ch('h-toolbar', h);
  const nl = toolbarRows(W, secs, false, link), ne = toolbarRows(W, secs, true, link), need = tbH(Math.max(nl, ne));
  const ok = need <= H; if (!ok) errors++;
  console.log(`| ${lab} ${w}×${h} | ${Math.floor(W)}×${H} | ${sl} | ${link ? '有' : '不算'} | ${nl} | ${ne} | ${need} | ${H} | ${ok ? '✓' : '✗'} |`);
}

// 3b. d-status 第 2 行（art 1-8：「富果」或 .ds.mock ＋「· 行情程式 正常／未開啟…／⚠ 行情程式停止」＋ holidays 未匯入時「休市日資料未匯入」）
const dsMock = 6 + 6 + 4 + tw('模擬行情', 12) + 6; // .ds：padding 0 6、圓點 6、gap 4（style.css 389–390 行）
const L2 = {
  'fugle · worker': tw('富果', 12) + 6 + tw('· 行情程式 正常', 12),
  'fugle · inline': tw('富果', 12) + 6 + tw('· 未開啟行情程式：分頁在背景時不會更新', 12),
  'mock · inline': dsMock + 6 + tw('· 未開啟行情程式：分頁在背景時不會更新', 12),
};
const hol = 8 + tw('休市日資料未匯入', 12);
let dsDef = 4, dsDefH = 3; for (const L of blocks) for (const it of L.desktop) if (it.id === 'd-status') { dsDef = it.w; dsDefH = it.h; }
console.log(`\n| d-status 第 2 行 | 寬 px | 桌機最小 ${s(ART['d-status'].desktop)} | 桌機預設 ${dsDef}×${dsDefH} | 手機最小 ${s(ART['d-status'].mobile)}（不做，只留紀錄） |`);
console.log('|---|---:|---|---|---|');
const dsW = { dmin: cw('d-status', 'desktop', ART['d-status'].desktop.w), ddef: cw('d-status', 'desktop', dsDef), mmin: cw('d-status', 'mobile', ART['d-status'].mobile.w) };
const dsH = { dmin: ch('d-status', ART['d-status'].desktop.h), ddef: ch('d-status', dsDefH), mmin: ch('d-status', ART['d-status'].mobile.h) };
for (const [k, w0] of Object.entries(L2)) for (const extra of [0, hol]) {
  const w = w0 + extra;
  const cell = (key) => { const lines = 2 + Math.ceil(w / dsW[key]); const need = lines * 20 + (lines - 1) * 4; const ok = need <= dsH[key]; if (!ok && key !== 'mmin') errors++; /* v5：手機不做，不算錯 */ return `${lines} 行 ${need}／${dsH[key]} ${ok ? '✓' : '✗'}`; };
  console.log(`| ${k}${extra ? ' ＋休市日未匯入' : ''} | ${Math.round(w)} | ${cell('dmin')} | ${cell('ddef')} | ${cell('mmin')} |`);
}

// 3c. h-status（字串照 art 0.4／tech 2.8；art 0.4：engine = inline 的句子不限時段都會出現在 h-status）
const TAG = (t) => box(tw(t, 12) + 12);
const S = {
  reps: txt('只含追蹤的 5 個板塊、每板塊 10 檔上市代表股（依前一交易日成交值挑選）') /* tech v4 2.8，數字最寬的組合 */, otc: txt('不含上櫃：上櫃的免費盤後資料來源尚未確認'),
  round: txt('實測約 86 秒一輪'), stale: txt('延遲 3 檔'), size: txt('面積：前一交易日成交值（12/11），取平方根'),
  inline: txt('未開啟行情程式：分頁在背景時不會更新'), info: box(20),
};
const states = (dev) => ({
  '盤中＋inline': [TAG('盤中'), box(tw('最新報價 10:32:03', 12)), S.reps, S.round, S.stale, ...(dev === 'desktop' ? [S.size] : []), S.otc, S.inline, S.info],
  '收盤後＋inline': [TAG('收盤'), box(tw('最後報價 13:29:58', 12)), txt('13:30 後顯示的是收盤前最後一輪報價，不是正式收盤價'), S.reps, S.round, ...(dev === 'desktop' ? [S.size] : []), S.otc, S.inline, S.info],
  '休市／盤後＋inline': [TAG('休市'), txt('休市（中華民國開國紀念日），下個交易日 01/04'), txt('盤後：證交所收盤資料（12/11），只有上市'), S.otc, txt('每板塊依成交值前 30 檔'), ...(dev === 'desktop' ? [txt('面積：當日成交值（12/11），取平方根')] : []), S.inline, S.info],
});
console.log('\n| h-status | 內容 px | 盤中＋inline | 收盤後＋inline | 休市／盤後＋inline | 結果 |');
console.log('|---|---|---|---|---|---|');
for (const dev of ['desktop', 'mobile']) {
  const a = ART['h-status'][dev], W = cw('h-status', dev, a.w), H = ch('h-status', a.h);
  const r = Object.values(states(dev)).map((x) => rows(x, W, 12));
  const need = r.map((n) => n * 18 + (n - 1) * 4), ok = need.every((v) => v <= H); if (!ok && dev === 'desktop') errors++; /* v5：手機不做，不算錯 */
  console.log(`| ${dev === 'desktop' ? '桌機' : '手機（不做）'} ${s(a)} | ${Math.floor(W)}×${H} | ${r[0]} 行 ${need[0]} | ${r[1]} 行 ${need[1]} | ${r[2]} 行 ${need[2]} | ${ok ? '✓' : '✗'} |`);
}

// ---- 4. h-map 手機盤後「前 10 檔＋其他」：每板塊 11 塊、等面積（tech 2.4.4：others 照一般方塊規則 → 等面積時 w＝1）
function squarify(items, x, y, w, h) {
  const out = []; const total = items.reduce((a, i) => a + i.v, 0); const k = (w * h) / total;
  let rest = items.map((i) => ({ ...i, a: i.v * k }));
  const worst = (row, side) => { const t = row.reduce((a, r) => a + r.a, 0); const mx = Math.max(...row.map((r) => r.a)), mn = Math.min(...row.map((r) => r.a)); return Math.max((side * side * mx) / (t * t), (t * t) / (side * side * mn)); };
  while (rest.length) {
    const side = Math.min(w, h); let row = [rest[0]], i = 1;
    while (i < rest.length && worst(row.concat(rest[i]), side) <= worst(row, side)) { row.push(rest[i]); i++; }
    rest = rest.slice(i); const t = row.reduce((a, r) => a + r.a, 0);
    if (w >= h) { const cww = t / h; let cy = y; for (const r of row) { const rh = r.a / cww; out.push({ ...r, x, y: cy, w: cww, h: rh }); cy += rh; } x += cww; w -= cww; }
    else { const chh = t / w; let cx = x; for (const r of row) { const rw = r.a / chh; out.push({ ...r, x: cx, y, w: rw, h: chh }); cx += rw; } y += chh; h -= chh; }
  }
  return out;
}
console.log('\n## 4. h-map 手機等面積：每板塊 10 塊（盤中）與 11 塊（盤後前 10 檔＋其他）——v5 手機不做（Josh 12-13），只留紀錄、不算錯\n');
console.log('| 尺寸 | 每板塊方塊 | 內容 px | 最小方塊 | < 40×40 |');
console.log('|---|---:|---|---|---:|');
for (const per of [10, 11]) {
  const a = ART['h-map'].mobile; const W = a.w * COL.mobile + (a.w - 1) * 8 - 2 - 10, H = a.h * 34 + (a.h - 1) * 8 - 2 - 31 - 10;
  const secs = Array.from({ length: 5 }, () => ({ v: per, tiles: Array.from({ length: per }, () => ({ v: 1 })) }));
  const t = []; for (const r of squarify(secs, 0, 0, W, H)) for (const q of squarify(r.tiles, r.x + 1, r.y + 21, r.w - 2, r.h - 22)) t.push({ w: Math.round(q.w) - 1, h: Math.round(q.h) - 1 });
  const minT = t.reduce((m, x) => (x.w * x.h < m.w * m.h ? x : m)); const small = t.filter((x) => x.w < 40 || x.h < 40).length;
  console.log(`| 手機最小 ${s(a)} | ${per} | ${Math.floor(W)}×${H} | ${minT.w}×${minT.h} | ${small} |`);
}

// ---- 5. v5：Josh 的桌機版面（final-layout.json）對 max(art 7.3, tech 3.5) 桌機，以及 7 個板塊的 px 重算
const finalPath = process.argv[4] || path.join(__dirname, '..', 'final-layout.json');
const FINAL = JSON.parse(fs.readFileSync(finalPath, 'utf8'));
console.log('\n## 5. Josh 桌機版面（final-layout.json）對最小尺寸（只算桌機；N1＝h-search）\n');
console.log('| 頁 | id | Josh w×h | art 7.3 桌機 | tech 3.5 桌機 | 結果 |');
console.log('|---|---|---|---|---|---|');
for (const page of ['dashboard', 'heatmap']) for (const it of FINAL[page].desktop) {
  const id = it.id === 'N1' ? 'h-search' : it.id;
  const a = ART[id] ? ART[id].desktop : null, t = TECH[id] ? TECH[id].desktop : null;
  const mw = Math.max(a ? a.w : 0, t ? t.w : 0), mh = Math.max(a ? a.h : 0, t ? t.h : 0);
  const ok = !!(a || t) && it.w >= mw && it.h >= mh; if (!ok) errors++;
  console.log(`| ${page === 'dashboard' ? '儀表板' : '熱力圖'} | ${id}${it.id === 'N1' ? '（N1）' : ''} | ${it.w}×${it.h} | ${a ? s(a) : '未定'} | ${t ? s(t) : '—'} | ${ok ? '✓' : '✗'} |`);
}
// 5b. 7 個板塊（Josh 12-13 上限）：h-sectors 每列 36；art v5 2-4：篩選到未追蹤板塊時置頂多 1 列＋分隔 9＋註腳 20
const hsNeed = 8 * 36 + 9 + 20;
const hsJ = FINAL.heatmap.desktop.find((x) => x.id === 'h-sectors');
const hsH = (h) => h * 34 + (h - 1) * 8 - 2 - 31 - 16;
let hsMin = 1; while (hsH(hsMin) < hsNeed) hsMin++;
const hsOk = hsH(hsJ.h) >= hsNeed; if (!hsOk) errors++;
console.log(`\n- h-sectors 7 個板塊＋未追蹤篩選列（art v5 2-4）：需要高 8×36＋9＋20 ＝ ${hsNeed}；Josh ${hsJ.w}×${hsJ.h} 內容高 ${hsH(hsJ.h)} ${hsOk ? '✓' : '✗'}；最少要 h${hsMin}（${hsH(hsMin)}），art 7.3 目前 h${ART['h-sectors'].desktop.h}（${hsH(ART['h-sectors'].desktop.h)}）${hsH(ART['h-sectors'].desktop.h) >= hsNeed ? ' ✓' : ' ✗ → 交美術 v5（不算本腳本錯誤，Josh 版面不受影響）'}`);
// 5c. h-search 兩行：第 1 行 輸入框（最少 240）＋確認＋「篩選：{最長產業名}」標籤＋清除；第 2 行 提示（tech 2.8 v5 最長的一句）
const hsRow1 = 240 + 8 + (tw('確認', 13) + 28) + 12 + (tw('篩選：電腦及週邊設備業', 13) + 12) + 8 + (tw('清除', 13) + 28);
const HINTS = ['盤中只有前一交易日（12/11）收盤資料；未追蹤的板塊不會盤中更新', '盤中只有前一交易日（12/11）收盤資料；已追蹤 7 個板塊（上限）', '收盤後還沒匯入今天的資料，目前是前一交易日（12/11）收盤']; // tech 2.8 v5
const hintMax = Math.max(...HINTS.map((x) => tw(x, 12)));
const hint = hintMax + 8 + tw('改追蹤板塊 ›', 12); // 提示＋8＋連結（art 2-7）
const shW = (w) => w * COL.desktop + (w - 1) * 8 - 2 - 12, shH = (h) => h * 34 + (h - 1) * 8 - 2 - 6; // 先當無標題列（art 未定）
const sj = FINAL.heatmap.desktop.find((x) => x.id === 'N1' || x.id === 'h-search');
const shNeedH = (w) => 36 + 4 + Math.ceil(hint / shW(w)) * 16;
const shOk = hsRow1 <= shW(sj.w) && shNeedH(sj.w) <= shH(sj.h); if (!shOk) errors++;
let shMin = null; for (let w = 1; w <= 12 && !shMin; w++) for (let h = 1; h <= 4 && !shMin; h++) if (hsRow1 <= shW(w) && shNeedH(w) <= shH(h)) shMin = `${w}×${h}`;
const hintOk = hintMax <= 36 * 12; if (!hintOk) errors++;
console.log(`- h-search（無標題列，art 2-7）：第 1 行技術估 ${Math.ceil(hsRow1)}px（art 實算最寬 600）；未追蹤提示句最寬 ${Math.ceil(hintMax)}px（art 預留 36 個中文字＝432px ${hintOk ? '✓' : '✗'}），加連結 ${Math.ceil(hint)}px；Josh ${sj.w}×${sj.h} 內容 ${Math.floor(shW(sj.w))}×${shH(sj.h)}，需要高 ${shNeedH(sj.w)} ${shOk ? '✓' : '✗'}；照這個估法最小約 ${shMin}（art 7.3 定 6×2）`);
console.log('- h-map 7 個板塊 × 7 檔：見 `node tools/treemap-sim-tech.js`（Josh 9×17 示意值 ✓；art v4 的 6×10 ✗、art v5 的 6×11 ✓）。');

console.log(errors ? `\n✗ ${errors} 項錯誤（見上面標 ✗ 的列）` : '\n✓ 沒有錯誤');
process.exit(errors ? 1 : 0);
