#!/usr/bin/env node
/* 元素最小尺寸 px 實算（美術總監 2026-12-13，art-spec v5 第 7.3 節的依據）
   v5（Josh 12-13：只做桌機、熱力圖最多 7 個板塊、N1 規格化為 h-search）：只算桌機（手機欄標「不做」，不再判定）；
   h-map 改用 7 個板塊 × 每板塊 7 檔（tech v4 per_sector）模擬，另加「篩選一個板塊」；h-sectors 改 7 列＋篩選到未追蹤板塊時置頂 1 列；
   h-toolbar 板塊晶片改 7 顆；新增 h-search（H7 板塊搜尋）。
   v4（Josh 12-13 要 D7 等距展開、最多 7 個板塊）：d-sectors 改成「每個板塊一欄、欄內方塊由上到下」，1～7 個板塊都算（tech v4 per_sector）；
   h-status 的 reps_only 字串照 tech v4 2.8 改成帶板塊數的版本。
   v3（r2 審查 T2-A1～T2-A4）：h-toolbar 桌機改用 style.css 實際控制寬與 API 的板塊全名（含「業」）、晶片以一顆為單位換行；
   d-status 改算第 2 行最寬組合（最多折 2 行，再長截斷）；d-positions／d-orders 桌機列高改 36、「需要」寫實際看得到的列數；
   h-map 加盤後「前 9 檔＋其他」（每板塊 10 塊）與 v2「前 10 檔＋其他」（11 塊）的手機模擬。
   用法：node min-size.js [art-spec.md 路徑] [--md]
   讀 art-spec.md 7.3 表（桌機 mw×mh、手機 mw×mh），把每個元素「規格規定一定要看得到的內容」換算成 px，
   檢查在最小尺寸下放得下；並模擬 h-map 在最小與預設尺寸下的方塊大小（PM 裁決 4：桌機 √成交值、手機等面積）。
   任何一項放不下就以結束碼 1 離開。不需要任何套件。

   px 換算（依 StockT 935b880 style.css；有出入時改下面常數重跑）：
   - 格線：列高 34、間距 8；桌機以 1280 寬視窗（扣捲軸 15、.grid 左右 margin 8）＝ 1249 px 12 欄；手機 360 寬 ＝ 344 px 4 欄。
   - .mod 邊框 1px（上下左右共 2）；標題列 .mod-head 高 30＋底線 1 ＝ 31（無標題列元素不扣）。
   - 新頁元素內容內距：有標題列 8px 10px；無標題列（h-toolbar、h-status、h-legend）3px 6px；h-map 5px（留焦點環空間，T-A20）。
   - 字高：12px 一行 16、13px 一行 18、KPI 24/700 一行 29、18/600 一行 22。
   - 控制高：桌機晶片 28、按鈕／輸入框 36；手機（style.css 387 行）晶片、按鈕、輸入框 ≥ 40。
   - 列高：桌機表格列 28（d-positions 未實現固定兩行、d-orders 窄版時間移到股票欄下：兩者 36）、表頭 24；手機可點的列 40（觸控）；板塊列桌機 36。
   - h-toolbar 桌機控制寬（style.css）：晶片＝字寬 13px＋22（358 行）；分段＝兩段字寬＋40＋3（158 行）；select＝最長選項字寬＋38（padding 8×2、邊框 2、原生箭頭約 20，129–133 行）。
   - 文字寬（估）：中文 1em；數字與符號 tabular 0.6em；12px 粗體 4 碼代號 0.62em。 */
'use strict';
const fs = require('fs');
const path = require('path');
const args = process.argv.slice(2);
const MD = args.includes('--md');
const spec = fs.readFileSync(args.find((a) => !a.startsWith('--')) || path.join(__dirname, '..', 'art-spec.md'), 'utf8');

