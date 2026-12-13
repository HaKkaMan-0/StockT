#!/usr/bin/env node
/* StockT 熱力圖色階與儀表板顏色組合對比實算（美術總監 2026-12-13，v2 擴充）
   用法：node contrast.js [schemes.css 路徑] [--md]
   v2：依技術總監 contrast-extra-tech.js 指出的不及格組合，改設計後把新組合全部納入（第二張表「其他組合」），
       沒資料／延遲改照 PM 裁決 2（沒資料＝--panel-2 平底＋「—」＋1px --text-3 內框；延遲＝原色＋斜線紋＋時鐘圖示）。
   預設讀 ../../schemes.css（stockt-layout/schemes.css，只讀不改）。不需要任何套件。
   規則：方塊文字 ≥ 4.5:1（WCAG 2.1 相對亮度）；color-mix(in srgb, A p%, B) 在 gamma 編碼的 sRGB 逐通道內插（CSS Color 5 規定）。
   有任何一格不到門檻就以結束碼 1 離開。 */
'use strict';
const fs = require('fs');
const path = require('path');

const args = process.argv.slice(2);
const MD = args.includes('--md');
const cssPath = args.find((a) => !a.startsWith('--')) || path.join(__dirname, '..', '..', 'schemes.css');
const css = fs.readFileSync(cssPath, 'utf8');

