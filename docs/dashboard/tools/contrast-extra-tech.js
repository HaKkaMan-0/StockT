#!/usr/bin/env node
/* 技術總監補算 v2（2026-12-13，第 2 輪審查用）：獨立重算 art-spec v2 3.4「其他組合」E1–E9、N1–N8（不引用 contrast.js 的程式），
   再加 art v2 新用到、contrast.js 沒算的組合（X 開頭）。v1 時算的舊組合（區頭 hover --line 底、--accent-bg 選中列、
   --line-2 平盤段、.ds 14% 底在標題列、現金片段無外框、沒資料斜紋）art v2 已不用，不再列。
   用法：node contrast-extra-tech.js [schemes.css 路徑] [art-spec.md 路徑]
   算法：WCAG 2.1 相對亮度；color-mix(in srgb, A p%, B) 在 gamma 編碼 sRGB 逐通道內插；rgba 以 alpha 合成到底色
   （out = a·fg + (1−a)·bg，gamma 空間，等同瀏覽器）。門檻：文字 4.5、非文字 3。
   另外把每一項的「最低」和 art-spec 3.4 表上寫的最低值比對（差 > 0.03 就標出來；contrast.js 把 color-mix 結果四捨五入成整數色碼，
   這裡不四捨五入，E6 這類半透明底會差 0.01–0.02，屬於捨入差，不算不合）。
   有不及格或和 art 數字不合時結束碼 1。只讀不寫。 */
'use strict';
const fs = require('fs');
const path = require('path');
const css = fs.readFileSync(process.argv[2] || path.join(__dirname, '..', '..', 'schemes.css'), 'utf8');
const artMd = fs.readFileSync(process.argv[3] || path.join(__dirname, '..', 'art-spec.md'), 'utf8');