// ---- 讀 7.3 表：| 頁 | 編號 | id | 名稱 | 桌機 mw | 桌機 mh | 無標題列 | 手機 mw | 手機 mh | ...
const MIN = {};
// v5：手機欄可以是「—」（h-search 沒有手機尺寸；手機版不做，Josh 12-13）
for (const m of spec.matchAll(/^\| (儀表板|熱力圖) \| (\d+) \| ([dh]-[\w]+) \| ([^|]+) \| (\d+) \| (\d+) \|([^|]*)\| (\d+|—) \| (\d+|—) \|/gm)) {
  MIN[m[3]] = { name: m[4].trim(), d: { w: +m[5], h: +m[6] }, m: m[8] === '—' ? null : { w: +m[8], h: +m[9] }, nohead: /✓/.test(m[7]) };
}
if (Object.keys(MIN).length !== 16) { console.error('7.3 表讀到 ' + Object.keys(MIN).length + ' 個元素（應為 16）'); process.exit(2); }
const DEVS = ['d']; // v5：只做桌機（Josh 12-13）；手機欄保留在 7.3 但不判定

const COL = { d: (1249 - 11 * 8) / 12, m: (344 - 3 * 8) / 4 };
const Wpx = (w, dev) => w * COL[dev] + (w - 1) * 8;
const Hpx = (h) => h * 34 + (h - 1) * 8;
function box(id, dev, w, h) { // 內容區 px
  const nohead = MIN[id].nohead;
  const pad = id === 'h-map' ? [5, 5] : nohead ? [3, 6] : [8, 10]; // h-search 無標題列，內距 3px 6px
  return { w: Wpx(w, dev) - 2 - 2 * pad[1], h: Hpx(h) - 2 - (nohead ? 0 : 31) - 2 * pad[0] };
}
// 依序排版，回傳行數。項目 {w, brk}：brk＝可在字間斷行的文字（中文可任意斷），否則整塊換到下一行。
function rows(items, width, gap) {
  let n = 1, x = 0;
  for (const raw of items) {
    const it = typeof raw === 'number' ? { w: raw, brk: false } : raw;
    const need = (x ? gap : 0) + it.w;
    if (x + need <= width) { x += need; continue; }
    if (!it.brk) { if (it.w > width) return Infinity; n++; x = it.w; continue; }
    let left = it.w - Math.max(0, width - x - (x ? gap : 0)); // 先填滿本行剩下的
    while (left > 0) { n++; x = Math.min(left, width); left -= width; }
  }
  return n;
}
// 字串寬：中文與全形 1em，其餘 0.6em
const tw = (str, px) => [...str].reduce((a, ch) => a + (/[\u3000-\u9fff\uff00-\uffef]/.test(ch) ? px : px * 0.6), 0);
const T = (str, px = 12) => ({ w: tw(str, px), brk: true });
const TAG = (str) => ({ w: tw(str, 12) + 12, brk: false }); // .st 標籤
const zh = (n, px) => n * px; // n 個中文字
const nm = (n, px) => n * px * 0.6; // n 個數字／符號

