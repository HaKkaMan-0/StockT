/* 共用小工具：建立 DOM（一律用 textContent，不用 innerHTML 放資料）、數字格式、台股升降單位 */
(function () {
  'use strict';
  function el(tag, attrs = {}, ...children) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') n.className = v;
      else if (k === 'dataset') Object.assign(n.dataset, v);
      else if (k.startsWith('on') && typeof v === 'function') n.addEventListener(k.slice(2), v);
      else n.setAttribute(k, v === true ? '' : v);
    }
    for (const c of children.flat()) {
      if (c === null || c === undefined || c === false) continue;
      n.append(c instanceof Node ? c : document.createTextNode(String(c)));
    }
    return n;
  }
  const money = (v) => (v === null || v === undefined ? '—' : Math.round(v).toLocaleString('zh-TW'));
  const signed = (v, d = 0) => (v === null || v === undefined ? '—' : (v > 0 ? '+' : '') + (d ? Number(v).toFixed(d) : money(v)));
  const tone = (v) => (v > 0 ? 'up' : v < 0 ? 'down' : '');
  const price = (v) => (v === null || v === undefined ? '—' : Number(v).toLocaleString('zh-TW', { maximumFractionDigits: 2 }));
  function tickSize(p) {
    if (p < 10) return 0.01;
    if (p < 50) return 0.05;
    if (p < 100) return 0.1;
    if (p < 500) return 0.5;
    if (p < 1000) return 1;
    return 5;
  }
  const roundTick = (p) => { const t = tickSize(p); return Math.round(Math.round(p / t) * t * 100) / 100; };
  const validSymbol = (s) => /^[0-9]{4,6}[A-Z]?$/.test(s);
  window.U = { el, money, signed, tone, price, tickSize, roundTick, validSymbol };
})();
