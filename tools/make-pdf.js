// 把 INSTALL.md 轉成 PDF（給組員和老師）：cd tools && npm install && node make-pdf.js
// 輸出 dist/安裝手冊.pdf。中文字型用 Noto Sans TC（@fontsource，SIL OFL），會內嵌進 PDF。
// 需要 Playwright 的 Chromium（npx playwright install chromium）。
'use strict';
const fs = require('fs');
const path = require('path');
const { pathToFileURL } = require('url');
const { marked } = require('marked');
const { chromium } = require('playwright');

const root = path.join(__dirname, '..');
const out = path.join(root, 'dist', '安裝手冊.pdf');
const fontDir = path.join(__dirname, 'node_modules', '@fontsource', 'noto-sans-tc');

// 「給維護的人」那段只放在 Git 裡，PDF 不放
let md = fs.readFileSync(path.join(root, 'INSTALL.md'), 'utf8');
md = md.replace(/\n---\n\n## 給維護的人[\s\S]*$/, '\n');
const body = marked.parse(md);
const today = new Date().toLocaleDateString('zh-TW', { timeZone: 'Asia/Taipei', year: 'numeric', month: '2-digit', day: '2-digit' });

const html = `<!DOCTYPE html>
<html lang="zh-Hant"><head><meta charset="utf-8">
<link rel="stylesheet" href="${pathToFileURL(path.join(fontDir, '400.css'))}">
<link rel="stylesheet" href="${pathToFileURL(path.join(fontDir, '700.css'))}">
<style>
  @page { size: A4; margin: 16mm 15mm 18mm; }
  html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  body { font-family: "Noto Sans TC", sans-serif; font-size: 10.5pt; line-height: 1.65; color: #1a1a1a; }
  h1 { font-size: 22pt; margin: 0 0 4pt; padding-bottom: 6pt; border-bottom: 3px solid #1a1a1a; }
  .date { color: #666; font-size: 9pt; margin: 0 0 14pt; }
  h2 { font-size: 14.5pt; margin: 18pt 0 6pt; padding-left: 8pt; border-left: 5px solid #b07d12; break-after: avoid; }
  h3 { font-size: 12pt; margin: 12pt 0 4pt; break-after: avoid; }
  p, li { margin: 4pt 0; }
  ul, ol { padding-left: 18pt; }
  hr { display: none; }
  a { color: #8a5800; text-decoration: none; }
  strong { font-weight: 700; }
  code { font-family: "DejaVu Sans Mono", Consolas, "Noto Sans TC", monospace; font-size: 9pt; background: #f1ede4; padding: 0.5pt 3pt; border-radius: 3px; }
  pre { background: #f6f3ec; border: 1px solid #ddd3bf; border-radius: 5px; padding: 7pt 9pt; white-space: pre-wrap; word-break: break-all; break-inside: avoid; }
  pre code { background: none; padding: 0; font-size: 9pt; line-height: 1.5; }
  table { width: 100%; border-collapse: collapse; margin: 6pt 0 8pt; font-size: 9.5pt; break-inside: auto; }
  tr { break-inside: avoid; }
  th, td { border: 1px solid #cfc6b4; padding: 4pt 6pt; text-align: left; vertical-align: top; }
  th { background: #efe8d8; font-weight: 700; }
  td code { word-break: break-all; }
  blockquote { margin: 6pt 0; padding: 4pt 10pt; border-left: 4px solid #cfc6b4; background: #faf8f3; color: #444; }
  blockquote p { margin: 2pt 0; }
</style></head>
<body>${body.replace('</h1>', `</h1><p class="date">版本日期：${today}</p>`)}</body></html>`;

(async () => {
  fs.mkdirSync(path.dirname(out), { recursive: true });
  const tmp = path.join(path.dirname(out), '.install-manual.html');
  fs.writeFileSync(tmp, html);
  const browser = await chromium.launch();
  const page = await browser.newPage();
  await page.goto(pathToFileURL(tmp).href, { waitUntil: 'networkidle' });
  await page.evaluate(() => document.fonts.ready);
  await page.pdf({
    path: out, format: 'A4', printBackground: true, preferCSSPageSize: true,
    displayHeaderFooter: true,
    headerTemplate: '<span></span>',
    footerTemplate: '<div style="width:100%;font-size:8pt;color:#888;text-align:center;font-family:sans-serif"><span class="pageNumber"></span> / <span class="totalPages"></span></div>',
  });
  await browser.close();
  fs.unlinkSync(tmp);
  console.log(out);
})();