// ---- 每個元素「最小尺寸下一定要看得到的內容」：回傳 {needW, needH, how}
const C = {
  line12: 16, line13: 18, kpi24: 29, kpi18: 22, lab: 15,
  chip: { d: 28, m: 40 }, input: { d: 36, m: 40 }, row: { d: 28, m: 40 }, th: 24, secRow: { d: 36, m: 40 },
};
const REQ = {
  'd-summary': (dev, bw) => {
    // 窄版（內容 < 620）。桌機：第一列 總資產｜總損益（報酬率同一行）；手機：報酬率移到總損益下一行。
    const big = nm(10, 24); // 「10,000,000」24/700
    const pnl = nm(8, 18) + zh(2, 18) + nm(7, 18); // 「−123,456（−12.35%）」
    const row1W = dev === 'd' ? big + 16 + pnl : big + 16 + nm(8, 18);
    const row1H = dev === 'd' ? C.lab + C.kpi24 : C.lab + C.kpi18 + C.line12 + 0; // 手機右欄：標籤＋數字＋報酬率
    const gridCol = zh(5, 12) + 8 + nm(8, 13); // dt「累計已實現」＋ dd「−123,456」
    const footer = dev === 'd' ? 1 : 2; // 註腳一行（手機會換成兩行）
    const needH = Math.max(row1H, C.lab + C.kpi24) + 4 + C.line13 /*今日損益*/ + 8 + (4 * 20 + 3 * 4) /*2 欄×4 列*/ + 8 + footer * C.line12;
    return { needW: Math.max(row1W, 2 * gridCol + 12), needH, how: `第一列 ${Math.round(row1W)}px；2 欄明細每欄需 ${Math.round(gridCol)}；高＝概覽列＋今日損益＋4 列明細＋${footer} 行註腳` };
  },
  'd-equity': (dev) => {
    const chips = dev === 'm' ? C.chip.m + 6 : 0; // 手機區間晶片移到內容第一列（標題列只有 30 高）
    const chart = dev === 'm' ? 110 : 150;
    return { needW: dev === 'm' ? 4 * 46 + 3 * 6 : 56 + 200, needH: chips + C.line12 + 4 + chart + 14, how: `${chips ? '晶片列 46＋' : ''}區間文字 16＋圖 ${chart}＋X 軸 14` };
  },
  'd-alloc': (dev) => {
    const chips = dev === 'm' ? C.chip.m + 6 : 0;
    return { needW: 10 + 6 + nm(4, 13) + zh(3, 13) + 8 + nm(6, 13) + 8, needH: chips + 16 + 8 + 6 * 24 + C.line12, how: `${chips ? '晶片列 46＋' : ''}橫條 16＋8＋圖例 6 列×24＋未計入註腳 16` };
  },
  'd-positions': (dev) => {
    const r = dev === 'm' ? C.row.m : 36; // 桌機：未實現固定兩行（+1,234／+2.35%），列高 36（T2-A4）
    const cols = dev === 'm' ? [120, 64, 72] : [120, 56, 64, 72]; // 手機（內容 < 360）再藏現價
    return { needW: cols.reduce((a, b) => a + b, 0) + cols.length * 12, needH: C.th + 2 * r + (dev === 'm' ? C.row.m : 24), how: `表頭＋看得到 2 列×${r}＋「共 n 檔」列` };
  },
  'd-orders': (dev) => {
    const tabs = dev === 'm' ? C.chip.m + 6 : 0;
    const cols = dev === 'm' ? [110, 30, 56, 40] : [100, 30, 90, 60, 44]; // 手機：價量併到股票欄第二行
    const r = dev === 'm' ? C.row.m : 36; // 桌機最小 4 欄是窄版（< 480）：時間移到股票欄下，列高 36（T2-A4）
    return { needW: cols.reduce((a, b) => a + b, 0) + cols.length * 12, needH: tabs + C.th + r + (dev === 'm' ? C.row.m : 24), how: `${tabs ? '分頁列 46＋' : ''}表頭＋看得到 1 列×${r}＋「還有 n 筆」列` };
  },
  'd-watch': (dev, bw) => {
    const cols = bw < 300 ? [56, 64, 64] : [120, 64, 64]; // 內容 < 300 藏名稱
    return { needW: cols.reduce((a, b) => a + b, 0) + cols.length * 12, needH: C.th + 3 * C.row[dev], how: `表頭＋3 列×${C.row[dev]}` };
  },
  'd-sectors': (dev, bw) => {
    // v4（Josh 12-13：D7 等距展開、最多 7 個板塊）：每個板塊一欄，欄寬一樣、欄距 8；欄寬 < 72 放不下就換列（列距 8），欄寬仍一樣。
    // 欄＝欄頭 40（板塊名 13px＋平均 12px）＋2＋per_sector 個方塊（間距 2），per_sector＝min(10, ⌊50÷板塊數⌋)（tech v4：1～5 個 10、6 個 8、7 個 7）。
    // 方塊要 ≥ 40×24（4.3 放得下 12px 代號的最低一級）；欄寬 72＝欄頭「▲ +9.99%」約 63＋左右內距 8（也 ≥ 方塊寬 40）。
    // 1～7 個板塊都算，取最高的那個；桌機規定 7 個板塊排成一列（needW＝7 欄），手機規定一列 4 欄（7 個＝4＋3 兩列）。
    const minCol = 72, per = (n) => Math.min(10, Math.floor(50 / n)), colH = (m) => 40 + 2 + m * 24 + (m - 1) * 2;
    let worst = null;
    for (let n = 1; n <= 7; n++) {
      const cols = Math.max(1, Math.min(n, Math.floor((bw + 8) / (minCol + 8)))), bands = Math.ceil(n / cols);
      const h = bands * colH(per(n)) + (bands - 1) * 8;
      if (!worst || h > worst.h) worst = { n, cols, bands, h, ns: [n] }; else if (h === worst.h) worst.ns.push(n);
    }
    const nsT = worst.ns.length > 1 ? `${worst.ns[0]}～${worst.ns[worst.ns.length - 1]}` : `${worst.n}`;
    const wantCols = dev === 'd' ? 7 : 4;
    return { needW: wantCols * minCol + (wantCols - 1) * 8, needH: worst.h, how: `1～7 個板塊最高的是 ${nsT} 個（${worst.n} 個時 ${worst.cols} 欄×${worst.bands} 列），每欄 欄頭 40＋${per(worst.n)} 個方塊×24（≥ 40×24 放得下代號）；${dev === 'd' ? '7 個板塊排一列' : '一列 4 欄'}，欄寬 ≥ 72` };
  },
  'd-status': (dev, bw) => {
    const l3 = nm(9, 12) + zh(4, 12) + 8 + (bw < 300 ? 0 : 60 + 8) + zh(6, 12) + nm(2, 12); // 本分鐘 41／55 次＋條＋實測約 98 秒一輪
    // 第 2 行最寬組合（T2-A2）：.ds.mock「模擬行情」（padding 6＋圓點 6＋gap 4＋字＋6）＋6＋「· 未開啟行情程式：…」＋8＋「休市日資料未匯入」
    const l2 = (6 + 6 + 4 + tw('模擬行情', 12) + 6) + 6 + tw('· 未開啟行情程式：分頁在背景時不會更新', 12) + 8 + tw('休市日資料未匯入', 12);
    const l2n = Math.min(2, Math.ceil(l2 / bw)); // 最多折 2 行，再長用 … 截斷（title 放全文）
    const n = 2 + l2n;
    return { needW: l3, needH: n * 20 + (n - 1) * 4, how: `第 1 行不換行（截斷）；第 2 行最寬 ${Math.round(l2)}px（模擬行情＋未開啟行情程式＋休市日未匯入）折 ${l2n} 行（最多 2 行）；第 3 行 ${Math.round(l3)}px（內容 < 300 藏額度條）；共 ${n} 行×20＋行距 4` };
  },
  'd-shortcut': (dev) => ({ needW: 160 + 6 + 56, needH: C.input[dev] + (dev === 'm' ? 6 : 4) + C.chip[dev], how: `輸入框 ${C.input[dev]}＋晶片一列 ${C.chip[dev]}（晶片不換行，放不下的藏起來）` }),
  'h-toolbar': (dev, bw) => {
    // 控制寬照 style.css（檔頭說明）；手機：第一列 時段＋面積＋檢視，第二列 板塊晶片與盤後選單橫向捲動（只有手機捲動）
    const seg = (a, b) => tw(a, 13) + tw(b, 13) + 40 + 3, sel = (longest) => tw(longest, 13) + 38, chip = (n) => tw(n, 13) + 22;
    // 手機面積 select：選項用短字「√成交值｜等面積｜市值（第二階段）」，select 用 flex:1 1 0、min-width:0 撐滿第一列剩下的寬，
    // 關閉時只顯示選中的項（市值 disabled 不會被選中），所以需要寬＝最長「可選」項＋38（v3 自查：用全名 142 時第一列 348 > 330）
    if (dev === 'm') { const r1 = seg('盤中', '盤後') + 8 + seg('方塊', '列表') + 8 + Math.max(sel('√成交值'), sel('等面積')); return { needW: r1, needH: 2 * C.chip.m + 6, how: `第一列 時段＋檢視＋面積（短字選項，撐滿剩下寬）${Math.round(r1)}px；第二列 板塊晶片與盤後選單橫向捲動` }; }
    // 桌機（T2-A1）：一個 flex-wrap 容器，晶片每一顆都是直接子項（以一顆為單位換行）；不捲動、不藏控制；內容 ≥ 480 才放「改追蹤板塊 ›」
    const cnt = (secs, eod) => {
      const it = [seg('盤中', '盤後'), ...['全部', ...secs, ...(eod ? ['全部上市產業'] : [])].map(chip)];
      if (bw >= 480) it.push(tw('改追蹤板塊 ›', 12));
      it.push(sel('成交值（平方根）'));
      if (eod) it.push(tw('每板塊：', 13) + 4 + sel('前 30 檔'), sel('2026-12-11'));
      it.push(seg('方塊', '列表'));
      return rows(it, bw, 8);
    };
    // v5：熱力圖頁也最多 7 個板塊（Josh 12-13）：預設 5 個＋光電業、電腦及週邊設備業；名稱最長的 7 個
    const DEF = ['半導體業', '電子零組件業', '航運業', '金融保險', '通信網路業', '光電業', '電腦及週邊設備業'], LONG = ['電腦及週邊設備業', '電子零組件業', '生技醫療業', '油電燃氣業', '通信網路業', '其他電子業', '電子通路業'];
    const r = [cnt(DEF, false), cnt(DEF, true), cnt(LONG, false), cnt(LONG, true)], n = Math.max(...r);
    return { needW: 300, needH: n * C.chip.d + (n - 1) * 6, how: `7 個追蹤板塊 盤中 ${r[0]} 列、盤後 ${r[1]} 列；名稱最長的 7 個 盤中 ${r[2]} 列、盤後 ${r[3]} 列（每列 28、列距 6；含「改追蹤板塊 ›」）` };
  },
  'h-status': (dev, bw) => {
    // 字串照 tech-spec v2 2.8（畫面固定文字）；手機把「面積」一句移到 h-legend／ⓘ，其他照排
    const reps = T('只含追蹤的 5 個板塊、每板塊 10 檔上市代表股（依前一交易日成交值挑選）') /* tech v4 2.8 reps_only，數字取最寬的組合 */, otc = T('不含上櫃：上櫃的免費盤後資料來源尚未確認');
    const round = T('實測約 86 秒一輪'), stale = T('延遲 3 檔'), size = T('面積：前一交易日成交值（12/11），取平方根'), info = { w: 20, brk: false };
    const inline = T('未開啟行情程式：分頁在背景時不會更新');
    // v3：三種時段都含「未開啟行情程式」。4.1 的「方塊較小時…」不放 h-status（手機收盤後＋inline 再加這句要 6 行 128 > 110），改成切換當下的 toast＋ⓘ
    const small = [];
    const live = [TAG('盤中'), { w: tw('最新報價 10:32:03', 12), brk: false }, reps, round, stale, ...(dev === 'd' ? [size] : []), otc, inline, ...small, info];
    const closed = [TAG('收盤'), { w: tw('最後報價 13:29:58', 12), brk: false }, T('13:30 後顯示的是收盤前最後一輪報價，不是正式收盤價'), reps, round, ...(dev === 'd' ? [size] : []), otc, inline, ...small, info];
    const eod = [TAG('休市'), T('休市（中華民國開國紀念日），下個交易日 01/04'), T('盤後：證交所收盤資料（12/11），只有上市'), otc, T('每板塊依成交值前 30 檔'), ...(dev === 'd' ? [T('面積：當日成交值（12/11），取平方根')] : []), inline, ...small, info];
    const r = [live, closed, eod].map((x) => rows(x, bw, 12));
    const n = Math.max(...r);
    return { needW: 300, needH: n * 18 + (n - 1) * 4, how: `一行 18、行距 4；都含「未開啟行情程式」：盤中 ${r[0]} 行、收盤後 ${r[1]} 行、休市／盤後 ${r[2]} 行` };
  },
  'h-legend': (dev) => {
    if (dev === 'm') { const r2 = 6 * 40 + 8 + 2 * 40; return { needW: Math.max(7 * 40, r2), needH: 2 * 20 + 4, how: `兩行：跌停～平盤 7 格×40；漲側 6 格＋8＋沒資料、延遲 2 格 ＝ ${r2}` }; }
    return { needW: 15 * 44 + 8, needH: 20, how: '一行 15 格×44＋8（色票高 20）' };
  },
  // v5：7 個追蹤板塊各一列；h-search 篩選到「未追蹤」板塊時，那個板塊置頂多 1 列＋分隔線 1px（上下各 4）；最下一行 12px「代表股等權平均…」
  'h-sectors': (dev, bw) => ({ needW: bw < 300 ? 60 + 70 + 12 : 60 + 70 + 130 + 12, needH: 8 * C.secRow[dev] + 9 + 4 + C.line12, how: `7 板塊＋篩選中的未追蹤板塊置頂 1 列 ＝ 8 列×${C.secRow[dev]}＋分隔 9＋註腳 20（內容 < 300 藏成交值）` }),
  'h-search': (dev, bw) => {
    // v5 新元素（H7，Josh 12-13 的 N1）：無標題列，內距 3px 6px。兩列：
    // 第 1 列（高 36）：標籤「板塊搜尋」13/600＋8＋輸入框（flex:1，最小 170；placeholder「產業名稱或代碼」）＋8＋確認 .btn.pri＋12＋篩選中晶片＋6＋清除 .btn
    //   晶片最寬組合：「篩選中」12px＋6＋代碼 2 碼 13px＋4＋最長產業名「電腦及週邊設備業」13px＋6＋徽章「未追蹤」（12px＋左右 4＋框 2）＋左右內距 10×2＋框 2
    // 第 2 列（一行 12px，行高 18）：狀態句，放不下用 … 截斷（title 全文）。最寬：盤中選到未追蹤板塊時 tech 的提示句（預留 36 個中文字；tech v5 2.8 實際最長 32 字）＋8＋連結（「加入追蹤 ›」或「改追蹤板塊 ›」取較寬）
    const btn = (t) => tw(t, 13) + 24 + 2;
    const chip = tw('篩選中', 12) + 6 + nm(2, 13) + 4 + tw('電腦及週邊設備業', 13) + 6 + (tw('未追蹤', 12) + 8 + 2) + 20 + 2;
    const r1 = tw('板塊搜尋', 13) + 8 + 170 + 8 + btn('確認') + 12 + chip + 6 + btn('清除');
    const r2 = zh(36, 12) + 8 + Math.max(tw('加入追蹤 ›', 12), tw('改追蹤板塊 ›', 12));
    return { needW: Math.max(r1, r2), needH: 36 + 6 + 18, how: `第 1 列 標籤＋輸入框（最小 170）＋確認＋篩選中晶片（最長產業名＋未追蹤徽章）＋清除 ${Math.round(r1)}px；第 2 列 狀態句一行（tech 提示預留 36 字＋改追蹤板塊 ›）${Math.round(r2)}px；高 36＋6＋18` };
  },
  'h-detail': (dev) => ({ needW: 220, needH: 24 + 6 + C.kpi24 + C.line13 + 6 + 2 * 18 + 6 + (dev === 'm' ? 40 : 36), how: '代號列＋現價＋漲跌＋至少 2 列明細＋按鈕（其餘明細在模組內捲動，按鈕固定在底）' }),
  'h-map': null, // 另外模擬
};