function parseBlocks(src) {
  const out = {};
  const re = /([^{}]+)\{([^{}]*)\}/g;
  let m;
  while ((m = re.exec(src))) {
    const sel = m[1].replace(/\/\*[\s\S]*?\*\//g, '').trim();
    const vars = {};
    m[2].replace(/--([\w-]+)\s*:\s*([^;]+)/g, (_, k, v) => { vars[k] = v.trim(); });
    if (!vars.bg) continue;
    const last = sel.split(',').pop().trim();
    const scheme = (last.match(/data-scheme=(\w+)/) || [, 'gold'])[1];
    const theme = /data-theme=light/.test(last) ? 'light' : 'dark';
    out[`${scheme}/${theme}`] = vars;
  }
  return out;
}
const SETS = parseBlocks(css);
const ORDER = ['gold', 'night', 'sea', 'paper', 'neon'].flatMap((s) => [`${s}/dark`, `${s}/light`]);

function parse(c) {
  c = c.trim();
  let m = c.match(/^#([0-9a-f]{6})$/i);
  if (m) return { rgb: [0, 2, 4].map((i) => parseInt(m[1].slice(i, i + 2), 16)), a: 1 };
  m = c.match(/^rgba?\(([^)]+)\)$/i);
  if (m) { const p = m[1].split(',').map((x) => parseFloat(x)); return { rgb: p.slice(0, 3), a: p[3] ?? 1 }; }
  throw new Error('看不懂的顏色：' + c);
}
function V(set, name) {
  let v = set[name.replace(/^--/, '')];
  let g = 0;
  while (/^var\(/.test(v) && g++ < 5) v = set[v.match(/var\(--([\w-]+)\)/)[1]];
  if (v == null) throw new Error('缺變數 ' + name);
  return parse(v);
}
const c = (s, n) => V(s, n).rgb;
const over = (fg, bgRgb) => fg.rgb.map((x, i) => x * fg.a + bgRgb[i] * (1 - fg.a));
const mix = (a, b, p) => a.map((x, i) => x * p + b[i] * (1 - p));
const lin = (v) => { v /= 255; return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
const L = (rgb) => 0.2126 * lin(rgb[0]) + 0.7152 * lin(rgb[1]) + 0.0722 * lin(rgb[2]);
const CR = (a, b) => { const x = L(a), y = L(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
const minOf = (s, fgs, bgs) => Math.min(...fgs.flatMap((f) => bgs.map((b) => CR(typeof f === 'string' ? c(s, f) : f, typeof b === 'string' ? c(s, b) : b))));
const P = { dark: [24, 40, 56, 72, 86], light: [12, 24, 36, 48, 60] }; // art-spec v2 3.2

// 方塊（art 3.2、3.6）：回傳 [{bg, fg, shade}]：12 段＋漲跌停＋平盤
function tiles(s, th) {
  const out = [], p2 = c(s, '--panel-2');
  for (const side of ['--buy', '--sell']) {
    for (const p of P[th]) out.push({ bg: mix(c(s, side), p2, p / 100), fg: c(s, '--text'), shade: c(s, th === 'dark' ? '--bg' : '--panel') });
    out.push({ bg: c(s, side), fg: c(s, th === 'dark' ? '--text' : '--panel'), shade: c(s, th === 'dark' ? '--bg' : '--text') });
  }
  out.push({ bg: p2, fg: c(s, '--text-2'), shade: c(s, th === 'dark' ? '--bg' : '--panel') }); // 平盤
  return out;
}
const stripe = (t) => mix(t.shade, t.bg, 0.6); // ::after 條紋 opacity .6

// [代號, 名稱, 門檻, fn(s, th)]；門檻 0 = 只列出
const ITEMS = [
  ['E1', '區頭 hover（--panel-2 底不變）：--text/--text-2/--up/--down', 4.5, (s) => minOf(s, ['--text', '--text-2', '--up', '--down'], ['--panel-2'])],
  ['E2', '選中列／hover 列（--panel-2）：--text/--text-2/--text-3/--up/--down', 4.5, (s) => minOf(s, ['--text', '--text-2', '--text-3', '--up', '--down'], ['--panel-2'])],
  ['E3', '.ds.stale／.ds.mock 新頁 --panel 底：--warn/--info', 4.5, (s) => minOf(s, ['--warn', '--info'], ['--panel'])],
  ['E4', 'd-equity 數字（填色外或 --panel 小底塊）：--up/--down on --panel', 4.5, (s) => minOf(s, ['--up', '--down'], ['--panel'])],
  ['E5', '延遲方塊：字（＝時鐘）對 條紋處與無條紋處，12 段＋漲跌停＋平盤最差', 4.5, (s, th) => Math.min(...tiles(s, th).flatMap((t) => [CR(t.fg, t.bg), CR(t.fg, stripe(t))]))],
  ['E6', '盤中標籤 .st.pt：--info on (info 14%∘--panel)', 4.5, (s) => CR(c(s, '--info'), mix(c(s, '--info'), c(s, '--panel'), 0.14))],
  ['E7', '盤前／收盤／休市標籤：--text on --line', 4.5, (s) => minOf(s, ['--text'], ['--line'])],
  ['E8', '--warn「延」「*」on --panel-2 與 --panel', 4.5, (s) => minOf(s, ['--warn'], ['--panel-2', '--panel'])],
  ['E9', 'h-detail 漲跌停色塊：深色 --text／淺色 --panel on --buy/--sell', 4.5, (s, th) => minOf(s, [th === 'dark' ? '--text' : '--panel'], ['--buy', '--sell'])],
  ['N1', '區頭焦點環（offset −2px）：--accent 對 --panel-2', 3, (s) => minOf(s, ['--accent'], ['--panel-2'])],
  ['N2', '方塊焦點／選取環三層：--accent 對 --panel', 3, (s) => minOf(s, ['--accent'], ['--panel'])],
  ['N3', '選中列左側 2px --accent 對 --panel-2', 3, (s) => minOf(s, ['--accent'], ['--panel-2'])],
  ['N4', '家數條 --up｜--text-3｜--down 對 --panel 與 --panel-2', 3, (s) => minOf(s, ['--up', '--text-3', '--down'], ['--panel', '--panel-2'])],
  ['N5', '現金片段外框、其他片段 --text-3 對 --panel', 3, (s) => minOf(s, ['--text-3'], ['--panel'])],
  ['N6', '沒資料方塊內框 --text-3 對 --panel 與 --panel-2', 3, (s) => minOf(s, ['--text-3'], ['--panel', '--panel-2'])],
  ['N7', 'd-equity 折線 --up/--down、起始線 --text-3 對 --panel', 3, (s) => minOf(s, ['--up', '--down', '--text-3'], ['--panel'])],
  ['N8', 'd-status 額度條填色 --text-2/--warn 對軌 --line', 3, (s) => minOf(s, ['--text-2', '--warn'], ['--line'])],
  // ---- art v2 用到、art 3.4 沒列的
  ['X1', 'd-equity「起始 1,000,000」與 Y 軸 11px --text-2 若落在填色上：on (--up-bg∘--panel)/(--down-bg∘--panel)', 4.5,
    (s) => Math.min(CR(c(s, '--text-2'), over(V(s, '--up-bg'), c(s, '--panel'))), CR(c(s, '--text-2'), over(V(s, '--down-bg'), c(s, '--panel'))))],
  ['X2', 'd-equity 空心點外框 --up/--down 對自己的填色（非文字）', 3,
    (s) => Math.min(CR(c(s, '--up'), over(V(s, '--up-bg'), c(s, '--panel'))), CR(c(s, '--down'), over(V(s, '--down-bg'), c(s, '--panel'))))],
  ['X3', 'd-shortcut .btn.pri「看盤」：--accent-text on --accent-strong', 4.5, (s) => minOf(s, ['--accent-text'], ['--accent-strong'])],
  ['X4', '條紋會不會讓字變難讀：E5 有條紋最差 − 無條紋最差（≥ 0 表示條紋只會讓字更清楚）', 0,
    (s, th) => Math.min(...tiles(s, th).map((t) => CR(t.fg, stripe(t)))) - Math.min(...tiles(s, th).map((t) => CR(t.fg, t.bg)))],
  ['X5', '（只列出）d-status 額度條空軌 --line 對 --panel；旁邊有「41／55 次」文字', 0, (s) => minOf(s, ['--line'], ['--panel'])],
];

// art 3.4「其他組合」表的「最低」欄
const ART = {};
for (const m of artMd.matchAll(/^\| ([EN]\d) \|[^\n]*\| ([\d.]+) \| [✓✗] \|$/gm)) ART[m[1]] = +m[2];

let bad = 0;
console.log('| 代號 | 組合 | 門檻 | ' + ORDER.join(' | ') + ' | 最低 | art 3.4 寫的最低 | 結果 |');
console.log('|---|---|---:' + '|---:'.repeat(ORDER.length) + '|---:|---:|---|');
for (const [code, name, min, f] of ITEMS) {
  const vals = ORDER.map((k) => f(SETS[k], k.split('/')[1]));
  const lo = Math.min(...vals);
  const fails = vals.filter((v) => min && v < min).length;
  const artLo = ART[code];
  const mismatch = artLo != null && Math.abs(artLo - lo) > 0.03;
  if (fails || mismatch) bad++;
  const res = !min ? '只列出' : fails ? `✗ ${fails} 組不到` : mismatch ? '✗ 和 art 數字不合' : '✓';
  console.log(`| ${code} | ${name} | ${min || '—'} | ${vals.map((v) => (min && v < min ? `**${v.toFixed(2)}**` : v.toFixed(2))).join(' | ')} | ${lo.toFixed(2)} | ${artLo != null ? artLo.toFixed(2) : '—'} | ${res} |`);
}
console.log(bad ? `\n✗ ${bad} 項不及格或和 art 3.4 的數字不合` : '\n✓ E1–E9、N1–N8 獨立重算和 art 3.4 一致，X 項全部達標');
process.exit(bad ? 1 : 0);