// ---------- 解析 schemes.css：10 組（5 方案 × 深淺）----------
function parseBlocks(src) {
  const out = {};
  const re = /([^{}]+)\{([^{}]*)\}/g;
  let m;
  while ((m = re.exec(src))) {
    const sel = m[1].replace(/\/\*[\s\S]*?\*\//g, '').trim();
    const vars = {};
    m[2].replace(/--([\w-]+)\s*:\s*([^;]+)/g, (_, k, v) => { vars[k] = v.trim(); });
    if (!Object.keys(vars).length) continue;
    const first = sel.split(',').pop().trim();
    let scheme = (first.match(/data-scheme=(\w+)/) || [])[1];
    const theme = /data-theme=light/.test(first) ? 'light' : 'dark';
    if (!scheme) scheme = /^:root$/.test(first) && !Object.keys(vars).includes('bg') ? '_base' : 'gold';
    if (scheme === '_base') continue;
    out[`${scheme}/${theme}`] = vars;
  }
  return out;
}
const SETS = parseBlocks(css);
const ORDER = ['gold', 'night', 'sea', 'paper', 'neon'].flatMap((s) => [`${s}/dark`, `${s}/light`]);
for (const k of ORDER) if (!SETS[k]) { console.error('schemes.css 少了 ' + k); process.exit(2); }

// ---------- 色彩工具 ----------
function hex(c) {
  c = c.trim();
  const m = c.match(/^#([0-9a-f]{6})$/i);
  if (!m) throw new Error('不是 #rrggbb：' + c);
  return [0, 2, 4].map((i) => parseInt(m[1].slice(i, i + 2), 16));
}
function resolve(set, v) {
  let guard = 0;
  while (/^var\(/.test(v) && guard++ < 5) v = set[v.match(/var\(--([\w-]+)\)/)[1]];
  return hex(v);
}
const mix = (a, b, p) => a.map((x, i) => Math.round(x * p + b[i] * (1 - p)));
const lin = (c) => { c /= 255; return c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
const L = (rgb) => 0.2126 * lin(rgb[0]) + 0.7152 * lin(rgb[1]) + 0.0722 * lin(rgb[2]);
const CR = (a, b) => { const x = L(a), y = L(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
const toHex = (rgb) => '#' + rgb.map((x) => x.toString(16).padStart(2, '0')).join('');

// ---------- 色階定義（與 art-spec.md 第 3 節同一份）----------
// 底色 = color-mix(in srgb, var(--buy|--sell) P%, var(--panel-2))；漲停／跌停 = 100%（純 --buy／--sell）
// 字色：深色主題一律 --text；淺色主題 1–5 段 --text，漲停／跌停 --panel。
const BINS = [
  { id: 'u1', label: '0~+1', side: 'buy' }, { id: 'u2', label: '+1~+3', side: 'buy' },
  { id: 'u3', label: '+3~+5', side: 'buy' }, { id: 'u4', label: '+5~+7', side: 'buy' },
  { id: 'u5', label: '≥+7', side: 'buy' }, { id: 'ul', label: '漲停', side: 'buy', limit: true },
  { id: 'd1', label: '−1~0', side: 'sell' }, { id: 'd2', label: '−3~−1', side: 'sell' },
  { id: 'd3', label: '−5~−3', side: 'sell' }, { id: 'd4', label: '−7~−5', side: 'sell' },
  { id: 'd5', label: '≤−7', side: 'sell' }, { id: 'dl', label: '跌停', side: 'sell', limit: true },
];
const P = { dark: [24, 40, 56, 72, 86], light: [12, 24, 36, 48, 60] };
function tile(set, theme, b) {
  const base = resolve(set, 'var(--panel-2)');
  const hue = resolve(set, `var(--${b.side})`);
  const step = Number(b.id[1]);
  const p = b.limit ? 100 : P[theme][step - 1];
  const bg = mix(hue, base, p / 100);
  const inkVar = theme === 'light' && b.limit ? '--panel' : '--text';
  return { bg, p, inkVar, ink: resolve(set, `var(${inkVar})`) };
}

// ---------- 計算 ----------
const rows = [];
let fails = 0;
const minOf = { tile: [99, ''], flat: [99, ''], nodata: [99, ''], header: [99, ''], nav: [99, ''], ring: [99, ''], seg: [99, ''] };
const note = (k, v, where) => { if (v < minOf[k][0]) minOf[k] = [v, where]; };
const check = (v, min) => { if (v < min) fails++; return v; };

for (const key of ORDER) {
  const set = SETS[key];
  const theme = key.split('/')[1];
  const r = { key, bins: {} };
  let prev = null;
  for (const b of BINS) {
    const t = tile(set, theme, b);
    const c = check(CR(t.bg, t.ink), 4.5);
    note('tile', c, `${key} ${b.label}`);
    r.bins[b.id] = { ...t, c, hex: toHex(t.bg) };
  }
  // 相鄰段亮度差（給人眼分段用，不是 WCAG 門檻，只列出）
  r.steps = ['u', 'd'].map((s) => {
    const seq = ['1', '2', '3', '4', '5', 'l'].map((n) => r.bins[s + n].bg);
    return seq.slice(1).map((c, i) => CR(c, seq[i]).toFixed(2)).join(' ');
  });
  // 平盤：--panel-2 底、--text-2 字（字帶「0.00%」，不帶箭頭）
  r.flat = check(CR(resolve(set, 'var(--panel-2)'), resolve(set, 'var(--text-2)')), 4.5); note('flat', r.flat, key);
  // 沒資料（v2，PM 裁決 2）：--panel-2 平底、--text-3 字「—」、1px --text-3 內框
  r.nodata = check(CR(resolve(set, 'var(--panel-2)'), resolve(set, 'var(--text-3)')), 4.5); note('nodata', r.nodata, key);
  // 區頭（板塊名＋平均漲跌）：--panel-2 底上 --up / --down / --text 字
  r.header = check(Math.min(...['--up', '--down', '--text', '--text-2'].map((v) => CR(resolve(set, 'var(--panel-2)'), resolve(set, `var(${v})`)))), 4.5); note('header', r.header, key);
  // 頁首導覽：--band 底上 --band-text（選中以外）、--band-text-2（不用在導覽，只列出）；選中分頁 --panel 底 --text 字
  r.nav = check(Math.min(CR(resolve(set, 'var(--band)'), resolve(set, 'var(--band-text)')), CR(resolve(set, 'var(--panel)'), resolve(set, 'var(--text)'))), 4.5); note('nav', r.nav, key);
  r.navSub = CR(resolve(set, 'var(--band)'), resolve(set, 'var(--band-text-2)'));
  // 焦點／選取環（非文字 ≥ 3:1）：2px --accent 外環 + 內 2px --panel 隔線；環要和「內隔線」與「熱力圖底 --panel」都 ≥ 3
  r.ring = check(CR(resolve(set, 'var(--accent)'), resolve(set, 'var(--panel)')), 3); note('ring', r.ring, key);
  // 持股配置色塊（非文字 ≥ 3:1，對 --panel）：--s1…--s4、其他 --text-3（現金片段另算，見其他組合 N5）
  r.seg = Math.min(...['--s1', '--s2', '--s3', '--s4', '--text-3'].map((v) => CR(resolve(set, `var(${v})`), resolve(set, 'var(--panel)'))));
  check(r.seg, 3); note('seg', r.seg, key);
  rows.push(r);
}


// ---------- 其他組合（v2）：contrast-extra-tech.js 指出不及格的，改設計後的新組合 ----------
// 每項：[代號, 說明, 門檻, (set, theme) => 對比]；門檻 0 = 只列出不判定。
const rv = (set, n) => resolve(set, `var(${n})`);
const worstOn = (set, bgVar, inks) => Math.min(...inks.map((v) => CR(rv(set, bgVar), rv(set, v))));
// 延遲斜線紋：條紋色 = --hm-shade 以 60% 疊在方塊底上（CSS：::after 條紋 opacity .6）；--hm-shade 取「和字色相反方向」的顏色，所以條紋只會讓字更清楚。
//   深色主題：--bg（比方塊底更暗，字是淺色）；淺色主題 1–5 段與平盤：--panel（更亮，字是深色）；淺色主題漲停／跌停：--text（更暗，字是 --panel 白）
const STRIPE_A = 0.6;
function staleCases(set, theme) {
  const out = [];
  const base = rv(set, '--panel-2');
  for (const b of BINS) {
    const t = tile(set, theme, b);
    const shade = theme === 'dark' ? rv(set, '--bg') : b.limit ? rv(set, '--text') : rv(set, '--panel');
    out.push({ id: b.id, bg: t.bg, ink: t.ink, stripe: mix(shade, t.bg, STRIPE_A) });
  }
  const shade = theme === 'dark' ? rv(set, '--bg') : rv(set, '--panel');
  out.push({ id: 'flat', bg: base, ink: rv(set, '--text-2'), stripe: mix(shade, base, STRIPE_A) });
  return out;
}
const EXTRA = [
  ['E1', '區頭 hover（底色不變 --panel-2、板塊名加底線）：--text/--text-2/--up/--down', 4.5, (s) => worstOn(s, '--panel-2', ['--text', '--text-2', '--up', '--down'])],
  ['E2', 'h-sectors／d-sectors 選中列與 hover 列（--panel-2 底）：--text/--text-2/--text-3/--up/--down', 4.5, (s) => worstOn(s, '--panel-2', ['--text', '--text-2', '--text-3', '--up', '--down'])],
  ['E3', '.ds.stale／.ds.mock（新頁一律 --panel 底＋1px currentColor 內框）：--warn/--info on --panel', 4.5, (s) => worstOn(s, '--panel', ['--warn', '--info'])],
  ['E4', 'd-equity 數字標籤（放在填色外或 --panel 小底塊上）：--up/--down on --panel', 4.5, (s) => worstOn(s, '--panel', ['--up', '--down'])],
  ['E5', '延遲方塊：字與時鐘圖示 在斜線紋條紋上（12 段＋平盤最差）', 4.5, (s, th) => Math.min(...staleCases(s, th).map((c) => Math.min(CR(c.ink, c.bg), CR(c.ink, c.stripe))))],
  ['E6', 'd-status 盤中標籤（沿用現有 .st.pt，14%）：--info on (info 14%∘--panel)', 4.5, (s) => CR(rv(s, '--info'), mix(rv(s, '--info'), rv(s, '--panel'), 0.14))],
  ['E7', 'd-status 盤前／收盤／休市標籤：--text on --line', 4.5, (s) => CR(rv(s, '--text'), rv(s, '--line'))],
  ['E8', '--warn 字「延」「*」在 hover 列（--panel-2）與 --panel 上', 4.5, (s) => worstOn(s, '--warn', ['--panel', '--panel-2'])],
  ['E9', 'h-detail 漲停／跌停現價色塊：字（深色 --text／淺色 --panel）on --buy/--sell', 4.5, (s, th) => Math.min(...['--buy', '--sell'].map((v) => CR(rv(s, v), rv(s, th === 'light' ? '--panel' : '--text'))))],
  ['N1', '區頭 button 焦點環（outline-offset −2px，畫在區頭內）：--accent 對 --panel-2', 3, (s) => CR(rv(s, '--accent'), rv(s, '--panel-2'))],
  ['N2', '方塊焦點／選取環（--panel｜--accent｜--panel 三層）：--accent 對 --panel', 3, (s) => CR(rv(s, '--accent'), rv(s, '--panel'))],
  ['N3', '選中列左側 2px --accent 對列底 --panel-2', 3, (s) => CR(rv(s, '--accent'), rv(s, '--panel-2'))],
  ['N4', '漲跌家數條三段 --up｜--text-3｜--down（段間 2px 透明縫）對列底 --panel 與 --panel-2', 3, (s) => Math.min(...['--up', '--text-3', '--down'].flatMap((v) => ['--panel', '--panel-2'].map((b) => CR(rv(s, v), rv(s, b)))))],
  ['N5', 'd-alloc 現金片段 1px --text-3 外框、其他 --text-3 對 --panel', 3, (s) => CR(rv(s, '--text-3'), rv(s, '--panel'))],
  ['N6', '沒資料方塊 1px --text-3 內框 對 縫 --panel 與自身底 --panel-2', 3, (s) => worstOn(s, '--text-3', ['--panel', '--panel-2'])],
  ['N7', 'd-equity 折線 --up/--down、起始虛線 --text-3 對 --panel', 3, (s) => worstOn(s, '--panel', ['--up', '--down', '--text-3'])],
  ['N8', 'd-status 額度條填色 --text-2／--warn 對軌 --line', 3, (s) => Math.min(CR(rv(s, '--text-2'), rv(s, '--line')), CR(rv(s, '--warn'), rv(s, '--line')))],
  // v5：H7 h-search（板塊搜尋）
  ['S1', 'h-search 輸入框、篩選中晶片、建議清單選中列（--panel-2 底）：--text/--text-2/--text-3（placeholder、「未追蹤」）', 4.5, (s) => worstOn(s, '--panel-2', ['--text', '--text-2', '--text-3'])],
  ['S2', 'h-search 第 2 列狀態句、建議清單一般列與「追蹤中」徽章（--panel 底，徽章 1px currentColor 框）：--text/--text-2/--text-3', 4.5, (s) => worstOn(s, '--panel', ['--text', '--text-2', '--text-3'])],
  ['S3', 'h-search「確認」.btn.pri：--accent-text on --accent', 4.5, (s) => CR(rv(s, '--accent-text'), rv(s, '--accent'))],
  ['S4', 'h-search 輸入框 1px --text-3 框、徽章框（--text-2／--text-3）對模組底 --panel 與框內 --panel-2', 3, (s) => Math.min(...['--text-2', '--text-3'].flatMap((v) => ['--panel', '--panel-2'].map((b) => CR(rv(s, v), rv(s, b)))))],
  ['S5', 'h-search 下拉錯誤列 12px --danger 字（「⚠ 搜尋字太長」、v5.1 可選的「⚠ 讀取失敗，按 Enter 重試」）對下拉底 --panel 與選中列 --panel-2（對齊 tech v5 2.8）', 4.5, (s) => Math.min(...['--panel', '--panel-2'].map((b) => CR(rv(s, '--danger'), rv(s, b))))],
  ['I1', '（只列出）延遲條紋 對 方塊底 的對比（看得出條紋的程度；時鐘圖示才是不靠顏色的標記）', 0, (s, th) => Math.min(...staleCases(s, th).map((c) => CR(c.stripe, c.bg)))],
];
const extraRes = {};
for (const key of ORDER) { const th = key.split('/')[1]; extraRes[key] = EXTRA.map(([, , , fn]) => fn(SETS[key], th)); }
const extraMin = EXTRA.map((e, i) => Math.min(...ORDER.map((k) => extraRes[k][i])));
EXTRA.forEach(([id, , min], i) => { if (min) ORDER.forEach((k) => { if (extraRes[k][i] < min) fails++; }); });

// ---------- 色階深色 P 值的另一案（技術 T-A17 建議 20/38/56/74/90）：比較相鄰段 OKLab ΔE，不採用時列出理由 ----------
function oklab(rgb) {
  const [r, g, b] = rgb.map(lin);
  const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
  const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
  const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);
  return [0.2104542553 * l + 0.7936177850 * m - 0.0040720468 * s, 1.9779984951 * l - 2.4285922050 * m + 0.4505937099 * s, 0.0259040371 * l + 0.7827717662 * m - 0.8086757660 * s];
}
const dE = (a, b) => { const x = oklab(a), y = oklab(b); return Math.hypot(x[0] - y[0], x[1] - y[1], x[2] - y[2]); };
function minDE(pDark) {
  let w = [9, ''];
  for (const key of ORDER) {
    const set = SETS[key], theme = key.split('/')[1];
    const ps = theme === 'dark' ? pDark : P.light;
    const base = rv(set, '--panel-2');
    for (const side of ['--buy', '--sell']) {
      const seq = [base].concat(ps.map((p) => mix(rv(set, side), base, p / 100)), [rv(set, side)]);
      seq.slice(1).forEach((c, i) => { const d = dE(c, seq[i]); if (d < w[0]) w = [d, `${key} ${side === '--buy' ? '漲' : '跌'} ${i}→${i + 1}`]; });
    }
  }
  return w;
}
const deNow = minDE(P.dark), deAlt = minDE([20, 38, 56, 74, 90]);

// 被否決的做法：底色由 --up / --down（文字用的亮紅綠）混 --panel-2、字一律 --text。列出來說明為什麼不用。
const rejected = [];
for (const key of ORDER) {
  const set = SETS[key];
  const theme = key.split('/')[1];
  let worst = [99, ''];
  for (const side of ['up', 'down']) for (const p of P[theme].concat(100)) {
    const bg = mix(resolve(set, `var(--${side})`), resolve(set, 'var(--panel-2)'), p / 100);
    const c = CR(bg, resolve(set, 'var(--text)'));
    if (c < worst[0]) worst = [c, `${side} ${p}%`];
  }
  rejected.push(`${key} 最差 ${worst[0].toFixed(2)}（${worst[1]}）`);
}

// ---------- 輸出 ----------
const f = (x) => x.toFixed(2);
if (MD) {
  console.log('| 方案/明暗 | ' + BINS.map((b) => b.label).join(' | ') + ' | 平盤 | 無資料 | 區頭 | 導覽 |');
  console.log('|---' + '|---:'.repeat(BINS.length + 4) + '|');
  for (const r of rows) console.log(`| ${r.key} | ` + BINS.map((b) => f(r.bins[b.id].c)).join(' | ') + ` | ${f(r.flat)} | ${f(r.nodata)} | ${f(r.header)} | ${f(r.nav)} |`);
  console.log('\n底色實際色碼（漲側 1–5 段、漲停｜跌側 1–5 段、跌停）：\n');
  for (const r of rows) console.log(`- ${r.key}：` + ['u', 'd'].map((s) => ['1', '2', '3', '4', '5', 'l'].map((n) => r.bins[s + n].hex).join(' ')).join('｜'));
  console.log('\n相鄰段對比（亮度分段感，1→2…5→停）：\n');
  for (const r of rows) console.log(`- ${r.key}：漲 ${r.steps[0]}｜跌 ${r.steps[1]}`);
  console.log('\n非文字：焦點環 --accent 對 --panel、配置色塊 --s1…--s4/--text-3 對 --panel（門檻 3:1）：\n');
  for (const r of rows) console.log(`- ${r.key}：焦點環 ${f(r.ring)}、配置色塊最低 ${f(r.seg)}、--band-text-2 對 --band ${f(r.navSub)}`);
  console.log('\n被否決（--up/--down 混 --panel-2、字 --text）：\n');
  for (const x of rejected) console.log('- ' + x);
} else {
  for (const r of rows) {
    console.log(`\n== ${r.key}`);
    for (const b of BINS) { const t = r.bins[b.id]; console.log(`  ${b.label.padEnd(6)} ${String(t.p).padStart(3)}%  ${t.hex}  字 ${t.inkVar.padEnd(7)} ${f(t.c)}${t.c < 4.5 ? '  ✗' : ''}`); }
    console.log(`  平盤 ${f(r.flat)}  無資料 ${f(r.nodata)}  區頭 ${f(r.header)}  導覽 ${f(r.nav)}  焦點環 ${f(r.ring)}  配置色塊 ${f(r.seg)}`);
  }
  console.log('\n被否決的 --up/--down 底色：\n  ' + rejected.join('\n  '));
}

const tbl = () => {
  console.log('| 代號 | 組合 | 門檻 | ' + ORDER.join(' | ') + ' | 最低 | 結果 |');
  console.log('|---|---|---:' + '|---:'.repeat(ORDER.length) + '|---:|---|');
  EXTRA.forEach(([id, name, min], i) => {
    const vals = ORDER.map((k) => extraRes[k][i]);
    const bad = vals.filter((v) => min && v < min).length;
    console.log(`| ${id} | ${name} | ${min || '—'} | ${vals.map((v) => f(v)).join(' | ')} | ${f(extraMin[i])} | ${min ? (bad ? `✗ ${bad} 組` : '✓') : '只列出'} |`);
  });
};
console.log(MD ? '\n其他組合（v2，含 contrast-extra-tech.js 指出的項目改設計後；v5 加 S1–S5 h-search）：\n' : '\n== 其他組合（v2）');
tbl();
console.log(`\n深色主題 P 值：現行 24/40/56/72/86 相鄰段最小 ΔE ${deNow[0].toFixed(3)}（${deNow[1]}）；T-A17 建議 20/38/56/74/90 為 ${deAlt[0].toFixed(3)}（${deAlt[1]}）→ ${deAlt[0] > deNow[0] ? '建議案較好' : '建議案反而變小，維持現行'}`);
console.log(`\n最低：方塊文字 ${f(minOf.tile[0])}（${minOf.tile[1]}）；平盤 ${f(minOf.flat[0])}（${minOf.flat[1]}）；無資料 ${f(minOf.nodata[0])}（${minOf.nodata[1]}）；區頭 ${f(minOf.header[0])}（${minOf.header[1]}）；導覽 ${f(minOf.nav[0])}（${minOf.nav[1]}）；焦點環 ${f(minOf.ring[0])}（${minOf.ring[1]}）；配置色塊 ${f(minOf.seg[0])}（${minOf.seg[1]}）`);
console.log(fails ? `\n✗ 有 ${fails} 項不到門檻` : '\n✓ 全部達標');
process.exit(fails ? 1 : 0);