// ---- h-map 方塊模擬（示意成交值，非實際資料；與 treemap-sim-tech.js 同一組數字）
const SECTORS5 = { 半導體: [350, 60, 45, 30, 25, 20, 15, 12, 10, 8], 電子零組件: [40, 30, 25, 20, 15, 12, 10, 8, 6, 5], 航運: [35, 25, 20, 10, 6, 4, 3, 2, 1.5, 1], 金融保險: [20, 18, 15, 12, 10, 9, 8, 7, 6, 5], 通信網路: [15, 10, 8, 6, 5, 4, 3, 2.5, 2, 1.5] };
// v5：7 個板塊（tech v4 2.4.4 同一組示意值：電腦及週邊、光電），每板塊 per_sector＝7 檔（取成交值前 7）
const SECTORS7 = { ...SECTORS5, 電腦及週邊: [60, 30, 20, 15, 10, 8, 6, 5, 4, 3], 光電: [20, 15, 10, 8, 6, 5, 4, 3, 2, 1.5] };
let SECTORS = SECTORS7;
const PER7 = 7;
// 篩選一個板塊時（h-search）：盤後未追蹤產業 前 30 檔＋其他 的示意成交值（幾何遞減，龍頭最大）
const ONE30 = Array.from({ length: 30 }, (_, i) => +(80 * 0.86 ** i).toFixed(2));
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
function treemap(W, H, rule, per, secsIn) { // per：等面積時每板塊方塊數（盤後 top＋其他；others 照一般方塊規則，等面積 w＝1） // PM 裁決 4＋tech-spec v2 2.4.4：w＝√成交值（手機 1），個股 max(w, 0.15×板塊平均 w)；每板塊下限 min(12%, 50% ÷ 板塊數)；區頭 20、板塊縫 2、方塊縫 1
  const SS = secsIn || SECTORS, n = Object.keys(SS).length, floor = Math.min(0.12, 0.5 / n);
  const secs = Object.entries(SS).map(([name, vals0]) => { const vals = per ? Array.from({ length: per }, (_, i) => vals0[i] || 1) : vals0; let tiles = vals.map((v) => ({ v: rule === 'sqrt' ? Math.sqrt(v) : 1 })); const avg = tiles.reduce((a, t) => a + t.v, 0) / tiles.length; tiles = tiles.map((t) => ({ v: Math.max(t.v, 0.15 * avg) })).sort((a, b) => b.v - a.v); return { name, tiles, v: tiles.reduce((a, t) => a + t.v, 0) }; });
  const tot = secs.reduce((a, s) => a + s.v, 0); secs.forEach((s) => { s.v = Math.max(s.v, floor * tot); });
  secs.sort((a, b) => b.v - a.v);
  const out = [];
  for (const r of squarify(secs, 0, 0, W, H)) for (const t of squarify(r.tiles, r.x + 1, r.y + 21, r.w - 2, r.h - 22)) out.push({ w: Math.round(t.w) - 1, h: Math.round(t.h) - 1 });
  return out;
}
// 4.3 文字門檻（v2）：回傳等級 0（不放字）～5
const LV = [[200, 110], [120, 64], [96, 54], [56, 40], [40, 24]];
const level = (t) => { for (let i = 0; i < LV.length; i++) if (t.w >= LV[i][0] && t.h >= LV[i][1]) return 5 - i; return 0; };

// ---- 執行（v5：只算桌機；手機版不做，Josh 12-13）
let bad = 0;
const lines = [];
lines.push('| id | 裝置 | 最小 | 內容區 px | 需要 px（寬×高） | 怎麼算 | 結果 |');
lines.push('|---|---|---|---|---|---|---|');
const mapStat = (t) => ({ small: t.filter((x) => x.w < 28 || x.h < 20).length, touch: t.filter((x) => x.w < 40 || x.h < 40).length, minT: t.reduce((m, x) => (x.w * x.h < m.w * m.h ? x : m)) });
for (const id of Object.keys(MIN)) for (const dev of DEVS) {
  const s = MIN[id][dev];
  const b = box(id, dev, s.w, s.h);
  let need, how;
  if (id === 'h-map') {
    // 桌機 √成交值、7 個板塊 × 7 檔（49 塊）；判定：沒有方塊 < 28×20（tech 技術下限）
    const t = treemap(b.w, b.h, 'sqrt', PER7), k = mapStat(t);
    need = { needW: 0, needH: 0, ok: k.small === 0 };
    how = `√成交值 7 板塊×7 檔＝49 塊：最小方塊 ${k.minT.w}×${k.minT.h}、< 28×20 ${k.small} 塊`;
  } else { need = REQ[id](dev, b.w); how = need.how; }
  const ok = id === 'h-map' ? need.ok : need.needW <= b.w && need.needH <= b.h;
  if (!ok) bad++;
  lines.push(`| ${id} | 桌機 | ${s.w}×${s.h} | ${Math.floor(b.w)}×${b.h} | ${id === 'h-map' ? '—' : `${Math.ceil(need.needW)}×${Math.ceil(need.needH)}`} | ${how} | ${ok ? '✓' : '✗'} |`);
}
// 再小一格就放不下的證明（只列出，不判定）：高度少 1 列、寬度少 1 欄時
const tight = [], tightW = [];
for (const id of Object.keys(MIN)) for (const dev of DEVS) {
  const s = MIN[id][dev];
  if (id === 'h-map') {
    for (const [w, h, arr] of [[s.w, s.h - 1, tight], [s.w - 1, s.h, tightW]]) { const b = box(id, dev, w, h); if (mapStat(treemap(b.w, b.h, 'sqrt', PER7)).small > 0) arr.push(`${id}桌機 ${w}×${h}`); }
    continue;
  }
  if (s.h > 1) { const b = box(id, dev, s.w, s.h - 1); const n = REQ[id](dev, b.w); if (n.needH > b.h) tight.push(`${id}桌機 ${s.w}×${s.h - 1}`); }
  if (s.w > 1) { const b = box(id, dev, s.w - 1, s.h); const n = REQ[id](dev, b.w); if (n.needW > b.w || n.needH > b.h) tightW.push(`${id}桌機 ${s.w - 1}×${s.h}`); }
}
console.log(lines.join('\n'));
console.log(`\n高度少 1 列就放不下（表示最小高度沒有多給）：${tight.join('、') || '無'}`);
console.log(`\n寬度少 1 欄就放不下：${tightW.join('、') || '無'}`);

// h-map 在幾種尺寸的方塊分布（含文字級別）
console.log('\nh-map 模擬（桌機；示意成交值，7 板塊＝5 個預設＋電腦及週邊、光電；內距 5px、區頭 20）：\n');
console.log('| 尺寸 | 情況 | 規則 | 內容 px | 塊數 | 最小方塊 | < 28×20 | 文字級別 0/1/2/3/4/5 |');
console.log('|---|---|---|---|---:|---|---:|---|');
const ONE_LIVE = { 半導體: SECTORS7.半導體 }, ONE_EOD = { 未追蹤產業: ONE30.concat([ONE30.reduce((a, b) => a + b, 0) * 0.35]) };
const SIMS = [
  ['桌機最小 6×10（v4 值）', 6, 10, '7 板塊 × 7 檔', 'sqrt', PER7], ['桌機最小 6×11（v5）', 6, 11, '7 板塊 × 7 檔', 'sqrt', PER7],
  ['桌機最小 6×11（v5）', 6, 11, '7 板塊 × 7 檔', 'eq', PER7], ['桌機最小 6×11（v5）', 6, 11, '5 板塊 × 10 檔（v4 以前）', 'sqrt', 0, SECTORS5],
  ['Josh 版面 9×17', 9, 17, '7 板塊 × 7 檔', 'sqrt', PER7], ['Josh 版面 9×17', 9, 17, '7 板塊 × 7 檔', 'eq', PER7],
  ['桌機最小 6×11（v5）', 6, 11, '篩選 1 個追蹤板塊（盤中 7 檔）', 'sqrt', PER7, ONE_LIVE],
  ['桌機最小 6×11（v5）', 6, 11, '篩選 1 個產業（盤後前 30 檔＋其他）', 'sqrt', 0, ONE_EOD],
  ['Josh 版面 9×17', 9, 17, '篩選 1 個產業（盤後前 30 檔＋其他）', 'sqrt', 0, ONE_EOD]];
for (const [lab, w, h, what, rule, per, secs] of SIMS) {
  const b = box('h-map', 'd', w, h); const t = treemap(b.w, b.h, rule, per, secs); const c = [0, 0, 0, 0, 0, 0]; t.forEach((x) => c[level(x)]++);
  const k = mapStat(t);
  console.log(`| ${lab} | ${what} | ${rule === 'sqrt' ? '√成交值' : '等面積'} | ${Math.floor(b.w)}×${b.h} | ${t.length} | ${k.minT.w}×${k.minT.h} | ${k.small} | ${c.join('/')} |`);
}
console.log(bad ? `\n✗ ${bad} 項放不下` : `\n✓ ${Object.keys(MIN).length} 個元素桌機最小尺寸都放得下規定內容（手機版不做，不判定）`);
process.exit(bad ? 1 : 0);
